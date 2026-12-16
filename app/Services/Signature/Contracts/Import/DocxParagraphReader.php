<?php

namespace App\Services\Signature\Contracts\Import;

use App\Exceptions\ContractException;
use DOMDocument;
use DOMElement;
use ZipArchive;

/**
 * Lê um .docx como uma lista de parágrafos com as PISTAS de cada um — para o
 * StructureDetector decidir o que é cláusula, item, subitem ou continuação
 * (10/12/2026, novo contrato a partir de um Word).
 *
 * A leitura é a mesma do App\Services\Signature\DocxTemplateImporter (zip +
 * DOM, sem biblioteca): estilos, numeração automática com o número que o
 * Word mostraria, negrito/itálico/sublinhado, tabelas e controles de
 * conteúdo. A diferença é o que sai: em vez de um HTML pronto, um parágrafo
 * por linha com o texto, o HTML do texto, o número automático, o nível da
 * lista, o estilo, se está todo em negrito, o recuo e se veio de tabela.
 *
 * O Word mal formatado é tratado aqui, antes da classificação:
 *  - quebra de linha (Shift+Enter) que separa "2.1 …" de "2.2 …" vira dois parágrafos;
 *  - Enter no meio da frase (texto colado de PDF ou e-mail) é desfeito;
 *  - parágrafo que é só o número ("2.1") se junta ao texto do seguinte;
 *  - alteração controlada vale aceita (o que foi apagado não volta);
 *  - tabela usada como moldura (uma coluna, ou células com texto corrido) vira
 *    parágrafos; tabela de verdade (preços, cronograma) fica tabela.
 *
 * Fonte, tamanho, cabeçalho, rodapé e imagens ficam de fora: a aparência é
 * a do papel timbrado do Lara. Desde 16/12/2026 vêm junto, como o editor
 * guarda: a cor do texto e o realce (formatação direta do trecho, não a do
 * estilo; preto e branco não contam), o alinhamento do parágrafo (`align`;
 * justificado é o padrão do contrato e não é marcado), a cor de fundo, o
 * alinhamento e a largura das colunas da tabela, e a quebra de página
 * (`break` = quebra ANTES do parágrafo; vale Ctrl+Enter, "quebra de página
 * antes" e quebra de seção que não seja contínua).
 */
class DocxParagraphReader
{
    /** Teto do XML descompactado: acima disso é arquivo errado ou zip-bomba. */
    private const MAX_XML_BYTES = 12 * 1024 * 1024;

    /** Teto de parágrafos lidos: um contrato de 80 páginas não chega perto. */
    public const MAX_PARAGRAPHS = 3000;

    private const BOLD = 1;
    private const ITALIC = 2;
    private const UNDERLINE = 4;

    /**
     * O formato de cada caractere é um inteiro: os 3 bits de cima são
     * negrito/itálico/sublinhado e o resto (`>> COLOR_SHIFT`) é o índice da
     * combinação de cores em `$colors` (0 = sem cor). Inteiro para continuar
     * valendo a comparação `===` que agrupa os trechos.
     */
    private const COLOR_SHIFT = 3;

    /** Nome do realce do Word → hex. */
    private const HIGHLIGHTS = [
        'yellow' => 'ffff00', 'green' => '00ff00', 'cyan' => '00ffff', 'magenta' => 'ff00ff',
        'blue' => '0000ff', 'red' => 'ff0000', 'darkBlue' => '000080', 'darkCyan' => '008080',
        'darkGreen' => '008000', 'darkMagenta' => '800080', 'darkRed' => '800000',
        'darkYellow' => '808000', 'darkGray' => '808080', 'lightGray' => 'c0c0c0', 'black' => '000000',
    ];

    /** @var array<int, string> índice → o style do span ("color: #…; background-color: #…") */
    private array $colors = [0 => ''];

    /** Quebra de página esperando o próximo parágrafo (ou tabela) com texto. */
    private bool $pendingBreak = false;

    /** Quebra de página no meio/fim do parágrafo que está sendo lido: vale para o seguinte. */
    private bool $breakAfter = false;

    /** @var array<string, array{name: string, outline: ?int, numId: ?string, ilvl: ?int}> */
    private array $styles = [];

    /** @var array<string, array<int, array{fmt: string, text: string, start: int, style: ?string}>> */
    private array $numbering = [];

    /** @var array<string, array<int, int>> */
    private array $counters = [];

    /** @var array<string, string> */
    private array $warnings = [];

    /** @var array<int, array<string, mixed>> */
    private array $out = [];

    /**
     * @return array{paragraphs: array<int, array<string, mixed>>, warnings: array<int, string>}
     *
     * @throws ContractException arquivo que não é .docx, vazio ou grande demais
     */
    public function read(string $path): array
    {
        $this->styles = [];
        $this->numbering = [];
        $this->counters = [];
        $this->warnings = [];
        $this->out = [];
        $this->colors = [0 => ''];
        $this->pendingBreak = false;
        $this->breakAfter = false;

        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ContractException(self::notDocxMessage());
        }

        try {
            $documento = $this->part($zip, 'word/document.xml');

            if ($documento === null) {
                throw new ContractException(self::notDocxMessage());
            }

            $this->readStyles($this->part($zip, 'word/styles.xml'));
            $this->readNumbering($this->part($zip, 'word/numbering.xml'));

            if ($zip->statName('word/comments.xml') !== false) {
                $this->warnings['comentarios'] = 'O Word tinha comentários. Eles não entram no contrato.';
            }
        } finally {
            $zip->close();
        }

        $body = $this->child($documento->documentElement, 'body');

        if ($body) {
            $this->blocks($body, false);
        }

        $paragrafos = $this->joinBrokenLines($this->joinLoneNumbers($this->out));

        if ($paragrafos === []) {
            throw new ContractException('O documento não tem texto. Confira se enviou o arquivo certo.');
        }

        $paragrafos = array_slice($paragrafos, 0, self::MAX_PARAGRAPHS);

        foreach ($paragrafos as $i => &$p) {
            $p['i'] = $i;
        }
        unset($p);

        return ['paragraphs' => $paragrafos, 'warnings' => array_values($this->warnings)];
    }

    public static function notDocxMessage(): string
    {
        return 'O arquivo não é um documento do Word (.docx). Se ele é um .doc antigo, abra no Word e use '
            . 'Arquivo → Salvar como → Documento do Word (.docx). PDF não serve: abra o original no Word.';
    }

    /* ------------------------------------------------------------------ */
    /*  Blocos                                                             */
    /* ------------------------------------------------------------------ */

    private function blocks(DOMElement $container, bool $inTable): void
    {
        foreach ($this->elements($container) as $no) {
            switch ($no->localName) {
                case 'p':
                    $this->paragraph($no, $inTable);
                    break;

                case 'tbl':
                    $this->table($no);
                    break;

                case 'sdt':
                    $conteudo = $this->child($no, 'sdtContent');

                    if ($conteudo) {
                        $this->blocks($conteudo, $inTable);
                    }
                    break;

                // Inserção em revisão no nível do bloco: vale.
                case 'ins':
                case 'customXml':
                    $this->blocks($no, $inTable);
                    break;
            }
        }
    }

    private function paragraph(DOMElement $p, bool $inTable): void
    {
        $caracteres = [];
        $formatos = [];

        $pPr = $this->child($p, 'pPr');

        // "Quebra de página antes" do parágrafo.
        if ($pPr && $this->isOn($this->child($pPr, 'pageBreakBefore'))) {
            $this->pendingBreak = true;
        }

        $this->collectRuns($p, $caracteres, $formatos);

        $estiloId = $pPr ? $this->val($this->child($pPr, 'pStyle')) : null;
        $estilo = $estiloId !== null ? ($this->styles[$estiloId] ?? null) : null;

        // Número automático: o do parágrafo vence o do estilo — inclusive numId 0 ("sem número").
        $numPr = $pPr ? $this->child($pPr, 'numPr') : null;
        $numId = '';
        $nivel = 0;

        if ($numPr) {
            $numId = (string) $this->val($this->child($numPr, 'numId'));
            $nivel = (int) ($this->val($this->child($numPr, 'ilvl')) ?? 0);
        } elseif ($estilo && $estilo['numId'] !== null) {
            $numId = $estilo['numId'];
            $nivel = $estilo['ilvl'] ?? $this->levelOfStyle($numId, (string) $estiloId);
        }

        $rotulo = '';
        $lista = null;

        $temTexto = trim(implode('', $caracteres)) !== '';

        if ($numId !== '' && $numId !== '0' && $temTexto) {
            $formato = $this->numbering[$numId][$nivel]['fmt'] ?? 'bullet';

            if ($formato === 'bullet') {
                $lista = 'bullet';
            } elseif ($formato !== 'none') {
                $lista = 'number';
                $rotulo = $this->numberLabel($numId, $nivel);
            }
        }

        $outline = $pPr ? $this->val($this->child($pPr, 'outlineLvl')) : null;
        $outline = $outline !== null ? (int) $outline : ($estilo['outline'] ?? null);

        $ind = $pPr ? $this->child($pPr, 'ind') : null;
        $recuo = $ind ? (int) ($this->attr($ind, 'left') ?? $this->attr($ind, 'start') ?? 0) : 0;
        $jc = $pPr ? $this->val($this->child($pPr, 'jc')) : null;

        $base = [
            'num' => $rotulo,
            'list' => $lista,
            'ilvl' => $lista !== null ? $nivel : null,
            'style' => $estilo['name'] ?? '',
            'outline' => $outline,
            'indent' => $recuo,
            'center' => in_array($jc, ['center'], true),
            'align' => $this->alignment($jc),
            'table' => $inTable,
            'kind' => 'p',
        ];

        // Shift+Enter separando "2.1 …" de "2.2 …": um parágrafo por linha estrutural.
        foreach ($this->splitLines($caracteres, $formatos) as $k => [$cs, $fs]) {
            $linha = $base;

            if ($k > 0) {
                // Só a primeira linha leva o número automático.
                $linha['num'] = '';
                $linha['list'] = null;
                $linha['ilvl'] = null;
            }

            $this->push($linha, $cs, $fs);
        }

        // Fim de seção que não é contínua: o que vem depois começa em outra folha.
        $secao = $pPr ? $this->child($pPr, 'sectPr') : null;

        if ($secao && !in_array($this->val($this->child($secao, 'type')), ['continuous'], true)) {
            $this->breakAfter = true;
        }

        if ($this->breakAfter) {
            $this->pendingBreak = true;
            $this->breakAfter = false;
        }
    }

    /** `jc` do Word → alinhamento do contrato; justificado (o padrão) e o resto: null. */
    private function alignment(?string $jc): ?string
    {
        return match ($jc) {
            'left', 'start' => 'left',
            'center' => 'center',
            'right', 'end' => 'right',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<int, string>  $caracteres
     * @param  array<int, int>  $formatos
     */
    private function push(array $base, array $caracteres, array $formatos): void
    {
        while ($caracteres !== [] && trim($caracteres[0]) === '') {
            array_shift($caracteres);
            array_shift($formatos);
        }

        while ($caracteres !== [] && trim((string) end($caracteres)) === '') {
            array_pop($caracteres);
            array_pop($formatos);
        }

        $texto = trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', implode('', $caracteres)));

        if ($texto === '' || count($this->out) >= self::MAX_PARAGRAPHS) {
            return;
        }

        // Linha só de sublinhados ou pontos (linha de assinatura, separador) fica: o detector reconhece o fecho por ela.
        $letras = preg_replace('/[^\p{L}]/u', '', $texto);
        $negritas = 0;
        $total = 0;

        foreach ($caracteres as $i => $c) {
            if (preg_match('/\p{L}/u', $c)) {
                $total++;
                $negritas += ($formatos[$i] & self::BOLD) ? 1 : 0;
            }
        }

        $this->out[] = $base + [
            'text' => $texto,
            'html' => $this->html($caracteres, $formatos),
            'bold' => $total > 0 && $negritas / $total >= 0.9,
            'caps' => $letras !== '' && mb_strtoupper($letras) === $letras && mb_strlen($letras) >= 3,
            'break' => $this->takeBreak(),
        ];
    }

    /** A quebra de página pendente, que passa a ser deste parágrafo. */
    private function takeBreak(): bool
    {
        $quebra = $this->pendingBreak;
        $this->pendingBreak = false;

        return $quebra;
    }

    /**
     * Uma tabela. Moldura de layout (uma coluna, ou alguma célula com texto
     * corrido) vira parágrafos, na ordem de leitura; tabela de dados fica
     * tabela, num parágrafo só.
     */
    private function table(DOMElement $tbl): void
    {
        $linhas = [];
        $estilos = [];
        $maxColunas = 0;
        $textoCorrido = false;

        foreach ($this->children($tbl, 'tr') as $tr) {
            $celulas = [];
            $daLinha = [];

            foreach ($this->children($tr, 'tc') as $tc) {
                $partes = [];
                $alinhamento = null;

                foreach ($this->elements($tc) as $no) {
                    if ($no->localName === 'p') {
                        $cs = [];
                        $fs = [];
                        $this->collectRuns($no, $cs, $fs);
                        $texto = trim(implode('', $cs));

                        if ($texto !== '') {
                            $partes[] = ['text' => $texto, 'html' => $this->html($cs, $fs)];
                            $textoCorrido = $textoCorrido || mb_strlen($texto) > 140 || str_word_count(\Illuminate\Support\Str::ascii($texto)) > 22;

                            // A célula fica com o alinhamento do primeiro parágrafo com texto.
                            $pPr = $this->child($no, 'pPr');
                            $alinhamento ??= $this->alignment($pPr ? $this->val($this->child($pPr, 'jc')) : null) ?? '';
                        }
                    }
                }

                $celulas[] = $partes;
                $daLinha[] = ['align' => $alinhamento ?: null, 'fill' => $this->cellFill($tc)];
            }

            $maxColunas = max($maxColunas, count($celulas));
            $linhas[] = $celulas;
            $estilos[] = $daLinha;
        }

        // Quebra no meio do texto de uma célula não vale para o parágrafo seguinte.
        $this->breakAfter = false;

        $assinaturas = false;

        foreach ($linhas as $celulas) {
            foreach ($celulas as $partes) {
                foreach ($partes as $parte) {
                    if (preg_match('/_{5,}|\bassinatura\b|\btestemunha/iu', $parte['text'])) {
                        $assinaturas = true;
                    }
                }
            }
        }

        if ($maxColunas <= 1 || $textoCorrido || $assinaturas) {
            // Moldura: cada célula com texto vira parágrafo — e de novo pelo caminho dos parágrafos,
            // para não perder número automático e estilo.
            foreach ($this->children($tbl, 'tr') as $tr) {
                foreach ($this->children($tr, 'tc') as $tc) {
                    $this->blocks($tc, true);
                }
            }

            return;
        }

        $html = '';
        $texto = [];
        $larguras = $this->columnWidths($tbl, $maxColunas);
        $primeira = true;

        foreach ($linhas as $r => $celulas) {
            if ($celulas === []) {
                continue;
            }

            $html .= '<tr>';

            foreach ($celulas as $c => $partes) {
                // Como o editor guarda (16/12/2026): alinhamento e fundo na célula, largura na 1ª linha.
                $estilo = [];

                if (($estilos[$r][$c]['align'] ?? null) !== null) {
                    $estilo[] = 'text-align: ' . $estilos[$r][$c]['align'];
                }

                if (($estilos[$r][$c]['fill'] ?? null) !== null) {
                    $estilo[] = 'background-color: #' . $estilos[$r][$c]['fill'];
                }

                if ($primeira && isset($larguras[$c])) {
                    $estilo[] = 'width: ' . $larguras[$c] . '%';
                }

                $html .= '<td' . ($estilo !== [] ? ' style="' . implode('; ', $estilo) . '"' : '') . '>'
                    . implode('<br>', array_column($partes, 'html')) . '</td>';
                $texto[] = implode(' ', array_column($partes, 'text'));
            }

            $html .= '</tr>';
            $primeira = false;
        }

        if (trim(implode('', $texto)) === '') {
            return;
        }

        $this->out[] = [
            'num' => '', 'list' => null, 'ilvl' => null, 'style' => '', 'outline' => null, 'indent' => 0,
            'center' => false, 'align' => null, 'table' => true, 'kind' => 'table',
            'text' => mb_substr(trim(implode(' | ', array_filter($texto, fn($t) => trim($t) !== ''))), 0, 4000),
            'html' => '<table><tbody>' . $html . '</tbody></table>',
            'bold' => false, 'caps' => false,
            'break' => $this->takeBreak(),
        ];
    }

    /**
     * Largura de cada coluna em % (a grade `tblGrid` do Word), só quando a
     * grade tem o mesmo número de colunas das linhas — com célula mesclada,
     * as larguras não batem e ficam de fora.
     *
     * @return array<int, int>
     */
    private function columnWidths(DOMElement $tbl, int $colunas): array
    {
        $grade = $this->child($tbl, 'tblGrid');
        $ws = $grade ? array_map(fn(DOMElement $g) => (int) $this->attr($g, 'w'), $this->children($grade, 'gridCol')) : [];
        $total = array_sum($ws);

        if ($colunas < 2 || count($ws) !== $colunas || $total <= 0 || min($ws) <= 0) {
            return [];
        }

        return array_map(fn(int $w) => max(1, min(100, (int) round($w * 100 / $total))), $ws);
    }

    /** Cor de fundo da célula (`w:shd` no `w:tcPr`), hex minúsculo sem `#`; branco e automático não contam. */
    private function cellFill(DOMElement $tc): ?string
    {
        $tcPr = $this->child($tc, 'tcPr');
        $shd = $tcPr ? $this->child($tcPr, 'shd') : null;

        return $shd ? $this->hex($this->attr($shd, 'fill'), ['ffffff']) : null;
    }

    /**
     * Valor de cor do Word ("1F4E9A", "auto") → hex minúsculo de 6 dígitos,
     * ou null para automático, inválido ou um dos `$ignorar`.
     *
     * @param  array<int, string>  $ignorar
     */
    private function hex(?string $valor, array $ignorar): ?string
    {
        $valor = strtolower(trim((string) $valor));

        if (!preg_match('/^[0-9a-f]{6}$/', $valor) || in_array($valor, $ignorar, true)) {
            return null;
        }

        return $valor;
    }

    /* ------------------------------------------------------------------ */
    /*  Arrumação do Word mal formatado                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Divide o parágrafo nas quebras de linha (Shift+Enter) que antecedem um
     * marcador de estrutura: "CLÁUSULA", "2.1", "a)", "Parágrafo único".
     * As outras quebras ficam como <br> dentro do texto.
     *
     * @return array<int, array{0: array<int, string>, 1: array<int, int>}>
     */
    private function splitLines(array $caracteres, array $formatos): array
    {
        $saida = [];
        $inicio = 0;
        $total = count($caracteres);

        for ($i = 0; $i < $total; $i++) {
            if ($caracteres[$i] !== "\n") {
                continue;
            }

            $resto = ltrim(implode('', array_slice($caracteres, $i + 1, 40)));

            if (StructureDetector::startsWithMarker($resto)) {
                $saida[] = [array_slice($caracteres, $inicio, $i - $inicio), array_slice($formatos, $inicio, $i - $inicio)];
                $inicio = $i + 1;
            }
        }

        $saida[] = [array_slice($caracteres, $inicio), array_slice($formatos, $inicio)];

        return $saida;
    }

    /**
     * Parágrafo que é só o número ("2.1", "CLÁUSULA 3ª") e o texto no
     * parágrafo seguinte: viram um só.
     *
     * @param  array<int, array<string, mixed>>  $lista
     * @return array<int, array<string, mixed>>
     */
    private function joinLoneNumbers(array $lista): array
    {
        $saida = [];

        for ($i = 0, $n = count($lista); $i < $n; $i++) {
            $p = $lista[$i];
            $proximo = $lista[$i + 1] ?? null;

            $soNumero = $p['kind'] === 'p' && $proximo && $proximo['kind'] === 'p'
                && preg_match('/^\d{1,3}(\.\d{1,3}){1,4}\.?$/u', $p['text'])
                && $proximo['num'] === '' && !StructureDetector::startsWithMarker($proximo['text']);

            if ($soNumero) {
                $proximo['text'] = $p['text'] . ' ' . $proximo['text'];
                $proximo['html'] = htmlspecialchars($p['text'], ENT_QUOTES, 'UTF-8') . ' ' . $proximo['html'];
                $proximo['num'] = $p['num'];
                $proximo['list'] = $p['list'];
                $proximo['ilvl'] = $p['ilvl'];
                $proximo['break'] = !empty($p['break']) || !empty($proximo['break']);
                $lista[$i + 1] = $proximo;
                continue;
            }

            $saida[] = $p;
        }

        return $saida;
    }

    /**
     * Enter no meio da frase: a linha que não termina em pontuação se junta à
     * seguinte quando esta começa em minúscula e não tem número.
     *
     * @param  array<int, array<string, mixed>>  $lista
     * @return array<int, array<string, mixed>>
     */
    private function joinBrokenLines(array $lista): array
    {
        $saida = [];

        foreach ($lista as $p) {
            $anterior = $saida !== [] ? $saida[count($saida) - 1] : null;

            $junta = $anterior !== null
                && $anterior['kind'] === 'p' && $p['kind'] === 'p'
                && $p['num'] === '' && $p['list'] === null
                && empty($p['break'])
                && $anterior['table'] === $p['table']
                && !preg_match('/[.;:!?)\]"”»_]$/u', $anterior['text'])
                && preg_match('/^\p{Ll}/u', $p['text'])
                && !StructureDetector::startsWithMarker($p['text'])
                && mb_strlen($anterior['text']) > 25;

            if ($junta) {
                $anterior['text'] .= ' ' . $p['text'];
                $anterior['html'] .= ' ' . $p['html'];
                $anterior['bold'] = $anterior['bold'] && $p['bold'];
                $anterior['caps'] = false;
                $anterior['joined'] = ($anterior['joined'] ?? 1) + 1;
                $saida[count($saida) - 1] = $anterior;

                if (!isset($this->warnings['linhas'])) {
                    $this->warnings['linhas'] = 'Havia frases partidas em várias linhas (Enter no meio da frase): juntei.';
                }

                continue;
            }

            $saida[] = $p;
        }

        return $saida;
    }

    /* ------------------------------------------------------------------ */
    /*  Texto                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array<int, string>  $caracteres
     * @param  array<int, int>  $formatos
     */
    private function html(array $caracteres, array $formatos): string
    {
        while ($caracteres !== [] && trim($caracteres[0]) === '') {
            array_shift($caracteres);
            array_shift($formatos);
        }

        while ($caracteres !== [] && trim((string) end($caracteres)) === '') {
            array_pop($caracteres);
            array_pop($formatos);
        }

        $html = '';
        $total = count($caracteres);

        for ($i = 0; $i < $total;) {
            $formato = $formatos[$i];
            $trecho = '';

            while ($i < $total && $formatos[$i] === $formato) {
                $trecho .= $caracteres[$i];
                $i++;
            }

            $trecho = (string) preg_replace('/[ \t\x{00A0}]{2,}/u', ' ', $trecho);
            $trecho = str_replace("\n", '<br>', htmlspecialchars($trecho, ENT_QUOTES, 'UTF-8'));

            if (trim(strip_tags($trecho)) !== '') {
                // Cor do trecho por dentro, como o editor guarda (16/12/2026).
                $cor = $this->colors[$formato >> self::COLOR_SHIFT] ?? '';

                if ($cor !== '') {
                    $trecho = '<span style="' . $cor . '">' . $trecho . '</span>';
                }

                if ($formato & self::UNDERLINE) {
                    $trecho = '<u>' . $trecho . '</u>';
                }

                if ($formato & self::ITALIC) {
                    $trecho = '<em>' . $trecho . '</em>';
                }

                if ($formato & self::BOLD) {
                    $trecho = '<strong>' . $trecho . '</strong>';
                }
            }

            $html .= $trecho;
        }

        return $html;
    }

    private function collectRuns(DOMElement $container, array &$caracteres, array &$formatos): void
    {
        foreach ($this->elements($container) as $no) {
            switch ($no->localName) {
                case 'r':
                    $this->collectRun($no, $caracteres, $formatos);
                    break;

                case 'ins':
                    $this->warnings['revisao'] = 'O Word tinha alterações controladas: considerei a versão com todas aceitas.';
                    $this->collectRuns($no, $caracteres, $formatos);
                    break;

                case 'del':
                case 'moveFrom':
                    // Texto apagado em revisão não volta.
                    $this->warnings['revisao'] = 'O Word tinha alterações controladas: considerei a versão com todas aceitas.';
                    break;

                case 'hyperlink':
                case 'smartTag':
                case 'sdt':
                case 'sdtContent':
                case 'fldSimple':
                case 'moveTo':
                case 'customXml':
                    $this->collectRuns($no, $caracteres, $formatos);
                    break;
            }
        }
    }

    private function collectRun(DOMElement $run, array &$caracteres, array &$formatos): void
    {
        $rPr = $this->child($run, 'rPr');
        $formato = 0;

        if ($rPr) {
            $formato |= $this->isOn($this->child($rPr, 'b')) ? self::BOLD : 0;
            $formato |= $this->isOn($this->child($rPr, 'i')) ? self::ITALIC : 0;
            $formato |= $this->isOn($this->child($rPr, 'u')) ? self::UNDERLINE : 0;

            // Texto oculto não é texto do contrato.
            if ($this->isOn($this->child($rPr, 'vanish'))) {
                return;
            }

            $formato |= $this->runColor($rPr) << self::COLOR_SHIFT;
        }

        foreach ($this->elements($run) as $no) {
            // Quebra de página (Ctrl+Enter, 16/12/2026): antes do texto do parágrafo, vale para
            // ele; depois de algum texto, para o parágrafo seguinte.
            if ($no->localName === 'br' && $this->attr($no, 'type') === 'page') {
                if (trim(implode('', $caracteres)) === '') {
                    $this->pendingBreak = true;
                } else {
                    $this->breakAfter = true;
                }
            }

            $texto = match ($no->localName) {
                't' => $no->textContent,
                'tab' => ' ',
                'cr' => "\n",
                'noBreakHyphen' => '-',
                'softHyphen' => '',
                'br' => in_array($this->attr($no, 'type'), ['page', 'column'], true) ? '' : "\n",
                default => null,
            };

            if ($texto === null) {
                if (in_array($no->localName, ['drawing', 'pict', 'object', 'AlternateContent'], true)) {
                    $this->warnings['imagem'] = 'O Word tinha imagem ou caixa de texto, que não entram no contrato. '
                        . 'O cabeçalho do clube é o do papel timbrado do Lara.';
                }

                continue;
            }

            foreach (mb_str_split($texto) as $caractere) {
                $caracteres[] = $caractere;
                $formatos[] = $formato;
            }
        }
    }

    /**
     * Cor do texto e realce do trecho (formatação direta) → índice em
     * `$colors`; 0 = sem cor. Preto (o padrão) e fundo branco não contam; o
     * realce (`w:highlight`) vence o sombreamento (`w:shd`).
     */
    private function runColor(DOMElement $rPr): int
    {
        $cor = $this->hex($this->val($this->child($rPr, 'color')), ['000000']);

        $realce = $this->val($this->child($rPr, 'highlight'));
        $fundo = $realce !== null ? (self::HIGHLIGHTS[$realce] ?? null) : null;

        if ($fundo === null) {
            $shd = $this->child($rPr, 'shd');
            $fundo = $shd ? $this->hex($this->attr($shd, 'fill'), ['ffffff']) : null;
        }

        $partes = [];

        if ($cor !== null) {
            $partes[] = 'color: #' . $cor;
        }

        if ($fundo !== null) {
            $partes[] = 'background-color: #' . $fundo;
        }

        if ($partes === []) {
            return 0;
        }

        $estilo = implode('; ', $partes);
        $indice = array_search($estilo, $this->colors, true);

        if ($indice === false) {
            $indice = count($this->colors);
            $this->colors[$indice] = $estilo;
        }

        return (int) $indice;
    }

    /* ------------------------------------------------------------------ */
    /*  Estilos e numeração                                                */
    /* ------------------------------------------------------------------ */

    private function readStyles(?DOMDocument $styles): void
    {
        if (!$styles) {
            return;
        }

        $base = [];

        foreach ($this->children($styles->documentElement, 'style') as $style) {
            $id = $this->attr($style, 'styleId');

            if ($id === null) {
                continue;
            }

            $nome = (string) ($this->val($this->child($style, 'name')) ?? $id);
            $pPr = $this->child($style, 'pPr');
            $numPr = $pPr ? $this->child($pPr, 'numPr') : null;
            $outline = $pPr ? $this->val($this->child($pPr, 'outlineLvl')) : null;

            if ($outline === null && preg_match('/^(heading|t[ií]tulo)\s*([1-9])$/iu', $nome, $m)) {
                $outline = (string) (((int) $m[2]) - 1);
            }

            $ilvl = $numPr ? $this->val($this->child($numPr, 'ilvl')) : null;

            $this->styles[$id] = [
                'name' => $nome,
                'outline' => $outline !== null ? (int) $outline : null,
                'numId' => $numPr ? $this->val($this->child($numPr, 'numId')) : null,
                'ilvl' => $ilvl !== null ? (int) $ilvl : null,
            ];

            $base[$id] = $this->val($this->child($style, 'basedOn'));
        }

        // Estilo baseado num título herda o nível de estrutura e a numeração dele.
        foreach ($this->styles as $id => $estilo) {
            $pai = $base[$id] ?? null;

            for ($guarda = 0; $pai !== null && $guarda < 6; $guarda++) {
                $origem = $this->styles[$pai] ?? null;

                if (!$origem) {
                    break;
                }

                $estilo['outline'] ??= $origem['outline'];
                $estilo['numId'] ??= $origem['numId'];
                $estilo['ilvl'] ??= $origem['ilvl'];
                $pai = $base[$pai] ?? null;
            }

            $this->styles[$id] = $estilo;
        }
    }

    private function readNumbering(?DOMDocument $numbering): void
    {
        if (!$numbering) {
            return;
        }

        $abstratos = [];

        foreach ($this->children($numbering->documentElement, 'abstractNum') as $abstrato) {
            $niveis = [];

            foreach ($this->children($abstrato, 'lvl') as $lvl) {
                $niveis[(int) $this->attr($lvl, 'ilvl')] = [
                    'fmt' => $this->val($this->child($lvl, 'numFmt')) ?? 'decimal',
                    'text' => $this->val($this->child($lvl, 'lvlText')) ?? '',
                    'start' => (int) ($this->val($this->child($lvl, 'start')) ?? 1),
                    'style' => $this->val($this->child($lvl, 'pStyle')),
                ];
            }

            $abstratos[(string) $this->attr($abstrato, 'abstractNumId')] = $niveis;
        }

        foreach ($this->children($numbering->documentElement, 'num') as $num) {
            $niveis = $abstratos[(string) $this->val($this->child($num, 'abstractNumId'))] ?? [];

            foreach ($this->children($num, 'lvlOverride') as $override) {
                $inicio = $this->val($this->child($override, 'startOverride'));
                $nivel = (int) $this->attr($override, 'ilvl');

                if ($inicio !== null && isset($niveis[$nivel])) {
                    $niveis[$nivel]['start'] = (int) $inicio;
                }
            }

            $this->numbering[(string) $this->attr($num, 'numId')] = $niveis;
        }
    }

    private function levelOfStyle(string $numId, string $estilo): int
    {
        foreach ($this->numbering[$numId] ?? [] as $nivel => $definicao) {
            if ($definicao['style'] === $estilo) {
                return $nivel;
            }
        }

        return 0;
    }

    /** O número que o Word mostraria na frente do parágrafo. */
    private function numberLabel(string $numId, int $nivel): string
    {
        $niveis = $this->numbering[$numId] ?? [];
        $contadores = $this->counters[$numId] ?? [];

        for ($i = 0; $i < $nivel; $i++) {
            $contadores[$i] ??= $niveis[$i]['start'] ?? 1;
        }

        $contadores[$nivel] = isset($contadores[$nivel])
            ? $contadores[$nivel] + 1
            : ($niveis[$nivel]['start'] ?? 1);

        foreach (array_keys($contadores) as $k) {
            if ($k > $nivel) {
                unset($contadores[$k]);
            }
        }

        $this->counters[$numId] = $contadores;

        $mascara = $niveis[$nivel]['text'] ?? '';

        if ($mascara === '') {
            $mascara = '%' . ($nivel + 1) . '.';
        }

        return trim((string) preg_replace_callback('/%([1-9])/', function ($m) use ($contadores, $niveis) {
            $k = ((int) $m[1]) - 1;

            return $this->formatNumber($contadores[$k] ?? 1, $niveis[$k]['fmt'] ?? 'decimal');
        }, $mascara));
    }

    private function formatNumber(int $n, string $formato): string
    {
        return match ($formato) {
            'lowerLetter' => $this->letters($n),
            'upperLetter' => strtoupper($this->letters($n)),
            'lowerRoman' => strtolower(StructureDetector::roman($n)),
            'upperRoman' => StructureDetector::roman($n),
            'decimalZero' => str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'ordinal' => $n . 'º',
            'none' => '',
            default => (string) $n,
        };
    }

    private function letters(int $n): string
    {
        $n = max($n, 1);

        return str_repeat(chr(97 + (($n - 1) % 26)), intdiv($n - 1, 26) + 1);
    }

    /* ------------------------------------------------------------------ */
    /*  XML                                                                */
    /* ------------------------------------------------------------------ */

    private function part(ZipArchive $zip, string $name): ?DOMDocument
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            return null;
        }

        if ($stat['size'] > self::MAX_XML_BYTES) {
            throw new ContractException('O documento é grande demais para virar contrato.');
        }

        $xml = $zip->getFromName($name);

        // Um .docx legítimo nunca traz DOCTYPE: recusar fecha a porta de entidade externa.
        if ($xml === false || stripos($xml, '<!DOCTYPE') !== false) {
            throw new ContractException(self::notDocxMessage());
        }

        $dom = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        if (!$ok || !$dom->documentElement) {
            throw new ContractException(self::notDocxMessage());
        }

        return $dom;
    }

    private function isOn(?DOMElement $propriedade): bool
    {
        if (!$propriedade) {
            return false;
        }

        return !in_array($this->attr($propriedade, 'val'), ['0', 'false', 'off', 'none'], true);
    }

    /** @return array<int, DOMElement> */
    private function elements(DOMElement $pai): array
    {
        $filhos = [];

        foreach ($pai->childNodes as $no) {
            if ($no instanceof DOMElement) {
                $filhos[] = $no;
            }
        }

        return $filhos;
    }

    /** @return array<int, DOMElement> */
    private function children(DOMElement $pai, string $nome): array
    {
        return array_values(array_filter($this->elements($pai), fn(DOMElement $no) => $no->localName === $nome));
    }

    private function child(DOMElement $pai, string $nome): ?DOMElement
    {
        return $this->children($pai, $nome)[0] ?? null;
    }

    private function attr(DOMElement $elemento, string $nome): ?string
    {
        foreach ($elemento->attributes as $atributo) {
            if ($atributo->localName === $nome) {
                return $atributo->value;
            }
        }

        return null;
    }

    private function val(?DOMElement $elemento): ?string
    {
        return $elemento ? $this->attr($elemento, 'val') : null;
    }
}
