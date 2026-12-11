<?php

namespace App\Services\Signature\Contracts\Import;

use App\Exceptions\ContractException;
use App\Models\SignatureContract;
use App\Models\SignatureContractImport;
use App\Services\Signature\Contracts\ContractService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Novo contrato a partir de um Word (10/12/2026) — o caminho inteiro:
 *
 *  1. `upload`: guarda o .docx original (disco das assinaturas) e lê os
 *     parágrafos (DocxParagraphReader). Nada de contrato ainda.
 *  2a. `buildAuto`: o Lara organiza (StructureDetector; o Claude desempata
 *      quando as regras não acham o padrão) e cria o contrato em rascunho.
 *  2b. `buildManual`: a pessoa marcou onde começa e termina cada parte
 *      (abertura, considerandos, cada cláusula, fecho) e o contrato sai dessa
 *      marcação. `suggestSegments` pré-preenche a marcação com o automático e
 *      `preview` mostra como vai ficar, sem gravar.
 *
 * O relatório (dúvidas, avisos, mapa parágrafo → item) fica na importação; o
 * editor mostra na aba Importação. Ver docs/funcionalidades/contratos.md.
 */
class ContractImporter
{
    public const MAX_KB = 20480;

    public function __construct(
        private DocxParagraphReader $reader,
        private StructureDetector $detector,
        private ImportBuilder $builder,
        private ImportAiClassifier $ai,
        private ContractService $contracts,
    ) {
    }

    /**
     * @throws ContractException arquivo que não é .docx, sem texto ou grande demais
     */
    public function upload(UploadedFile $file, int $sectorId, ?string $sectorName, ?int $userId, ?string $userName, string $mode): SignatureContractImport
    {
        $nome = mb_substr((string) $file->getClientOriginalName(), 0, 255) ?: 'contrato.docx';
        $extensao = mb_strtolower((string) pathinfo($nome, PATHINFO_EXTENSION));

        if ($extensao === 'doc') {
            throw new ContractException('Esse é um .doc antigo (Word 97–2003). Abra no Word e use Arquivo → Salvar como → '
                . 'Documento do Word (.docx); depois envie o .docx.');
        }

        if ($extensao !== 'docx') {
            throw new ContractException(DocxParagraphReader::notDocxMessage());
        }

        $lido = $this->reader->read($file->getRealPath());

        $caminho = 'contratos/importacoes/' . now()->format('Y/m') . '/' . Str::random(32) . '.docx';
        Storage::disk(config('signature.disk'))->put($caminho, (string) file_get_contents($file->getRealPath()));

        return SignatureContractImport::create([
            'sector_id' => $sectorId,
            'sector_name' => $sectorName,
            'user_id' => $userId,
            'user_name' => $userName,
            'original_name' => $nome,
            'path' => $caminho,
            'size' => (int) $file->getSize(),
            'mode' => $mode === SignatureContractImport::MODE_MANUAL ? SignatureContractImport::MODE_MANUAL : SignatureContractImport::MODE_AUTO,
            'paragraphs' => $lido['paragraphs'],
            'report' => ['notes' => $lido['warnings']],
        ]);
    }

    /**
     * Organização automática. Null quando nem as regras nem o Claude acharam
     * as cláusulas — a tela manda para a marcação manual.
     */
    public function buildAuto(SignatureContractImport $import, ?int $userId, ?string $userName): ?SignatureContract
    {
        $ps = $import->paragraphs ?? [];
        $deteccao = $this->detector->detect($ps);
        $peloClaude = false;

        // As regras não acharam o padrão (nenhuma cláusula, ou só títulos fracos): o Claude desempata.
        if ($deteccao['clauses'] === 0 || $deteccao['pattern'] === 'caps') {
            $papeis = $this->ai->classify($ps);

            if ($papeis !== null) {
                $pelaIa = $this->detector->fromCoarse($ps, $papeis);

                if ($pelaIa['clauses'] > 0) {
                    $deteccao = $pelaIa;
                    $peloClaude = true;
                }
            }
        }

        if ($deteccao['clauses'] === 0) {
            return null;
        }

        return $this->create($import, $deteccao, SignatureContractImport::MODE_AUTO, null, $userId, $userName, $peloClaude);
    }

    /**
     * @param  array<int, array{start: int, end: int, type: string}>  $segments
     */
    public function buildManual(SignatureContractImport $import, array $segments, ?int $userId, ?string $userName): SignatureContract
    {
        $segments = $this->cleanSegments($segments, count($import->paragraphs ?? []));
        $deteccao = $this->detector->fromSegments($import->paragraphs ?? [], $segments);

        if ($deteccao['clauses'] === 0) {
            throw new ContractException('Marque pelo menos uma cláusula: selecione onde ela começa e onde termina e clique em "Cláusula".');
        }

        return $this->create($import, $deteccao, SignatureContractImport::MODE_MANUAL, $segments, $userId, $userName, false);
    }

    /**
     * A marcação que o automático faria — o ponto de partida da tela manual.
     *
     * @return array<int, array{start: int, end: int, type: string}>
     */
    public function suggestSegments(SignatureContractImport $import): array
    {
        $ps = $import->paragraphs ?? [];
        $roles = $this->detector->detect($ps)['roles'];
        $segmentos = [];

        foreach ($ps as $i => $p) {
            $r = $roles[$i] ?? ['role' => 'ignore'];
            $tipo = match ($r['role']) {
                'title', 'opening' => 'opening',
                'consideration' => 'considerations',
                'heading', 'heading_title', 'item', 'continuation' => 'clause',
                'closing', 'signature' => 'closing',
                default => null,
            };

            if ($tipo === null) {
                continue;
            }

            $ultimo = $segmentos !== [] ? $segmentos[count($segmentos) - 1] : null;
            $mesmaClausula = $tipo !== 'clause' || ($ultimo['clause'] ?? null) === ($r['clause'] ?? null);

            if ($ultimo && $ultimo['type'] === $tipo && $ultimo['end'] === $i - 1 && $mesmaClausula) {
                $segmentos[count($segmentos) - 1]['end'] = $i;
                continue;
            }

            $segmentos[] = ['start' => $i, 'end' => $i, 'type' => $tipo, 'clause' => $r['clause'] ?? null];
        }

        return array_map(fn($s) => ['start' => $s['start'], 'end' => $s['end'], 'type' => $s['type']], $segmentos);
    }

    /**
     * Como fica o contrato com esta marcação, sem gravar: as cláusulas com o
     * título e o começo de cada item, os considerandos, a contratada achada
     * e as dúvidas.
     *
     * @param  array<int, array{start: int, end: int, type: string}>  $segments
     * @return array<string, mixed>
     */
    public function preview(SignatureContractImport $import, array $segments): array
    {
        $ps = $import->paragraphs ?? [];
        $deteccao = $this->detector->fromSegments($ps, $this->cleanSegments($segments, count($ps)));
        $montado = $this->builder->build($ps, $deteccao);
        $resumo = fn(string $html) => Str::limit(trim((string) preg_replace('/\s+/u', ' ', $this->builder->visibleText(
            (string) preg_replace('/\[\[ref:[a-z0-9]+\]\]/i', '…', $html)
        ))), 90);

        $clausulas = [];

        foreach ($montado['content']['clauses'] as $c => $clausula) {
            $n1 = 0;
            $n2 = 0;
            $itens = [];

            foreach ($clausula['items'] as $k => $item) {
                if ((int) $item['level'] === 2 && $k > 0) {
                    $n2++;
                    $numero = ($c + 1) . '.' . $n1 . '.' . $n2;
                } else {
                    $n1++;
                    $n2 = 0;
                    $numero = ($c + 1) . '.' . $n1;
                }

                $itens[] = ['number' => $numero, 'text' => $resumo($item['html'])];
            }

            $clausulas[] = ['number' => $c + 1, 'title' => $clausula['title'], 'items' => $itens];
        }

        return [
            'clauses' => $clausulas,
            'considerations' => count($montado['content']['considerations']),
            'party' => $montado['party'] ? array_intersect_key($montado['party'], array_flip(['name', 'document', 'kind', 'rep_name'])) : null,
            'witnesses' => count($montado['witnesses']),
            'doubts' => array_values(array_map(fn($d) => ['p' => $d['p'] ?? null, 'message' => $d['message']], $montado['report']['doubts'])),
            'map' => $montado['report']['map'],
            // O papel de cada parágrafo, para a tela marcar "título", "item", "subitem", "continua".
            'roles' => array_map(fn(array $r) => $r['role'] . ((int) ($r['level'] ?? 1) === 2 ? '2' : ''), $deteccao['roles']),
        ];
    }

    /**
     * @param  array<string, mixed>  $deteccao
     * @param  array<int, array<string, mixed>>|null  $segments
     */
    private function create(SignatureContractImport $import, array $deteccao, string $modo, ?array $segments, ?int $userId, ?string $userName, bool $peloClaude): SignatureContract
    {
        if ($import->isUsed()) {
            throw new ContractException('Este Word já virou contrato. Abra o contrato criado ou envie o arquivo de novo.');
        }

        $montado = $this->builder->build($import->paragraphs ?? [], $deteccao);
        // O nome do contrato é o do arquivo (11/12/2026): "Limpeza_2026.docx" → "Limpeza 2026".
        $montado['content']['title'] = self::titleFromFileName((string) $import->original_name) ?: $montado['content']['title'];
        $relatorio = $montado['report'];
        $relatorio['notes'] = array_values(array_unique(array_merge($import->report['notes'] ?? [], $relatorio['notes'])));
        $relatorio['ai'] = $peloClaude;

        if ($peloClaude) {
            array_unshift($relatorio['notes'], 'O Word não seguia um padrão reconhecível: o Claude disse o papel de cada parágrafo (o texto é o do arquivo, sem mudança). Confira com atenção.');
        }

        return DB::transaction(function () use ($import, $montado, $relatorio, $deteccao, $modo, $segments, $userId, $userName) {
            $contrato = $this->contracts->createFromImport(
                (int) $import->sector_id,
                $import->sector_name,
                $montado['content'],
                $montado['party'],
                $userId,
                $userName,
                $import->original_name,
            );

            $import->forceFill([
                'signature_contract_id' => $contrato->id,
                'mode' => $modo,
                'roles' => $deteccao['roles'],
                'segments' => $segments,
                'report' => $relatorio,
            ])->save();

            return $contrato;
        });
    }

    /** O nome do arquivo sem a extensão, com "_" virando espaço. Vazio se não sobrar nada. */
    public static function titleFromFileName(string $nome): string
    {
        $base = (string) preg_replace('/\.docx?$/iu', '', basename(str_replace('\\', '/', $nome)));
        $base = trim((string) preg_replace('/[\s_]+/u', ' ', $base));

        return mb_substr($base, 0, 200);
    }

    /**
     * @param  array<int, mixed>  $segments
     * @return array<int, array{start: int, end: int, type: string}>
     */
    private function cleanSegments(array $segments, int $total): array
    {
        $saida = [];

        foreach (array_slice($segments, 0, 400) as $s) {
            if (!is_array($s) || !in_array($s['type'] ?? null, StructureDetector::SEGMENT_TYPES, true)) {
                continue;
            }

            $ini = max(0, (int) ($s['start'] ?? 0));
            $fim = min($total - 1, (int) ($s['end'] ?? $ini));

            if ($fim >= $ini) {
                $saida[] = ['start' => $ini, 'end' => $fim, 'type' => $s['type']];
            }
        }

        return $saida;
    }
}
