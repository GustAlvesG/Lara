<?php

namespace App\Services\Signature\Contracts;

use App\Models\SignatureContract;
use App\Models\SignatureLayout;
use App\Services\Signature\SignatureLayoutDocx;
use App\Support\DocxWriter;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * O contrato em Word (.docx) — para mandar ao fornecedor revisar antes da
 * aprovação. Sai dos mesmos `blocks()` da prévia e do documento de
 * assinatura: o Word nunca diz uma coisa e o Lara outra.
 *
 * O XML sai do `App\Support\DocxWriter` (sem biblioteca): o texto de
 * cláusula só tem parágrafo, negrito, itálico, sublinhado, quebra, lista e
 * tabela de grade simples (a allow-list do editor; tabela desde 11/12/2026,
 * com borda e o cabeçalho em negrito; cor do texto, realce e alinhamento do
 * parágrafo e da célula desde 16/12/2026; também desde 16/12/2026 a cor de
 * fundo da célula, a largura da coluna e a quebra de página, que no texto do
 * contrato é o `<hr>`), e a numeração já vem calculada — não precisa da
 * numeração automática do Word. Sem dependência nova no deploy.
 *
 * O Word é cópia de trabalho: a validade é do documento assinado no Lara.
 *
 * Sai no papel timbrado do Clube (desde 04/11/2026): cabeçalho e rodapé
 * vigentes em "Papel timbrado" (`SignatureLayoutDocx`), os mesmos do PDF.
 */
class ContractDocxExporter
{
    public function __construct(
        private ContractRenderer $renderer,
        private SignatureLayoutDocx $letterhead,
    ) {
    }

    public function export(SignatureContract $contract): string
    {
        $corpo = '';

        foreach ($this->renderer->blocks($contract->content ?? [], $contract->number) as $bloco) {
            $corpo .= match ($bloco['type']) {
                'heading' => DocxWriter::paragraph([DocxWriter::run($bloco['text'], ['b' => true])], ['jc' => 'right', 'left' => 3900]),
                'number' => DocxWriter::paragraph([DocxWriter::run($bloco['text'], ['b' => true])]),
                'html' => $this->fromHtml($bloco['html']),
                'consideration' => $this->fromHtml($bloco['html'], $bloco['label'] . ' ', 500),
                'clause' => DocxWriter::paragraph([DocxWriter::run($bloco['text'], ['b' => true])], ['before' => 240]),
                'item' => $this->fromHtml($bloco['html'], $bloco['number'] . ' - ', $bloco['level'] === 2 ? 400 : 0),
                'closing' => DocxWriter::paragraph([DocxWriter::run($bloco['text'])], ['before' => 240]),
                'signatures' => $this->signatures($bloco['entries']),
                default => '',
            };
        }

        // Sem o título "CT-e — título" no cabeçalho de texto (05/11/2026): o cabeçalho do contrato basta.
        // Calibri, espaçamento 1,5 (11/12/2026): o mesmo do PDF e do editor.
        return DocxWriter::package($corpo, pages: $this->letterhead->pages(SignatureLayout::current(), ''), font: ContractRenderer::FONT, line: ContractRenderer::DOCX_LINE);
    }

    /**
     * Linhas de assinatura em branco: no Word ninguém assina — é só para a
     * leitura do texto completo.
     *
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function signatures(array $entries): string
    {
        $testemunha = fn(array $s) => $s['party'] === ContractContent::SIGNER_TESTEMUNHA;
        $partes = array_values(array_filter($entries, fn($s) => !$testemunha($s)));
        $testemunhas = array_values(array_filter($entries, $testemunha));

        $xml = $this->signatureGrid($partes);

        if ($testemunhas !== []) {
            $xml .= DocxWriter::paragraph([DocxWriter::run('Testemunhas:', ['b' => true])], ['before' => 360, 'keepNext' => true]);
            $xml .= $this->signatureGrid($testemunhas);
        }

        return $xml;
    }

    /**
     * Assinaturas em duas colunas (05/11/2026), como no PDF: tabela sem borda,
     * linha da tabela inteira na mesma folha — a linha "____", o nome e o cargo
     * nunca se separam entre páginas.
     *
     * @param  array<int, array<string, mixed>>  $entries
     */
    private function signatureGrid(array $entries): string
    {
        if ($entries === []) {
            return '';
        }

        $celula = function (array $s): string {
            $temCargo = $s['cargo'] !== '';
            $xml = DocxWriter::paragraph([DocxWriter::run('______________________________')], ['before' => 480, 'jc' => 'left', 'keepNext' => true]);
            // Nome em maiúsculas e só o cargo embaixo, como na prévia e no PDF (05/11/2026).
            $xml .= DocxWriter::paragraph([DocxWriter::run($s['name'] !== '' ? mb_strtoupper($s['name']) : '(nome a informar)', ['b' => true])], ['jc' => 'left', 'keepNext' => $temCargo]);

            if ($temCargo) {
                $xml .= DocxWriter::paragraph([DocxWriter::run($s['cargo'])], ['jc' => 'left']);
            }

            return $xml;
        };

        $linhas = array_map(
            fn(array $par) => [$celula($par[0]), isset($par[1]) ? $celula($par[1]) : ''],
            array_chunk($entries, 2),
        );

        return DocxWriter::table($linhas, layout: true);
    }

    /**
     * HTML saneado do contrato → parágrafos do Word. `$prefix` (o número do
     * item) entra em negrito no começo do primeiro parágrafo.
     */
    private function fromHtml(string $html, string $prefix = '', int $indent = 0, string $jc = 'both'): string
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="r">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $raiz = $dom->getElementById('r');
        $paragrafos = [];
        $atual = [];

        // $al = alinhamento do parágrafo (jc do Word) pedido no texto; null = o padrão ($jc).
        $fecha = function (int $recuo = 0, ?string $marcador = null, ?string $al = null) use (&$paragrafos, &$atual, $indent) {
            if ($atual !== [] || $marcador !== null) {
                $paragrafos[] = ['runs' => $atual, 'indent' => $indent + $recuo, 'bullet' => $marcador, 'jc' => $al];
            }

            $atual = [];
        };

        $anda = function (DOMNode $no, array $fmt, ?string $al = null) use (&$anda, &$atual, &$paragrafos, $fecha) {
            foreach ($no->childNodes as $filho) {
                if ($filho instanceof DOMText) {
                    $texto = (string) preg_replace('/\s+/u', ' ', $filho->wholeText);

                    if ($texto !== '' && trim($texto) !== '' || ($texto === ' ' && $atual !== [])) {
                        $atual[] = DocxWriter::run($texto, $fmt);
                    }

                    continue;
                }

                if (!$filho instanceof DOMElement) {
                    continue;
                }

                $tag = strtolower($filho->tagName);

                switch ($tag) {
                    case 'strong':
                    case 'b':
                        $anda($filho, ['b' => true] + $fmt, $al);
                        break;
                    case 'em':
                    case 'i':
                        $anda($filho, ['i' => true] + $fmt, $al);
                        break;
                    case 'u':
                        $anda($filho, ['u' => true] + $fmt, $al);
                        break;
                    case 'span':
                        // Cor do texto e realce (16/12/2026).
                        $anda($filho, $this->spanFormat($filho) + $fmt, $al);
                        break;
                    case 'br':
                        $atual[] = DocxWriter::lineBreak();
                        break;
                    case 'p':
                    case 'div':
                        $fecha(al: $al);
                        $proprio = $this->alignment($filho) ?? $al;
                        $anda($filho, $fmt, $proprio);
                        $fecha(al: $proprio);
                        break;
                    case 'ul':
                    case 'ol':
                        $fecha(al: $al);
                        $n = 0;

                        foreach ($filho->childNodes as $li) {
                            if ($li instanceof DOMElement && strtolower($li->tagName) === 'li') {
                                $n++;
                                $proprio = $this->alignment($li) ?? $al;
                                $anda($li, $fmt, $proprio);
                                $fecha(360, $tag === 'ol' ? $n . '.' : '•', $proprio);
                            }
                        }
                        break;
                    case 'table':
                        // Tabela do editor (11/12/2026): sai como tabela do Word,
                        // com borda, e não como texto emendado.
                        $fecha(al: $al);
                        $paragrafos[] = ['table' => $this->table($filho)];
                        break;
                    case 'hr':
                        // No contrato, <hr> é quebra de página (16/12/2026).
                        $fecha(al: $al);
                        $paragrafos[] = ['break' => true];
                        break;
                    default:
                        $anda($filho, $fmt, $al);
                }
            }
        };

        if ($raiz) {
            $anda($raiz, []);
        }

        $fecha();

        if ($paragrafos === []) {
            $paragrafos[] = ['runs' => [], 'indent' => $indent, 'bullet' => null];
        }

        $xml = '';
        // O número do item entra no primeiro parágrafo ou tabela — depois da quebra de página, se o item começa por uma.
        $semNumero = $prefix !== '';

        foreach ($paragrafos as $p) {
            if (isset($p['break'])) {
                $xml .= DocxWriter::pageBreak();

                continue;
            }

            if (isset($p['table'])) {
                // Item que começa por tabela: o número vai num parágrafo antes dela.
                if ($semNumero) {
                    $xml .= DocxWriter::paragraph([DocxWriter::run(rtrim($prefix, ' -'), ['b' => true])], ['left' => $indent, 'keepNext' => true]);
                    $semNumero = false;
                }

                $xml .= $p['table'];

                continue;
            }

            $runs = $p['runs'];

            if ($p['bullet'] !== null) {
                array_unshift($runs, DocxWriter::run($p['bullet'] . "\t"));
            }

            if ($semNumero) {
                array_unshift($runs, DocxWriter::run($prefix, ['b' => true]));
                $semNumero = false;
            }

            $xml .= DocxWriter::paragraph($runs, ['left' => $p['indent'], 'hanging' => $p['bullet'] !== null ? 300 : 0, 'jc' => $p['jc'] ?? $jc]);
        }

        // Item só com a quebra de página: o número fica na folha nova.
        if ($semNumero) {
            $xml .= DocxWriter::paragraph([DocxWriter::run(rtrim($prefix, ' -'), ['b' => true])], ['left' => $indent]);
        }

        return $xml;
    }

    /** Largura da coluna pedida na célula (`width: N%`), ou null. */
    private function cellWidth(DOMElement $td): ?int
    {
        return preg_match('/(?:^|;)\s*width\s*:\s*(\d{1,3})%/i', $td->getAttribute('style'), $m) ? min(100, max(1, (int) $m[1])) : null;
    }

    /** Cor de fundo da célula, hex sem `#`, ou null. */
    private function cellFill(DOMElement $td): ?string
    {
        return preg_match('/background-color\s*:\s*([^;]+)/i', $td->getAttribute('style'), $m) ? DocxWriter::hexColor($m[1]) : null;
    }

    /** `text-align` do elemento → o `jc` do Word; sem alinhamento: null. */
    private function alignment(DOMElement $el): ?string
    {
        if (!preg_match('/text-align\s*:\s*(left|center|right|justify)/i', $el->getAttribute('style'), $m)) {
            return null;
        }

        return ['left' => 'left', 'center' => 'center', 'right' => 'right', 'justify' => 'both'][strtolower($m[1])];
    }

    /** Cor do texto e realce de um span → formato do run do Word. */
    private function spanFormat(DOMElement $span): array
    {
        $fmt = [];
        $style = $span->getAttribute('style');

        if (preg_match('/(?:^|;)\s*color\s*:\s*([^;]+)/i', $style, $m) && ($hex = DocxWriter::hexColor($m[1])) !== null) {
            $fmt['color'] = $hex;
        }

        if (preg_match('/background-color\s*:\s*([^;]+)/i', $style, $m) && ($hex = DocxWriter::hexColor($m[1])) !== null) {
            $fmt['shd'] = $hex;
        }

        return $fmt;
    }

    /**
     * Uma tabela do texto → tabela do Word com borda. Célula de cabeçalho
     * (th) sai em negrito; o texto de cada célula passa pelo mesmo fromHtml,
     * alinhado à esquerda.
     */
    private function table(DOMElement $tabela): string
    {
        $linhas = [];
        // Largura das colunas (16/12/2026): a que a célula pede, a primeira que aparecer em cada coluna.
        $larguras = [];

        foreach ($tabela->getElementsByTagName('tr') as $tr) {
            $celulas = [];

            foreach ($tr->childNodes as $td) {
                if (!$td instanceof DOMElement || !in_array(strtolower($td->tagName), ['td', 'th'], true)) {
                    continue;
                }

                $interno = '';

                foreach ($td->childNodes as $no) {
                    $interno .= $td->ownerDocument->saveHTML($no);
                }

                if (strtolower($td->tagName) === 'th') {
                    $interno = '<strong>' . $interno . '</strong>';
                }

                $larguras[count($celulas)] ??= $this->cellWidth($td);

                // Célula alinhada no editor (16/12/2026); sem alinhamento, à esquerda. Com cor de fundo, `fill`.
                $celulas[] = [
                    'xml' => trim(strip_tags($interno)) === '' ? '' : $this->fromHtml($interno, jc: $this->alignment($td) ?? 'left'),
                    'fill' => $this->cellFill($td),
                ];
            }

            if ($celulas !== []) {
                $linhas[] = $celulas;
            }
        }

        if ($linhas === []) {
            return '';
        }

        // Linha com menos células que a maior: completa, senão o Word desalinha a grade.
        $colunas = max(array_map('count', $linhas));
        $larguras = array_map(fn(int $c) => $larguras[$c] ?? null, range(0, $colunas - 1));

        return DocxWriter::table(array_map(fn(array $l) => array_pad($l, $colunas, ''), $linhas), widths: $larguras);
    }
}
