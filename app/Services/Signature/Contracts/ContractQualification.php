<?php

namespace App\Services\Signature\Contracts;

use Illuminate\Support\Str;

/**
 * O texto-base da qualificação das partes (11/12/2026, decisão do usuário):
 * quem redige pode mudar as palavras em volta dos dados — "pessoa jurídica de
 * direito privado, com sede à …" — e não só os dados.
 *
 * O texto é simples (sem formatação), com campos entre chaves que o Lara troca
 * pelos dados da aba Partes: {nome}, {endereço}, {documento}… Em branco = o
 * texto padrão abaixo (o de sempre). O termo ("CONTRATADA:") continua fixo na
 * frente, em negrito; {nome} sai em negrito, como no padrão.
 *
 * {detalhes} e {inscrição estadual} já trazem a vírgula antes e somem quando
 * não há o dado — assim o padrão sai igual ao de antes.
 *
 *     content.qualification {intro, club}  — '' = padrão
 *     content.parties[].text               — '' = padrão
 */
class ContractQualification
{
    public const INTRO = 'Pelo presente instrumento particular, as partes a seguir qualificadas:';

    public const CLUB = '{nome}, pessoa jurídica de direito privado, com sede à {endereço}, inscrito no CNPJ sob o nº {cnpj}'
        . '{inscrição estadual}, neste ato representado por seu Presidente, {presidente};';

    public const PJ = '{nome}, pessoa jurídica de direito privado, com sede à {endereço}, inscrita no CNPJ sob o nº {documento}'
        . '{detalhes}, neste ato representada por {representante}, CPF nº {cpf do representante};';

    public const PF_M = '{nome}{detalhes}, residente à {endereço}, inscrito no CPF sob o nº {documento};';

    public const PF_F = '{nome}{detalhes}, residente à {endereço}, inscrita no CPF sob o nº {documento};';

    public const MAX = 1500;

    /** Os campos de cada texto, na ordem em que a tela oferece. */
    public const FIELDS = [
        'club' => ['nome', 'endereço', 'cnpj', 'inscrição estadual', 'presidente'],
        'pj' => ['nome', 'endereço', 'documento', 'representante', 'cpf do representante', 'detalhes'],
        'pf' => ['nome', 'endereço', 'documento', 'detalhes'],
    ];

    /** Outros jeitos de escrever o mesmo campo. */
    private const ALIASES = [
        'cnpj' => 'documento',
        'cpf' => 'documento',
        'razao social' => 'nome',
        'cpf representante' => 'cpf do representante',
        'ie' => 'inscricao estadual',
    ];

    /** O padrão de uma parte, pelo tipo e pela concordância. */
    public static function partyDefault(array $parte): string
    {
        if (($parte['kind'] ?? 'pj') !== 'pf') {
            return self::PJ;
        }

        return ($parte['gender'] ?? 'm') === 'f' ? self::PF_F : self::PF_M;
    }

    /** Para o editor: os padrões e os campos de cada texto. */
    public static function forEditor(): array
    {
        return [
            'intro' => self::INTRO,
            'club' => self::CLUB,
            'pj' => self::PJ,
            'pf_m' => self::PF_M,
            'pf_f' => self::PF_F,
            'fields' => self::FIELDS,
        ];
    }

    /**
     * Troca os campos pelos valores (já em HTML). O resto do texto é escapado.
     * Campo desconhecido fica como foi digitado.
     *
     * @param  array<string, string>  $valores  chave sem acento ("endereco") => HTML
     */
    public static function fill(string $texto, array $valores): string
    {
        $partes = preg_split('/(\{[^{}]{1,40}\})/u', $texto, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $saida = '';

        foreach ($partes as $parte) {
            if (preg_match('/^\{([^{}]+)\}$/u', $parte, $m)) {
                $chave = self::key($m[1]);

                if (array_key_exists($chave, $valores)) {
                    $saida .= $valores[$chave];
                    continue;
                }
            }

            $saida .= e($parte);
        }

        return $saida;
    }

    /**
     * Os campos escritos no texto que o Lara não conhece ("{endereco da sede}").
     *
     * @return array<int, string>
     */
    public static function unknownFields(string $texto, string $tipo): array
    {
        $conhecidos = array_map(fn($c) => self::key($c), self::FIELDS[$tipo] ?? []);
        preg_match_all('/\{([^{}]{1,40})\}/u', $texto, $m);

        return array_values(array_unique(array_filter($m[1], fn($c) => !in_array(self::key($c), $conhecidos, true)
            && !in_array(self::ALIASES[self::plain($c)] ?? null, $conhecidos, true))));
    }

    /** "{Endereço}" e "{endereco}" são o mesmo campo. */
    public static function key(string $campo): string
    {
        $chave = self::plain($campo);

        return self::ALIASES[$chave] ?? $chave;
    }

    private static function plain(string $campo): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($campo))));
    }
}
