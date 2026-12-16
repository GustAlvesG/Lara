<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Allow-list de HTML para o editor próprio do InfoClube (negrito, itálico,
 * sublinhado, tabela e cor de fundo do texto).
 *
 * Roda no `store()` do InformationController antes de gravar `description`:
 * sem isso, qualquer usuário com acesso ao formulário conseguia gravar HTML
 * arbitrário (script, onerror, etc.) que era reproduzido para todo mundo que
 * abrisse a informação — XSS armazenado. Tags fora da lista são "desembrulhadas"
 * (mantém o texto, descarta só a tag) em vez de apagadas, pra não sumir com
 * conteúdo antigo gravado pelo CKEditor (ex: listas, títulos).
 *
 * Quem chama pode aceitar mais tags (`$extraTags`) e mais propriedades de
 * CSS por tag (`$extraStyles`) — é assim que o contrato guarda cor do texto
 * e alinhamento (ContractContent::HTML_STYLES, 16/12/2026).
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'span', 'div',
        'table', 'thead', 'tbody', 'tr', 'td', 'th',
    ];

    /**
     * Tags cujo conteúdo é removido junto (nunca só "desembrulhado").
     */
    private const STRIP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'form',
        'input', 'button', 'svg', 'link', 'meta', 'noscript',
    ];

    /**
     * Tags que o CHAMADOR aceita além da allow-list padrão, válidas só durante
     * a chamada que as pediu.
     *
     * Existe por causa dos modelos de documento da assinatura eletrônica: um
     * termo tem título e lista numerada de cláusulas, e "desembrulhar" um
     * `<ol>` transformaria as cláusulas num parágrafo corrido. O InfoClube
     * continua com a lista de sempre — quem quiser mais, pede.
     *
     * Nunca vence STRIP_WITH_CONTENT: script e companhia seguem proibidos,
     * peça quem pedir.
     *
     * @var array<int, string>
     */
    private static array $extraAllowed = [];

    /**
     * Propriedades de CSS aceitas por tag além do `background-color` padrão
     * (span, td, th), válidas só durante a chamada que as pediu.
     *
     * Existe por causa do editor de contratos (16/12/2026): cor do texto
     * (`color` no span) e alinhamento (`text-align` em parágrafo, item de
     * lista e célula). O InfoClube não pede e continua como sempre.
     *
     * @var array<string, array<int, string>>
     */
    private static array $extraStyles = [];

    /** Valores aceitos de `text-align`. */
    private const ALIGNMENTS = ['left', 'center', 'right', 'justify'];

    /**
     * @param  array<int, string>  $extraTags  tags adicionais aceitas por quem
     *                                         chama, além da allow-list padrão
     * @param  array<string, array<int, string>>  $extraStyles  por tag, as
     *     propriedades de CSS aceitas além do padrão — só `color`,
     *     `background-color`, `text-align` e `width` (só em %) são entendidas
     */
    public static function clean(?string $html, array $extraTags = [], array $extraStyles = []): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        self::$extraAllowed = array_map('strtolower', $extraTags);
        self::$extraStyles = array_change_key_case($extraStyles, CASE_LOWER);

        $dom = new DOMDocument();

        libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="__root__">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $root = $dom->getElementById('__root__');

        if (!$root) {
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

            if (!$child instanceof DOMElement) {
                $node->removeChild($child);
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::STRIP_WITH_CONTENT, true)) {
                $node->removeChild($child);
                continue;
            }

            // Sanitiza os filhos antes de decidir sobre a própria tag.
            self::sanitizeChildren($child, $dom);

            if (!in_array($tag, self::ALLOWED_TAGS, true) && !in_array($tag, self::$extraAllowed, true)) {
                self::unwrap($child, $node, $dom);
                continue;
            }

            self::sanitizeAttributes($child);
        }
    }

    /**
     * Substitui o elemento pelos próprios filhos (mantém o texto, descarta a tag).
     */
    private static function unwrap(DOMElement $child, DOMNode $parent, DOMDocument $dom): void
    {
        foreach (iterator_to_array($child->childNodes) as $grandchild) {
            $parent->insertBefore($grandchild, $child);
        }

        $parent->removeChild($child);
    }

    private static function sanitizeAttributes(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);

            $tag = strtolower($element->tagName);
            $props = array_merge(
                in_array($tag, ['span', 'td', 'th'], true) ? ['background-color'] : [],
                self::$extraStyles[$tag] ?? [],
            );

            if ($name === 'style' && $props !== []) {
                $clean = self::cleanStyle($attribute->value, $props);

                if ($clean === '') {
                    $element->removeAttribute('style');
                } else {
                    $element->setAttribute('style', $clean);
                }

                continue;
            }

            $element->removeAttribute($attribute->name);
        }
    }

    /**
     * Só as propriedades pedidas, cada uma com valor conferido: cor em
     * hex/rgb/nome simples, alinhamento entre os quatro de sempre. O resto é
     * descartado (evita url(), expression(), etc. dentro do style).
     *
     * @param  array<int, string>  $props
     */
    private static function cleanStyle(string $style, array $props): string
    {
        $out = [];

        foreach (explode(';', $style) as $declaracao) {
            if (!str_contains($declaracao, ':')) {
                continue;
            }

            [$prop, $valor] = array_map('trim', explode(':', $declaracao, 2));
            $prop = strtolower($prop);

            if (!in_array($prop, $props, true) || isset($out[$prop])) {
                continue;
            }

            if ($prop === 'width') {
                // Largura de coluna (16/12/2026): só em porcentagem, inteira, de 1 a 100.
                if (preg_match('/^\d{1,3}(\.\d+)?%$/', $valor) && (float) $valor > 0 && (float) $valor <= 100) {
                    $out[$prop] = 'width: ' . max(1, (int) round((float) $valor)) . '%;';
                }

                continue;
            }

            $ok = $prop === 'text-align'
                ? in_array(strtolower($valor), self::ALIGNMENTS, true)
                : (bool) preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*[0-9.,\s%]+\)|[a-zA-Z]+)$/', $valor);

            if ($ok) {
                $out[$prop] = $prop . ': ' . ($prop === 'text-align' ? strtolower($valor) : $valor) . ';';
            }
        }

        return implode(' ', $out);
    }
}
