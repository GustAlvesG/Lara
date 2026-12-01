<?php

namespace App\Services\Docs;

use App\Models\Docs\Doc;
use App\Models\User;
use DOMDocument;
use DOMXPath;

/**
 * Na leitura, transforma cada `<a data-doc-id>` gravado pelo DocContent num
 * link de verdade — para ESTA pessoa. O link guarda o id, não o endereço:
 * renomear ou mudar o slug não quebra nada. Documentação excluída, apagada ou
 * que a pessoa não lê vira texto marcado "documentação indisponível" (sem
 * dizer o título de uma documentação de outro setor).
 */
class DocLinkResolver
{
    public function forViewer(string $html, User $user): string
    {
        if (! str_contains($html, 'data-doc-')) {
            return $html;
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="__root__">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $root = $dom->getElementById('__root__');
        $xpath = new DOMXPath($dom);
        $anchors = iterator_to_array($xpath->query('.//a[@data-doc-id or @data-doc-missing]', $root));

        $ids = [];
        foreach ($anchors as $a) {
            if ($a->hasAttribute('data-doc-id')) {
                $ids[] = (int) $a->getAttribute('data-doc-id');
            }
        }

        $docs = Doc::withTrashed()->with('sectors')->whereIn('id', array_unique($ids) ?: [0])->get()->keyBy('id');

        foreach ($anchors as $a) {
            $doc = $a->hasAttribute('data-doc-id') ? $docs->get((int) $a->getAttribute('data-doc-id')) : null;

            if ($doc && $doc->isReadableBy($user)) {
                $anchor = $a->getAttribute('data-doc-anchor');
                $a->setAttribute('href', route('club-docs.show', $doc) . ($anchor !== '' ? '#' . $anchor : ''));
                $a->setAttribute('class', 'doc-link');
                $a->setAttribute('title', $doc->title . ($doc->status === Doc::STATUS_ARCHIVED ? ' (arquivada)' : ''));
                continue;
            }

            $span = $dom->createElement('span');
            $span->setAttribute('class', 'doc-link-off');
            $span->setAttribute('title', 'Documentação indisponível');
            foreach (iterator_to_array($a->childNodes) as $child) {
                $span->appendChild($child);
            }
            $a->parentNode->replaceChild($span, $a);
        }

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }
}
