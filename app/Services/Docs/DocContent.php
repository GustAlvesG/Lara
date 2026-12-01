<?php

namespace App\Services\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocVersion;
use App\Services\Guides\GuideMarkdown;
use App\Support\KeywordSearch;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Transforma o que a pessoa escreveu (editor visual, Markdown ou HTML) no HTML
 * que a tela de leitura mostra. É o único caminho de gravação de
 * `doc_versions.html`, e a prévia do editor usa o mesmo: a prévia é a
 * documentação que vai sair.
 *
 * Etapas de compile():
 *   1. Markdown vira HTML (CommonMark com GFM: tabelas, ~~riscado~~, listas de
 *      tarefa); HTML cru no meio do Markdown é aceito e passa pela limpeza.
 *   2. Links para outras documentações viram `<a data-doc-id>` — `doc:12`,
 *      `doc:slug`, `/documentacoes/slug` ou o endereço completo do Lara. O
 *      destino é resolvido na leitura, para cada pessoa (DocLinkResolver).
 *   3. Citação que começa com `[!ATENCAO]`, `[!DICA]`, `[!NOTA]` ou
 *      `[!PERIGO]` (ou `[!WARNING]`, `[!TIP]`, `[!NOTE]`, `[!CAUTION]`) vira
 *      quadro de aviso.
 *   4. DocHtmlSanitizer (allow-list).
 *   5. Cada título h1–h4 ganha `id` (mesma âncora dos guias) para o índice
 *      lateral e os links para um trecho.
 */
class DocContent
{
    private const CALLOUT_MARKERS = [
        'ATENCAO' => 'warn', 'ATENÇÃO' => 'warn', 'WARNING' => 'warn', 'IMPORTANT' => 'warn', 'IMPORTANTE' => 'warn',
        'DICA' => 'tip', 'TIP' => 'tip',
        'NOTA' => 'note', 'NOTE' => 'note', 'OBSERVACAO' => 'note', 'OBSERVAÇÃO' => 'note',
        'PERIGO' => 'danger', 'CAUTION' => 'danger', 'DANGER' => 'danger',
    ];

    /**
     * `$rawHtml = false` escapa o HTML cru do Markdown, como fazia a antiga
     * tela Documentação: nos .md do repositório, `<tag>` no meio do texto é
     * exemplo, não marcação (ver RepositoryDocsSync).
     *
     * @return array{html: string, text: string, links: list<int>, missing: list<string>}
     */
    public function compile(string $format, string $source, bool $rawHtml = true): array
    {
        $html = $format === DocVersion::FORMAT_MARKDOWN
            ? Str::markdown($source, ['html_input' => $rawHtml ? 'allow' : 'escape', 'allow_unsafe_links' => false])
            : $source;

        $html = $this->transform($html);
        $html = DocHtmlSanitizer::clean($html);
        $html = $this->anchorHeadings($html);

        return [
            'html' => $html,
            'text' => (string) KeywordSearch::stripHtml($html),
            'links' => $this->linkedIds($html),
            'missing' => $this->missingLinks($html),
        ];
    }

    /**
     * Índice lateral: os títulos h1–h3 do HTML já compilado (que têm `id`).
     *
     * @return list<array{id: string, text: string, level: int}>
     */
    public function toc(string $html): array
    {
        preg_match_all('#<h([1-3]) id="([^"]+)">(.*?)</h\1>#s', $html, $matches, PREG_SET_ORDER);

        $items = array_map(fn (array $m) => [
            'id' => $m[2],
            'text' => trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'level' => (int) $m[1],
        ], $matches);

        // Nivela: o título mais alto usado vira o nível 1 do índice.
        $top = $items ? min(array_column($items, 'level')) : 1;

        return array_values(array_map(fn ($i) => ['level' => $i['level'] - $top + 1] + $i, array_filter($items, fn ($i) => $i['text'] !== '')));
    }

    /** Quantos minutos de leitura, a 200 palavras por minuto (mínimo 1). */
    public function readingMinutes(string $text): int
    {
        return max(1, (int) ceil(str_word_count(Str::ascii($text)) / 200));
    }

    private function transform(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        [$dom, $root] = $this->load($html);
        $xpath = new DOMXPath($dom);

        foreach (iterator_to_array($xpath->query('.//a[@href]', $root)) as $a) {
            $this->convertDocLink($a);
        }

        foreach (iterator_to_array($xpath->query('.//blockquote', $root)) as $quote) {
            $this->convertCallout($quote, $dom);
        }

        return $this->save($dom, $root);
    }

    private function convertDocLink(DOMElement $a): void
    {
        $href = trim($a->getAttribute('href'));
        $target = null;
        $anchor = null;

        if (preg_match('/^doc:([a-z0-9-]+)(?:#([A-Za-z0-9_-]+))?$/i', $href, $m)) {
            $target = $m[1];
            $anchor = $m[2] ?? null;
        } else {
            $base = preg_quote(rtrim((string) config('app.url'), '/'), '#');
            if (preg_match('#^(?:' . $base . ')?/documentacoes/(?!conjuntos/|nova\b)([a-z0-9-]+)/?(?:\#([A-Za-z0-9_-]+))?$#i', $href, $m)) {
                $target = $m[1];
                $anchor = $m[2] ?? null;
            }
        }

        if ($target === null) {
            return;
        }

        $doc = ctype_digit($target)
            ? Doc::withTrashed()->find((int) $target)
            : Doc::withTrashed()->where('slug', strtolower($target))->first();

        $a->removeAttribute('href');

        if ($doc) {
            $a->setAttribute('data-doc-id', (string) $doc->id);
        } else {
            $a->setAttribute('data-doc-missing', Str::slug($target) ?: 'x');
        }

        if ($anchor) {
            $a->setAttribute('data-doc-anchor', $anchor);
        }
    }

    private function convertCallout(DOMElement $quote, DOMDocument $dom): void
    {
        $first = null;
        foreach ($quote->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $first = $child;
                break;
            }
        }

        if (! $first || strtolower($first->tagName) !== 'p') {
            return;
        }

        $text = ltrim($first->textContent);

        if (! preg_match('/^\[!([A-ZÇÃ]+)\]\s*/u', mb_strtoupper(mb_substr($text, 0, 20)), $m) || ! isset(self::CALLOUT_MARKERS[$m[1]])) {
            return;
        }

        // Tira o marcador do primeiro nó de texto do parágrafo.
        foreach ($first->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $node->nodeValue = preg_replace('/^\s*\[![^\]]+\]\s*/u', '', $node->nodeValue, 1);
                break;
            }
        }

        if (trim($first->textContent) === '' && $first->getElementsByTagName('img')->length === 0) {
            $quote->removeChild($first);
        }

        $aside = $dom->createElement('aside');
        $aside->setAttribute('class', 'doc-callout doc-callout--' . self::CALLOUT_MARKERS[$m[1]]);

        foreach (iterator_to_array($quote->childNodes) as $child) {
            $aside->appendChild($child);
        }

        $quote->parentNode->replaceChild($aside, $quote);
    }

    private function anchorHeadings(string $html): string
    {
        $seen = [];

        return preg_replace_callback('#<h([1-4])>(.*?)</h\1>#s', function (array $m) use (&$seen) {
            $text = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $id = GuideMarkdown::anchor($text, $seen);

            return '<h' . $m[1] . ' id="' . e($id) . '">' . $m[2] . '</h' . $m[1] . '>';
        }, $html);
    }

    /** @return list<int> */
    private function linkedIds(string $html): array
    {
        preg_match_all('/data-doc-id="(\d+)"/', $html, $m);

        return array_values(array_unique(array_map('intval', $m[1])));
    }

    /** @return list<string> */
    private function missingLinks(string $html): array
    {
        preg_match_all('/data-doc-missing="([a-z0-9-]+)"/', $html, $m);

        return array_values(array_unique($m[1]));
    }

    /** @return array{0: DOMDocument, 1: DOMElement} */
    private function load(string $html): array
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="__root__">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        return [$dom, $dom->getElementById('__root__')];
    }

    private function save(DOMDocument $dom, DOMElement $root): string
    {
        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }
}
