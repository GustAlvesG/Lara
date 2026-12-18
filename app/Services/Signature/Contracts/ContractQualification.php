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
 *     content.qualification {intro, club, heading}  — '' = padrão
 *
 * `heading` (16/12/2026, decisão do usuário) é o cabeçalho no alto do
 * contrato, "CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: …", livre.
 * {contratada} vira o nome da(s) contratada(s) em maiúsculas ({contratante},
 * o de quem contrata — desde 18/12/2026 o clube pode ser o contratado); no aditivo,
 * {aditivo} vira "1º TERMO ADITIVO AO CONTRATO CT-e - 12/26". O texto sai
 * como foi digitado (não é passado para maiúsculas).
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

    public const HEADING = 'CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: CLUBE DOS FUNCIONÁRIOS DA CSN E {contratada}.';

    public const HEADING_ADDENDUM = '{aditivo} DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: CLUBE DOS FUNCIONÁRIOS DA CSN E {contratada}.';

    /**
     * O clube como CONTRATADO (18/12/2026): quem contrata vem primeiro.
     * {contratante} e {contratada} são o nome de quem tem aquele papel — com
     * o clube contratado, {contratante} é a outra parte.
     */
    /** Como o cabeçalho chama o clube ({contratante} ou {contratada}, conforme o papel). */
    public const CLUB_HEADING_NAME = 'CLUBE DOS FUNCIONÁRIOS DA CSN';

    public const HEADING_CLUB_CONTRACTED = 'CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: {contratante} E CLUBE DOS FUNCIONÁRIOS DA CSN.';

    public const HEADING_ADDENDUM_CLUB_CONTRACTED = '{aditivo} DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: {contratante} E CLUBE DOS FUNCIONÁRIOS DA CSN.';

    public const MAX = 1500;

    /** Os campos de cada texto, na ordem em que a tela oferece. */
    public const FIELDS = [
        'club' => ['nome', 'endereço', 'cnpj', 'inscrição estadual', 'presidente'],
        'pj' => ['nome', 'endereço', 'documento', 'representante', 'cpf do representante', 'detalhes'],
        'pf' => ['nome', 'endereço', 'documento', 'detalhes'],
        'heading' => ['contratante', 'contratada', 'aditivo'],
    ];

    /** Outros jeitos de escrever o mesmo campo. */
    private const ALIASES = [
        'cnpj' => 'documento',
        'cpf' => 'documento',
        'razao social' => 'nome',
        'cpf representante' => 'cpf do representante',
        'ie' => 'inscricao estadual',
    ];

    /** O cabeçalho padrão, pelo papel do clube e por ser aditivo. */
    public static function headingDefault(bool $clubeContratado, bool $aditivo): string
    {
        return match (true) {
            $clubeContratado && $aditivo => self::HEADING_ADDENDUM_CLUB_CONTRACTED,
            $clubeContratado => self::HEADING_CLUB_CONTRACTED,
            $aditivo => self::HEADING_ADDENDUM,
            default => self::HEADING,
        };
    }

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
            'heading' => self::HEADING,
            'heading_addendum' => self::HEADING_ADDENDUM,
            'heading_club_contracted' => self::HEADING_CLUB_CONTRACTED,
            'heading_addendum_club_contracted' => self::HEADING_ADDENDUM_CLUB_CONTRACTED,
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
     * Como `fill`, mas para texto simples (o cabeçalho): nada é escapado aqui,
     * quem desenha escapa.
     *
     * @param  array<string, string>  $valores
     */
    public static function fillPlain(string $texto, array $valores): string
    {
        return (string) preg_replace_callback('/\{([^{}]{1,40})\}/u', function ($m) use ($valores) {
            $chave = self::key($m[1]);

            return array_key_exists($chave, $valores) ? $valores[$chave] : $m[0];
        }, $texto);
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
