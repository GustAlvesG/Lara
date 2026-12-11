<?php

namespace App\Services\Signature\Contracts\Import;

use Illuminate\Support\Str;

/**
 * Decide o papel de cada parágrafo de um Word importado (10/12/2026): título,
 * abertura (qualificação), considerando, título de cláusula, item, subitem,
 * continuação do item, fecho e assinaturas.
 *
 * Como decide (docs/funcionalidades/contratos.md, "Novo contrato a partir de
 * um Word"):
 *
 *  1. Lê as pistas de cada parágrafo: o marcador do começo ("CLÁUSULA 2ª",
 *     "2.1", "a)", "§ 1º", "Parágrafo único"), digitado ou da numeração
 *     automática do Word; o estilo de título; negrito; maiúsculas; tamanho.
 *  2. Descobre o PADRÃO do próprio documento: o primeiro jeito de marcar
 *     cláusula, na ordem de confiança, que aparece pelo menos duas vezes. Um
 *     Word mal formatado costuma ser coerente no erro.
 *  3. Confere a sequência: um "1." depois da cláusula 5 é lista dentro dela,
 *     não cláusula nova; um salto (4 → 6) é aceito e vira aviso.
 *  4. Dentro da cláusula: "3.1" é item, "3.1.1" é subitem; alínea, inciso,
 *     marcador e "Parágrafo único" continuam o item anterior (decisão do
 *     usuário, 10/12/2026); parágrafo sem número continua o item quando a
 *     cláusula numera os itens, e vira item quando não numera.
 *
 * O mesmo montador serve à marcação manual (`fromSegments`: a pessoa diz onde
 * começa e termina cada parte) e ao desempate pelo Claude (`fromCoarse`).
 * O texto nunca muda aqui: só se decide o papel e quanto do começo é número.
 */
class StructureDetector
{
    public const ROLES = ['title', 'opening', 'consideration', 'heading', 'heading_title', 'item', 'continuation', 'closing', 'signature', 'ignore'];

    /** Tipos de trecho da marcação manual. */
    public const SEGMENT_TYPES = ['opening', 'considerations', 'clause', 'closing', 'ignore'];

    private const ORDINAL = '(?:(?:d[eé]cima|vig[eé]sima|trig[eé]sima|quadrag[eé]sima|quinquag[eé]sima)(?:[\s\-]*(?:primeira|segunda|terceira|quarta|quinta|sexta|s[eé]tima|oitava|nona))?|primeira|segunda|terceira|quarta|quinta|sexta|s[eé]tima|oitava|nona|[uú]nica)';

    /** @var array<int, array<string, mixed>> pistas por parágrafo */
    private array $f = [];

    /** @var array<int, array<string, mixed>> */
    private array $doubts = [];

    /* ------------------------------------------------------------------ */
    /*  Entradas                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Organização automática.
     *
     * @param  array<int, array<string, mixed>>  $ps
     * @return array{roles: array<int, array<string, mixed>>, doubts: array<int, array<string, mixed>>, clauses: int, pattern: ?string}
     */
    public function detect(array $ps): array
    {
        $this->prepare($ps);
        $n = count($ps);

        [$cabecalhos, $padrao] = $this->headings($ps);

        $fecho = $this->closingStart($ps, $cabecalhos === [] ? 0 : end($cabecalhos));
        $cabecalhos = array_values(array_filter($cabecalhos, fn(int $h) => $h < $fecho));

        $regioes = array_fill(0, $n, 'ignore');
        $primeiro = $cabecalhos[0] ?? $fecho;

        foreach ($this->preamble($ps, $primeiro) as $i => $papel) {
            $regioes[$i] = $papel;
        }

        for ($i = $fecho; $i < $n; $i++) {
            $regioes[$i] = $this->isClosingSentence($ps[$i]['text']) ? 'closing' : 'signature';
        }

        $clausulas = [];

        foreach ($cabecalhos as $k => $h) {
            $fim = $cabecalhos[$k + 1] ?? $fecho;
            $clausulas[] = ['heading' => $h, 'body' => $this->rangeOf($h + 1, $fim - 1)];
        }

        if ($padrao === 'caps') {
            $this->doubt(null, 'O Word não numera as cláusulas: reconheci os títulos pelas linhas curtas em maiúsculas ou negrito. Confira se cada cláusula começou no lugar certo.', 'pattern');
        }

        $roles = $this->assemble($ps, $regioes, $clausulas);

        return ['roles' => $roles, 'doubts' => $this->doubts, 'clauses' => count($clausulas), 'pattern' => $padrao];
    }

    /**
     * Marcação manual: a pessoa apontou onde começa e termina cada parte.
     * Parágrafo fora de qualquer trecho é ignorado. Dentro de um trecho de
     * cláusula, o primeiro parágrafo é o título quando parece título; o resto
     * segue as mesmas regras de item, subitem e continuação.
     *
     * @param  array<int, array<string, mixed>>  $ps
     * @param  array<int, array{start: int, end: int, type: string}>  $segments
     * @return array{roles: array<int, array<string, mixed>>, doubts: array<int, array<string, mixed>>, clauses: int, pattern: ?string}
     */
    public function fromSegments(array $ps, array $segments): array
    {
        $this->prepare($ps);
        $n = count($ps);
        $regioes = array_fill(0, $n, 'ignore');
        $clausulas = [];

        usort($segments, fn($a, $b) => $a['start'] <=> $b['start']);

        foreach ($segments as $s) {
            $ini = max(0, (int) $s['start']);
            $fim = min($n - 1, (int) $s['end']);

            if ($fim < $ini) {
                continue;
            }

            switch ($s['type']) {
                case 'opening':
                    $titulo = true;

                    foreach ($this->rangeOf($ini, $fim) as $i) {
                        // As primeiras linhas curtas em destaque da abertura são o título do contrato.
                        $f = $this->f[$i];
                        $titulo = $titulo && $i - $ini < 3 && $ini < 6 && ($f['caps'] || $f['center'] || $f['bold'])
                            && $f['words'] <= 25 && !$this->isPreamble($ps[$i]['text']);
                        $regioes[$i] = $titulo ? 'title' : 'opening';
                    }
                    break;

                case 'considerations':
                    foreach ($this->rangeOf($ini, $fim) as $i) {
                        $regioes[$i] = $this->f[$i]['consid'] || $i === $ini ? 'consideration' : 'consideration_cont';
                    }
                    // "CONSIDERANDO QUE:" sozinho é a frase de abertura dos considerandos: o Lara escreve.
                    if (preg_match('/^\s*considerando\s*(que)?\s*:?\s*$/iu', $ps[$ini]['text'])) {
                        $regioes[$ini] = 'ignore';
                    }
                    break;

                case 'closing':
                    foreach ($this->rangeOf($ini, $fim) as $i) {
                        $regioes[$i] = $this->isClosingSentence($ps[$i]['text']) ? 'closing' : 'signature';
                    }
                    break;

                case 'clause':
                    $pareceTitulo = $this->looksLikeHeading($ini);
                    $clausulas[] = [
                        'heading' => $pareceTitulo ? $ini : null,
                        'body' => $this->rangeOf($pareceTitulo ? $ini + 1 : $ini, $fim),
                        'first' => $ini,
                    ];
                    break;
            }
        }

        return [
            'roles' => $this->assemble($ps, $regioes, $clausulas),
            'doubts' => $this->doubts,
            'clauses' => count($clausulas),
            'pattern' => 'manual',
        ];
    }

    /**
     * O papel de cada parágrafo dito pelo Claude (só o papel — o texto é
     * sempre o do arquivo).
     *
     * @param  array<int, array<string, mixed>>  $ps
     * @param  array<int, string>  $coarse  title|opening|consideration|heading|item|subitem|continuation|closing|ignore
     * @return array{roles: array<int, array<string, mixed>>, doubts: array<int, array<string, mixed>>, clauses: int, pattern: ?string}
     */
    public function fromCoarse(array $ps, array $coarse): array
    {
        $this->prepare($ps);
        $n = count($ps);
        $regioes = array_fill(0, $n, 'ignore');
        $clausulas = [];
        $atual = null;
        $forcados = [];

        for ($i = 0; $i < $n; $i++) {
            $papel = $coarse[$i] ?? 'ignore';

            if (in_array($papel, ['title', 'opening', 'consideration', 'closing', 'ignore'], true)) {
                if ($atual !== null) {
                    $clausulas[] = $atual;
                    $atual = null;
                }

                $regioes[$i] = $papel === 'closing'
                    ? ($this->isClosingSentence($ps[$i]['text']) ? 'closing' : 'signature')
                    : $papel;
                continue;
            }

            if ($papel === 'heading') {
                if ($atual !== null) {
                    $clausulas[] = $atual;
                }

                $atual = ['heading' => $i, 'body' => []];
                continue;
            }

            // item, subitem, continuation
            $atual ??= ['heading' => null, 'body' => [], 'first' => $i];
            $atual['body'][] = $i;
            $forcados[$i] = $papel;
        }

        if ($atual !== null) {
            $clausulas[] = $atual;
        }

        return [
            'roles' => $this->assemble($ps, $regioes, $clausulas, $forcados),
            'doubts' => $this->doubts,
            'clauses' => count($clausulas),
            'pattern' => 'claude',
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Marcadores                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * O marcador do começo de um texto (ou de um rótulo de numeração automática).
     *
     * @return array{type: ?string, n: ?string, int: ?int, rest: string, len: int}
     */
    public static function marker(string $texto, bool $label = false): array
    {
        $nada = ['type' => null, 'n' => null, 'int' => null, 'rest' => $texto, 'len' => 0];
        $t = $texto;

        $resultado = function (string $tipo, ?string $n, ?int $inteiro, array $m) use ($t) {
            $resto = $m['rest'] ?? '';
            $len = mb_strlen($t) - mb_strlen($resto);

            return ['type' => $tipo, 'n' => $n, 'int' => $inteiro, 'rest' => $resto, 'len' => max(0, $len)];
        };

        // CLÁUSULA 2ª / CLÁUSULA SEGUNDA / CLÁUSULA II / Cláusula 2 -
        if (preg_match('/^\s*CL[AÁ]USULA\s+(?<n>\d{1,3}|' . self::ORDINAL . '|[IVXLC]{1,7}(?![\p{L}]))\s*(?:ª|º|°|a(?![\p{L}]))?\s*(?:[\-–—:.)]+\s*)?(?<rest>.*)$/isu', $t, $m)) {
            $n = trim($m['n']);
            $inteiro = ctype_digit($n) ? (int) $n : (self::ordinalToInt($n) ?? self::romanToInt($n));

            return $resultado('clause', (string) ($inteiro ?? $n), $inteiro, $m);
        }

        if (preg_match('/^\s*(?:par[aá]grafo\s+(?:[uú]nico|primeiro|segundo|terceiro|quarto|quinto|sexto|s[eé]timo|oitavo|nono|d[eé]cimo|\d{1,2}\s*[ºo°]?)|§\s*(?:\d{1,2}\s*[ºo°]?|[uú]nico))\s*(?:[\-–—:.]+\s*)?(?<rest>.*)$/isu', $t, $m)) {
            return $resultado('paragrafo', null, null, $m);
        }

        if (preg_match('/^\s*considerando\b(?<rest>.*)$/isu', $t, $m)) {
            return ['type' => 'consid', 'n' => null, 'int' => null, 'rest' => $t, 'len' => 0];
        }

        // 2.1 / 2.1.1. / 2.1 – (o número não pode ser milhar: "1.000,00")
        $caminho = $label
            ? '/^\s*(?<n>\d{1,3}(?:\.\d{1,3}){1,4})\.?\s*(?<rest>.*)$/su'
            : '/^\s*(?<n>\d{1,3}(?:\.\d{1,3}){1,4})(?![\d,])\.?\)?\s*(?:[\-–—:]+\s*)?(?<rest>\S.*)$/su';

        if (preg_match($caminho, $t, $m) && !preg_match('/^\d{1,3}\.\d{3}(?!\.)/', trim($m['n']) . ($label ? '' : ' '))) {
            return $resultado('path', $m['n'], null, $m);
        }

        // 1. / 1) / 1 - / 1º
        $inteiro = $label
            ? '/^\s*(?<n>\d{1,3})\s*[.)ºo°\-–—:]?\s*(?<rest>.*)$/su'
            : '/^\s*(?<n>\d{1,2})(?:\s*[.)º°]|\s+[\-–—])\s*(?<rest>\S.*)$/su';

        if (preg_match($inteiro, $t, $m)) {
            return $resultado('int', $m['n'], (int) $m['n'], $m);
        }

        // I - / II. / IV)
        if (preg_match('/^\s*(?<n>[IVXLC]{1,6})\s*(?:[.)]|\s?[\-–—])\s*(?<rest>' . ($label ? '.*' : '\S.*') . ')$/su', $t, $m)) {
            return $resultado('roman', $m['n'], self::romanToInt($m['n']), $m);
        }

        // a) / (a) / a. / a -
        if (preg_match('/^\s*(?:\(\s*(?<n>[a-zA-Z])\s*\)|(?<n2>[a-zA-Z])\s*\)|(?<n3>[a-z])\s*[.\-–—]\s)\s*(?<rest>' . ($label ? '.*' : '\S.*') . ')$/su', $t, $m)) {
            return $resultado('alinea', ($m['n'] ?? '') ?: (($m['n2'] ?? '') ?: ($m['n3'] ?? '')), null, $m);
        }

        // Marcadores digitados: • – ·
        if (!$label && preg_match('/^\s*[•·▪●○◦►\-–]\s+(?<rest>\S.*)$/su', $t, $m)) {
            return $resultado('bullet', null, null, $m);
        }

        return $nada;
    }

    /** O texto começa com algo que abre parte nova do contrato? (para separar linhas e não juntar frases) */
    public static function startsWithMarker(string $texto): bool
    {
        $m = self::marker($texto);

        return in_array($m['type'], ['clause', 'path', 'paragrafo', 'consid', 'alinea'], true)
            || ($m['type'] === 'int' && preg_match('/^\s*\d{1,2}\s*[.)]/u', $texto));
    }

    public static function ordinalToInt(string $palavra): ?int
    {
        $p = mb_strtolower(Str::ascii(trim($palavra)));
        $p = (string) preg_replace('/[\s\-]+/', ' ', $p);

        if ($p === 'unica') {
            return 1;
        }

        $dezenas = ['decima' => 10, 'vigesima' => 20, 'trigesima' => 30, 'quadragesima' => 40, 'quinquagesima' => 50];
        $unidades = ['primeira' => 1, 'segunda' => 2, 'terceira' => 3, 'quarta' => 4, 'quinta' => 5, 'sexta' => 6, 'setima' => 7, 'oitava' => 8, 'nona' => 9];

        $total = 0;

        foreach (explode(' ', $p) as $parte) {
            if (isset($dezenas[$parte])) {
                $total += $dezenas[$parte];
            } elseif (isset($unidades[$parte])) {
                $total += $unidades[$parte];
            } else {
                return null;
            }
        }

        return $total > 0 ? $total : null;
    }

    public static function romanToInt(string $romano): ?int
    {
        $r = strtoupper(trim($romano));

        if ($r === '' || !preg_match('/^[IVXLC]+$/', $r)) {
            return null;
        }

        $valores = ['I' => 1, 'V' => 5, 'X' => 10, 'L' => 50, 'C' => 100];
        $total = 0;

        for ($i = 0, $n = strlen($r); $i < $n; $i++) {
            $v = $valores[$r[$i]];
            $prox = $i + 1 < $n ? $valores[$r[$i + 1]] : 0;
            $total += $v < $prox ? -$v : $v;
        }

        return $total > 0 && self::roman($total) === $r ? $total : null;
    }

    public static function roman(int $n): string
    {
        $mapa = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
        $out = '';

        foreach ($mapa as $letra => $valor) {
            while ($n >= $valor) {
                $out .= $letra;
                $n -= $valor;
            }
        }

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /*  Pistas                                                             */
    /* ------------------------------------------------------------------ */

    private function prepare(array $ps): void
    {
        $this->f = [];
        $this->doubts = [];

        foreach ($ps as $i => $p) {
            $texto = (string) $p['text'];
            $rotulo = (string) ($p['num'] ?? '');

            $digitado = self::marker($texto);
            $automatico = $rotulo !== '' ? self::marker($rotulo, true) : null;

            // Número automático E digitado iguais ("1.1 1.1 O valor"): fica um só (o digitado sai do texto).
            $marcador = $automatico && $automatico['type'] !== null ? $automatico : $digitado;
            $duplicado = $automatico && $automatico['type'] !== null && $digitado['type'] === $automatico['type']
                && $digitado['n'] !== null && $digitado['n'] === $automatico['n'];

            $resto = $automatico && $automatico['type'] !== null
                ? ($duplicado ? $digitado['rest'] : $texto)
                : $digitado['rest'];

            $palavras = count(preg_split('/\s+/u', trim($resto)) ?: []);

            $this->f[$i] = [
                'auto' => $automatico !== null && $automatico['type'] !== null,
                'mk' => $marcador,
                // Quantos caracteres do começo do TEXTO são número digitado (a tirar).
                'strip' => $automatico && $automatico['type'] !== null ? ($duplicado ? $digitado['len'] : 0) : $digitado['len'],
                'rest' => trim($resto),
                'words' => $palavras,
                'short' => $palavras <= 12 && mb_strlen($resto) <= 110,
                'caps' => (bool) ($p['caps'] ?? false),
                'bold' => (bool) ($p['bold'] ?? false),
                'outline' => $p['outline'] ?? null,
                'ilvl' => $p['ilvl'] ?? null,
                'list' => $p['list'] ?? null,
                'kind' => $p['kind'] ?? 'p',
                'center' => (bool) ($p['center'] ?? false),
                'endsColon' => (bool) preg_match('/:\s*$/u', $texto),
                'endsPeriod' => (bool) preg_match('/[.;]\s*$/u', $texto),
                'consid' => $digitado['type'] === 'consid',
                // Linha de assinatura: sublinhados e quase nada de texto (um "R$ ______" no meio do item não é).
                'sig' => (bool) preg_match('/_{5,}/u', $texto) && count(preg_split('/\s+/u', trim((string) preg_replace('/_+/u', ' ', $texto))) ?: []) <= 8,
            ];
        }
    }

    /**
     * Os títulos de cláusula e o padrão escolhido.
     *
     * @return array{0: array<int, int>, 1: ?string}
     */
    private function headings(array $ps): array
    {
        $n = count($ps);
        $candidatos = ['word' => [], 'outline' => [], 'autoL0' => [], 'int' => [], 'roman' => [], 'caps' => []];

        for ($i = 0; $i < $n; $i++) {
            $f = $this->f[$i];
            $mk = $f['mk'];
            $realce = $f['caps'] || $f['bold'];

            if ($f['kind'] !== 'p' || $f['sig']) {
                continue;
            }

            if ($mk['type'] === 'clause') {
                $candidatos['word'][] = $i;
                continue;
            }

            if ($f['outline'] === 0 && $f['short'] && !$f['consid']) {
                $candidatos['outline'][] = $i;
            }

            if ($f['auto'] && in_array($mk['type'], ['int', 'roman'], true) && (int) $f['ilvl'] === 0 && $f['short'] && $realce && !$f['endsPeriod']) {
                $candidatos['autoL0'][] = $i;
            }

            if (!$f['auto'] && $mk['type'] === 'int' && $f['short'] && $realce && !$f['endsPeriod']) {
                $candidatos['int'][] = $i;
            }

            if (!$f['auto'] && $mk['type'] === 'roman' && $f['short'] && $f['caps']) {
                $candidatos['roman'][] = $i;
            }

            if ($mk['type'] === null && $f['words'] <= 10 && ($f['caps'] || ($f['bold'] && !$f['endsPeriod']))
                && !$f['endsColon'] && !$this->isClosingSentence($ps[$i]['text']) && !preg_match('/^\s*testemunhas?\b/iu', $ps[$i]['text'])) {
                $candidatos['caps'][] = $i;
            }
        }

        $minimo = $n < 15 ? 1 : 2;
        $escolhido = null;

        foreach (['word', 'outline', 'autoL0', 'int', 'roman', 'caps'] as $padrao) {
            if (count($candidatos[$padrao]) >= $minimo) {
                $escolhido = $padrao;
                break;
            }
        }

        if ($escolhido === null) {
            return [[], null];
        }

        $lista = $candidatos[$escolhido];

        // Os títulos fracos (maiúsculas) não valem antes do fim da qualificação: ali é o título do contrato.
        if (in_array($escolhido, ['caps', 'outline'], true)) {
            $fimAbertura = $this->preambleEnd($ps, $lista[0] ?? $n);
            $lista = array_values(array_filter($lista, fn(int $i) => $i > $fimAbertura));

            // O título do contrato no alto ("CONTRATO DE PRESTAÇÃO DE SERVIÇOS") também não.
            $lista = array_values(array_filter($lista, fn(int $i) => !preg_match('/^\s*(contrato|instrumento|termo)\b/iu', $ps[$i]['text']) || $i > 3));
        }

        // "CLÁUSULA" escrito vale sempre, mesmo quando o padrão é outro.
        if ($escolhido !== 'word') {
            $lista = array_values(array_unique(array_merge($lista, $candidatos['word'])));
            sort($lista);
        }

        // Sequência: 1, 2, 3… Um "1" depois de já ter cláusula é lista recomeçando, não cláusula.
        $aceitos = [];

        foreach ($lista as $i) {
            $mk = $this->f[$i]['mk'];
            $numero = $mk['int'] ?? (ctype_digit((string) $mk['n']) ? (int) $mk['n'] : null);
            $esperado = count($aceitos) + 1;

            if ($numero !== null && $mk['type'] !== 'clause' && $numero === 1 && $aceitos !== []) {
                continue;
            }

            if ($numero !== null && $numero !== $esperado) {
                $this->doubt($i, 'No Word esta era a cláusula ' . $numero . ', mas vem depois da ' . ($esperado - 1)
                    . '. O Lara numera na ordem: ela ficou ' . $esperado . '. Confira se não faltou nem sobrou cláusula.', 'sequence');
            }

            $aceitos[] = $i;
        }

        return [$aceitos, $escolhido];
    }

    /** Onde termina a qualificação das partes: o último parágrafo com cara de abertura antes de $limite. */
    private function preambleEnd(array $ps, int $limite): int
    {
        $fim = -1;
        $teto = min($limite, (int) ceil(count($ps) * 0.5));

        for ($i = 0; $i < $teto; $i++) {
            if ($this->isPreamble($ps[$i]['text'])) {
                $fim = $i;
            }
        }

        return $fim;
    }

    private function isPreamble(string $texto): bool
    {
        return (bool) preg_match('/\b(de um lado|de outro lado|pelo presente|doravante|denominad[ao]|resolvem|t[eê]m entre si|justo e (contratado|acordado)|cnpj|inscrit[ao] no|considerando|qualifica|partes)\b/iu', $texto);
    }

    /** "E por estarem justas…", a data, "Testemunhas", as linhas de assinatura. */
    private function isClosingSentence(string $texto): bool
    {
        return (bool) preg_match('/^\s*(e,?\s+)?(assim,?\s+)?por\s+estarem\b|\bjust[oa]s?\s+e\s+(contratad|acordad)|^\s*e,?\s+por\s+ser|firmam\s+o\s+presente|assinam\s+o\s+presente|em\s+\w+\s+vias\s+de\s+igual/iu', $texto)
            || (bool) preg_match('/^\s*[\p{L}\s]{3,40},\s*(\d{1,2}|_{2,})\s*(de)?\s*([\p{L}]+|_{2,})\s*(de)?\s*(\d{4}|_{2,})\.?\s*$/u', $texto);
    }

    /** O primeiro parágrafo do fecho: depois do último título, a primeira frase de fecho ou linha de assinatura. */
    private function closingStart(array $ps, int $ultimoTitulo): int
    {
        $n = count($ps);

        for ($i = $ultimoTitulo + 1; $i < $n; $i++) {
            $texto = $ps[$i]['text'];

            if ($this->isClosingSentence($texto) || $this->f[$i]['sig'] || preg_match('/^\s*testemunhas?\s*:?\s*$/iu', $texto)) {
                return $i;
            }
        }

        return $n;
    }

    /**
     * Antes da primeira cláusula: título do contrato, abertura (qualificação)
     * e considerandos.
     *
     * @return array<int, string>
     */
    private function preamble(array $ps, int $primeiraClausula): array
    {
        $papeis = [];
        $abriu = false;
        // Depois de um "CONSIDERANDO QUE:" sozinho na linha, a lista que vem
        // (I –, II –, a), …) são os considerandos.
        $lista = false;

        for ($i = 0; $i < $primeiraClausula; $i++) {
            $texto = $ps[$i]['text'];
            $f = $this->f[$i];

            if (!$abriu && $i < 4 && ($f['caps'] || $f['center'] || $f['bold']) && $f['words'] <= 25 && !$this->isPreamble($texto) && !$f['consid']) {
                $papeis[$i] = 'title';
                continue;
            }

            $abriu = true;

            if ($f['consid']) {
                $cabecalho = (bool) preg_match('/^\s*considerando\s*(que)?\s*:?\s*$/iu', $texto);
                $papeis[$i] = $cabecalho ? 'ignore' : 'consideration';
                $lista = $cabecalho;
                continue;
            }

            if ($lista) {
                if (preg_match('/\b(resolvem|t[eê]m entre si|mediante as cl[aá]usulas)\b/iu', $texto)) {
                    $lista = false;
                    $papeis[$i] = 'opening';
                    continue;
                }

                $marcado = in_array($f['mk']['type'], ['roman', 'alinea', 'int', 'bullet', 'path'], true) || ($ps[$i]['list'] ?? null);
                $anterior = $ps[$i - 1]['text'] ?? '';
                $papeis[$i] = $marcado || preg_match('/[;.:]\s*$/u', $anterior) || ($papeis[$i - 1] ?? null) === 'ignore'
                    ? 'consideration'
                    : 'consideration_cont';
                continue;
            }

            // Linha que continua um considerando (enumeração sem "CONSIDERANDO" na frente).
            $anterior = $papeis[$i - 1] ?? null;

            if (in_array($anterior, ['consideration', 'consideration_cont'], true)
                && !preg_match('/\b(resolvem|t[eê]m entre si|mediante as cl[aá]usulas)\b/iu', $texto)) {
                $papeis[$i] = 'consideration_cont';
                continue;
            }

            $papeis[$i] = 'opening';
        }

        return $papeis;
    }

    private function looksLikeHeading(int $i): bool
    {
        $f = $this->f[$i];
        $tipo = $f['mk']['type'];

        if ($tipo === 'clause') {
            return true;
        }

        if ($tipo === 'path') {
            return false;
        }

        return $f['words'] <= 12 && !$f['endsPeriod'] && ($f['caps'] || $f['bold'] || $f['outline'] === 0 || in_array($tipo, ['int', 'roman'], true));
    }

    /* ------------------------------------------------------------------ */
    /*  Montagem                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array<int, string>  $regioes  papel dos parágrafos fora de cláusula
     * @param  array<int, array{heading: ?int, body: array<int, int>, first?: int}>  $clausulas
     * @param  array<int, string>  $forcados  item|subitem|continuation (Claude)
     * @return array<int, array<string, mixed>>
     */
    private function assemble(array $ps, array $regioes, array $clausulas, array $forcados = []): array
    {
        $roles = [];

        foreach ($regioes as $i => $papel) {
            $roles[$i] = ['role' => $papel === 'consideration_cont' ? 'consideration' : $papel, 'cont' => $papel === 'consideration_cont'];
        }

        foreach ($clausulas as $k => $c) {
            $h = $c['heading'];
            $origClausula = (string) ($k + 1);
            $corpo = $c['body'];
            $nivelAuto = null;

            if ($h !== null) {
                $f = $this->f[$h];
                $mk = $f['mk'];

                if ($mk['int'] !== null) {
                    $origClausula = (string) $mk['int'];
                }

                if ($f['auto']) {
                    $nivelAuto = (int) $f['ilvl'];
                }

                [$titulo, $carrega, $tiraTitulo] = $this->titleOf($ps, $h, $f);

                // Título sozinho na linha de baixo ("CLÁUSULA SEGUNDA" / "DO PREÇO").
                if ($titulo === '' && !$carrega && isset($corpo[0])) {
                    $prox = $corpo[0];
                    $fp = $this->f[$prox];

                    if ($fp['mk']['type'] === null && $fp['words'] <= 10 && ($fp['caps'] || $fp['bold']) && !$fp['endsPeriod']) {
                        $titulo = $this->cleanTitle($ps[$prox]['text']);
                        $roles[$prox] = ['role' => 'heading_title', 'clause' => $k];
                        array_shift($corpo);
                    }
                }

                if ($titulo === '') {
                    $this->doubt($h, 'A cláusula ' . ($k + 1) . ' veio sem título: dê um nome a ela.', 'title');
                }

                $roles[$h] = [
                    'role' => 'heading',
                    'clause' => $k,
                    'title' => mb_substr($titulo, 0, 200),
                    'orig' => $origClausula,
                    // Título e texto na mesma linha: o que vem depois do título vira o primeiro item.
                    'carry' => $carrega,
                    'strip' => $carrega ? $tiraTitulo : 0,
                    'carry_orig' => $carrega ? $origClausula . '.1' : null,
                ];
            } else {
                $this->doubt($c['first'] ?? ($corpo[0] ?? null), 'A cláusula ' . ($k + 1) . ' começa direto no texto, sem título: dê um nome a ela.', 'title');
            }

            $this->classifyBody($ps, $k, $origClausula, $corpo, $roles, $nivelAuto, $forcados, $h !== null && ($roles[$h]['carry'] ?? false));
        }

        ksort($roles);

        return $roles;
    }

    /**
     * O título da cláusula a partir do parágrafo do título.
     *
     * @return array{0: string, 1: bool, 2: int} título, se sobra texto para virar item, quantos caracteres tirar
     */
    private function titleOf(array $ps, int $h, array $f): array
    {
        $texto = (string) $ps[$h]['text'];
        $resto = $f['mk']['type'] !== null ? $f['rest'] : trim($texto);
        $tiraNumero = mb_strlen($texto) - mb_strlen(ltrim(mb_substr($texto, $f['strip'])));

        if ($resto === '') {
            return ['', false, 0];
        }

        $palavras = count(preg_split('/\s+/u', $resto) ?: []);

        if ($palavras <= 12 && !preg_match('/[.;]\s*$/u', $resto)) {
            return [$this->cleanTitle($resto), false, 0];
        }

        // "CLÁUSULA PRIMEIRA – DO OBJETO: O presente contrato…" → título + texto.
        if (preg_match('/^(?<t>[^:.;]{2,90}?)\s*[:.\-–—]\s+(?<x>\S.+)$/su', $resto, $m)
            && count(preg_split('/\s+/u', trim($m['t'])) ?: []) <= 10
            && (mb_strtoupper($m['t']) === $m['t'] || ($f['bold'] ?? false))) {
            $antes = mb_strlen($texto) - mb_strlen($m['x']);

            return [$this->cleanTitle($m['t']), true, $antes];
        }

        // Sem título: o texto todo é o primeiro item.
        return ['', true, $f['strip'] > 0 ? $tiraNumero : 0];
    }

    private function cleanTitle(string $titulo): string
    {
        $titulo = trim((string) preg_replace('/\s+/u', ' ', $titulo), " \t-–—:.;,");

        if ($titulo !== '' && mb_strtoupper($titulo) === $titulo) {
            $titulo = mb_strtolower($titulo);
        }

        return Str::ucfirst($titulo);
    }

    /**
     * Itens, subitens e continuações de uma cláusula.
     *
     * @param  array<int, int>  $corpo
     * @param  array<int, array<string, mixed>>  $roles
     */
    private function classifyBody(array $ps, int $k, string $origClausula, array $corpo, array &$roles, ?int $nivelAuto, array $forcados, bool $temItem): void
    {
        // A cláusula numera os itens? (algum "3.1", ou lista automática decimal)
        $numerada = false;

        foreach ($corpo as $i) {
            $f = $this->f[$i];

            if ($f['mk']['type'] === 'path' || ($f['auto'] && $f['mk']['type'] === 'int' && !$this->isEnumeration($i))) {
                $numerada = true;
                break;
            }
        }

        $n1 = $temItem ? 1 : 0;
        $n2 = 0;
        $haItem = $temItem;
        $ultimoItem = null;

        foreach ($corpo as $i) {
            $f = $this->f[$i];
            $mk = $f['mk'];
            $papel = null;
            $nivel = 1;
            $tira = 0;
            $prefixo = '';
            $orig = null;

            if (isset($forcados[$i])) {
                $papel = $forcados[$i] === 'continuation' ? 'continuation' : 'item';
                $nivel = $forcados[$i] === 'subitem' ? 2 : 1;
                $tira = in_array($mk['type'], ['path', 'int', 'clause'], true) ? $f['strip'] : 0;

                if ($papel === 'item' && $mk['type'] === 'path') {
                    $orig = $mk['n'];
                }
            } elseif ($mk['type'] === 'path') {
                $segs = explode('.', trim((string) $mk['n'], '.'));
                $profundidade = count($segs) - 1;
                $papel = 'item';
                $nivel = $profundidade >= 2 ? 2 : 1;
                $tira = $f['strip'];
                $orig = implode('.', $segs);

                if ($profundidade > 2) {
                    $this->doubt($i, 'O item ' . $orig . ' tinha mais níveis do que o Lara usa (item e subitem): virou subitem.', 'depth');
                }

                // A numeração do Word pulava (2.1 → 2.3): o Lara renumera e avisa.
                if ($nivel === 1 && count($segs) === 2 && (int) $segs[1] !== $n1 + 1) {
                    $this->doubt($i, 'No Word este era o item ' . $orig . ', mas vem depois do ' . $origClausula . '.' . $n1
                        . '. O Lara numera na ordem. Confira se não faltou nem sobrou item.', 'sequence');
                }

                if ($segs[0] !== $origClausula && ctype_digit($origClausula)) {
                    $this->doubt($i, 'O item ' . $orig . ' estava dentro da cláusula ' . $origClausula . ' no Word. Confira se está no lugar certo.', 'number');
                }
            } elseif ($f['auto'] && in_array($mk['type'], ['int', 'roman', 'alinea'], true)) {
                $relativo = $nivelAuto !== null ? (int) $f['ilvl'] - $nivelAuto : (int) $f['ilvl'] + 1;

                if ($mk['type'] !== 'int' || $this->isEnumeration($i) || $relativo >= 3) {
                    $papel = $haItem ? 'continuation' : 'item';
                    $prefixo = $papel === 'continuation' ? trim((string) ($ps[$i]['num'] ?? '')) . ' ' : '';
                } else {
                    $papel = 'item';
                    $nivel = $relativo >= 2 && $haItem ? 2 : 1;
                }
            } elseif ($mk['type'] === 'int') {
                if ($this->isEnumeration($i) && $haItem) {
                    $papel = 'continuation';
                } else {
                    $papel = 'item';
                    $tira = $f['strip'];
                }
            } elseif (in_array($mk['type'], ['alinea', 'roman', 'paragrafo', 'bullet'], true) || $f['list'] === 'bullet' || $f['kind'] === 'table') {
                $papel = $haItem ? 'continuation' : 'item';

                if ($f['list'] === 'bullet' && $papel === 'continuation') {
                    $prefixo = '• ';
                }
            } elseif ($mk['type'] === 'clause') {
                // "CLÁUSULA" dentro do corpo (marcação manual juntou duas): vira item com aviso.
                $papel = 'item';
                $this->doubt($i, 'Este parágrafo parece o começo de outra cláusula. Se for, marque-o como cláusula.', 'heading');
            } else {
                if (!$haItem || !$numerada) {
                    $papel = 'item';
                } else {
                    $papel = 'continuation';
                    $anterior = $ultimoItem !== null ? $ps[$ultimoItem]['text'] : '';

                    if (preg_match('/[.]\s*$/u', $anterior) && preg_match('/^\p{Lu}/u', $ps[$i]['text']) && $f['words'] > 20) {
                        $this->doubt($i, 'Juntei este parágrafo, sem número no Word, ao item anterior. Se ele é um item próprio, separe.', 'join');
                    }
                }
            }

            if ($papel === 'item') {
                if ($nivel === 2 && $haItem) {
                    $n2++;
                    $orig ??= $origClausula . '.' . $n1 . '.' . $n2;
                } else {
                    $nivel = 1;
                    $n1++;
                    $n2 = 0;
                    $orig ??= $origClausula . '.' . $n1;
                }

                $haItem = true;
                $ultimoItem = $i;
            }

            $papelFinal = ['role' => $papel, 'clause' => $k];

            if ($papel === 'item') {
                $papelFinal['level'] = $nivel;
                $papelFinal['orig'] = $orig;
            }

            if ($tira > 0) {
                $papelFinal['strip'] = $tira;
            }

            if ($prefixo !== '') {
                $papelFinal['prefix'] = $prefixo;
            }

            $roles[$i] = $papelFinal;
        }
    }

    /** Lista que enumera o que o parágrafo anterior anunciou ("… seguintes:"). */
    private function isEnumeration(int $i): bool
    {
        for ($j = $i - 1; $j >= 0 && $j >= $i - 12; $j--) {
            $fj = $this->f[$j];

            if ($fj['endsColon']) {
                return true;
            }

            // Ainda dentro da mesma lista: segue procurando o "…:" que a abriu.
            if (!($fj['auto'] && $fj['list'] === $this->f[$i]['list'] && $fj['ilvl'] === $this->f[$i]['ilvl'])
                && $fj['mk']['type'] !== $this->f[$i]['mk']['type']) {
                return false;
            }
        }

        return false;
    }

    /** @return array<int, int> */
    private function rangeOf(int $a, int $b): array
    {
        return $b >= $a ? range($a, $b) : [];
    }

    private function doubt(?int $p, string $mensagem, string $tipo): void
    {
        $this->doubts[] = ['p' => $p, 'message' => $mensagem, 'kind' => $tipo];
    }
}
