<?php

namespace App\Services\Docs;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Allow-list do HTML das documentações (módulo Docs). Mais larga que o
 * App\Support\HtmlSanitizer do InfoClube porque documentação técnica precisa
 * de títulos, código, tabelas, quadros de aviso, imagens e links — mas sem
 * script, sem `on*`, sem `style` e sem `javascript:`.
 *
 * Tag fora da lista é desembrulhada (fica o texto); as de STRIP_WITH_CONTENT
 * somem com o conteúdo. Cada tag só guarda os atributos de ATTRIBUTES, e os
 * valores passam pelas regras abaixo. Os `id` dos títulos são refeitos pelo
 * DocContent, então qualquer `id` que chegue é descartado aqui.
 */
class DocHtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins', 'mark', 'sub', 'sup', 'kbd',
        'code', 'pre', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'aside', 'a', 'img', 'hr',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
    ];

    private const STRIP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'svg', 'math',
        'link', 'meta', 'noscript', 'template', 'textarea', 'select', 'frame', 'frameset', 'base', 'head', 'title',
    ];

    /** tag => atributos aceitos (o valor ainda passa por cleanAttribute). */
    private const ATTRIBUTES = [
        'a' => ['href', 'title', 'data-doc-id', 'data-doc-anchor', 'data-doc-missing'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'code' => ['class'],
        'aside' => ['class'],
        'ol' => ['start'],
        'th' => ['colspan', 'rowspan'],
        'td' => ['colspan', 'rowspan'],
    ];

    public const CALLOUT_KINDS = ['warn', 'tip', 'note', 'danger'];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="__root__">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $root = $dom->getElementById('__root__');

        if (! $root) {
            return '';
        }

        self::sanitizeChildren($root, $dom);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private static function sanitizeChildren(DOMNode $node, DOMDocument $dom): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText) {
                continue;
            }

            if (! $child instanceof DOMElement) {
                $node->removeChild($child); // comentários, PI etc.
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::STRIP_WITH_CONTENT, true)) {
                $node->removeChild($child);
                continue;
            }

            self::sanitizeChildren($child, $dom);

            // O contenteditable cria <div> por linha: vira parágrafo quando só
            // tem texto; com blocos dentro, desembrulha.
            if ($tag === 'div' && ! self::hasBlockChild($child)) {
                $child = self::rename($child, 'p', $dom);
                $tag = 'p';
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::unwrap($child, $node);
                continue;
            }

            self::sanitizeAttributes($child, $tag);

            // Link sem destino nenhum não é link.
            if ($tag === 'a' && ! $child->hasAttribute('href') && ! $child->hasAttribute('data-doc-id') && ! $child->hasAttribute('data-doc-missing')) {
                self::unwrap($child, $node);
                continue;
            }

            // Imagem sem endereço aceito some.
            if ($tag === 'img' && ! $child->hasAttribute('src')) {
                $node->removeChild($child);
            }
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowed = self::ATTRIBUTES[$tag] ?? [];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);

            if (! in_array($name, $allowed, true)) {
                $element->removeAttribute($attribute->name);
                continue;
            }

            $clean = self::cleanAttribute($tag, $name, trim($attribute->value));

            if ($clean === null) {
                $element->removeAttribute($attribute->name);
            } else {
                $element->setAttribute($name, $clean);
            }
        }
    }

    private static function cleanAttribute(string $tag, string $name, string $value): ?string
    {
        return match (true) {
            $name === 'href' => self::safeHref($value),
            $name === 'src' => self::safeSrc($value),
            $name === 'data-doc-id' => ctype_digit($value) ? $value : null,
            $name === 'data-doc-anchor' => preg_match('/^[A-Za-z0-9_-]{1,120}$/', $value) ? $value : null,
            $name === 'data-doc-missing' => preg_match('/^[a-z0-9-]{1,160}$/', $value) ? $value : null,
            in_array($name, ['colspan', 'rowspan', 'start', 'width', 'height'], true) => ctype_digit($value) && (int) $value > 0 && (int) $value < 10000 ? $value : null,
            $name === 'class' && $tag === 'code' => preg_match('/(?:^|\s)language-([a-z0-9+#_-]{1,30})(?:\s|$)/i', $value, $m) ? 'language-' . strtolower($m[1]) : null,
            $name === 'class' && $tag === 'aside' => self::calloutClass($value),
            in_array($name, ['title', 'alt'], true) => mb_substr($value, 0, 300),
            default => null,
        };
    }

    private static function calloutClass(string $value): string
    {
        foreach (self::CALLOUT_KINDS as $kind) {
            if (preg_match('/(?:^|\s)doc-callout--' . $kind . '(?:\s|$)/', $value)) {
                return 'doc-callout doc-callout--' . $kind;
            }
        }

        return 'doc-callout doc-callout--note';
    }

    public static function safeHref(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        if (preg_match('#^(https?:|mailto:|tel:)#i', $value) || preg_match('/^#[A-Za-z0-9_-]+$/', $value) || preg_match('#^/(?!/)#', $value)) {
            return $value;
        }

        return null;
    }

    public static function safeSrc(string $value): ?string
    {
        if (preg_match('#^https?://#i', $value) || preg_match('#^/(?:images/|documentacoes/imagens/)#', $value)) {
            return $value;
        }

        return null;
    }

    private static function hasBlockChild(DOMElement $element): bool
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), [
                'p', 'div', 'pre', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'table', 'blockquote', 'aside', 'hr',
            ], true)) {
                return true;
            }
        }

        return false;
    }

    private static function rename(DOMElement $element, string $tag, DOMDocument $dom): DOMElement
    {
        $new = $dom->createElement($tag);

        foreach (iterator_to_array($element->childNodes) as $child) {
            $new->appendChild($child);
        }

        $element->parentNode->replaceChild($new, $element);

        return $new;
    }

    private static function unwrap(DOMElement $child, DOMNode $parent): void
    {
        foreach (iterator_to_array($child->childNodes) as $grandchild) {
            $parent->insertBefore($grandchild, $child);
        }

        $parent->removeChild($child);
    }
}
