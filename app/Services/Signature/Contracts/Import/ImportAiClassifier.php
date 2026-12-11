<?php

namespace App\Services\Signature\Contracts\Import;

use App\Exceptions\ClaudeException;
use App\Services\Claude\ClaudeClient;

/**
 * Desempate pelo Claude na importação de Word (10/12/2026).
 *
 * Só entra quando o passe por regras (StructureDetector) não acha o padrão
 * do documento. O Claude recebe a lista de parágrafos e devolve APENAS o
 * papel de cada um — o texto do contrato é sempre o do arquivo, nunca o da
 * resposta, então não há como ele reescrever uma cláusula.
 *
 * CPF, CNPJ e e-mail vão mascarados: para dizer o papel do parágrafo, o
 * número não importa.
 */
class ImportAiClassifier
{
    /** Acima disso, o pedido fica grande demais para valer a pena. */
    public const MAX_PARAGRAPHS = 500;

    private const COARSE = ['title', 'opening', 'consideration', 'heading', 'item', 'subitem', 'continuation', 'closing', 'ignore'];

    public function __construct(private ClaudeClient $claude)
    {
    }

    public function isAvailable(): bool
    {
        return $this->claude->isConfigured() && filled(config('claude.contract_review.model'));
    }

    /**
     * @param  array<int, array<string, mixed>>  $ps
     * @return array<int, string>|null  papel por parágrafo, ou null se não deu
     */
    public function classify(array $ps): ?array
    {
        if (!$this->isAvailable() || $ps === [] || count($ps) > self::MAX_PARAGRAPHS) {
            return null;
        }

        $linhas = [];

        foreach ($ps as $i => $p) {
            $texto = $this->mask(mb_substr((string) $p['text'], 0, 220));
            $pistas = array_filter([
                ($p['num'] ?? '') !== '' ? 'número automático "' . $p['num'] . '"' : null,
                !empty($p['bold']) ? 'negrito' : null,
                !empty($p['caps']) ? 'maiúsculas' : null,
                isset($p['outline']) && $p['outline'] !== null ? 'título nível ' . ($p['outline'] + 1) : null,
                ($p['kind'] ?? 'p') === 'table' ? 'tabela' : null,
            ]);

            $linhas[] = '[' . $i . ']' . ($pistas ? ' (' . implode(', ', $pistas) . ')' : '') . ' ' . $texto;
        }

        $sistema = 'Você organiza contratos brasileiros importados do Word. Para cada parágrafo, diga só o papel dele. '
            . 'Papéis: title (título do contrato no alto), opening (qualificação das partes e frases de abertura), '
            . 'consideration (considerandos), heading (título de cláusula, como "CLÁUSULA PRIMEIRA – DO OBJETO" ou "1. DO PREÇO"), '
            . 'item (item numerado da cláusula, como 1.1, ou parágrafo próprio dentro dela), subitem (como 1.1.1), '
            . 'continuation (alínea, inciso, "Parágrafo único" ou continuação do item anterior), '
            . 'closing (fecho, local e data, linhas de assinatura, testemunhas) e ignore (lixo de formatação). '
            . 'Não reescreva texto. Responda todos os índices, na ordem.';

        $schema = [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['roles'],
            'properties' => [
                'roles' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['i', 'role'],
                        'properties' => [
                            'i' => ['type' => 'integer'],
                            'role' => ['type' => 'string', 'enum' => self::COARSE],
                        ],
                    ],
                ],
            ],
        ];

        try {
            @set_time_limit((int) (config('claude.timeout', 90) * 2) + 30);

            $resposta = $this->claude->structured(
                (string) config('claude.contract_review.model'),
                $sistema,
                "Parágrafos do contrato:\n\n" . implode("\n", $linhas),
                $schema,
                min(16000, 600 + count($ps) * 18),
            );
        } catch (ClaudeException) {
            return null;
        }

        $papeis = [];

        foreach ($resposta['data']['roles'] ?? [] as $r) {
            $i = (int) ($r['i'] ?? -1);

            if (isset($ps[$i]) && in_array($r['role'] ?? '', self::COARSE, true)) {
                $papeis[$i] = $r['role'];
            }
        }

        // Resposta pela metade não serve: melhor a marcação manual.
        if (count($papeis) < count($ps) * 0.9 || !in_array('heading', $papeis, true)) {
            return null;
        }

        foreach (array_keys($ps) as $i) {
            $papeis[$i] ??= 'continuation';
        }

        ksort($papeis);

        return $papeis;
    }

    private function mask(string $texto): string
    {
        $texto = (string) preg_replace('/\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}/u', '[CNPJ]', $texto);
        $texto = (string) preg_replace('/\d{3}\.?\d{3}\.?\d{3}-?\d{2}/u', '[CPF]', $texto);

        return (string) preg_replace('/[\w.+\-]+@[\w\-]+(\.[\w\-]+)+/u', '[e-mail]', $texto);
    }
}
