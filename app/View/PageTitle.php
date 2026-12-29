<?php

namespace App\View;

use Illuminate\Support\Str;

/**
 * Título da guia do navegador: "Lara - X", X sendo a página aberta.
 *
 * O layout usa o primeiro que existir: o `page-title` que a tela passou ao
 * x-app-layout, o primeiro título (h1/h2) escrito na tela e o nome da página
 * no menu. Assim uma tela nova já nasce com o título certo.
 */
class PageTitle
{
    public static function make(?string $page = null): string
    {
        $app = (string) config('app.name', 'Lara');
        $page = Str::squish((string) $page);

        return $page === '' ? $app : "{$app} - {$page}";
    }

    /**
     * Texto do primeiro h1/h2 com conteúdo. Título preenchido só pelo Alpine
     * (x-text) vem vazio do servidor e é pulado; o que está dentro de script,
     * style ou template não é título da tela.
     */
    public static function heading(string ...$html): ?string
    {
        foreach ($html as $part) {
            $offset = 0;

            while (preg_match(
                '~<(script|style|template)\b.*?</\1\s*>(*SKIP)(*FAIL)|<h([12])\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>(.*?)</h\2\s*>~is',
                $part,
                $match,
                PREG_OFFSET_CAPTURE,
                $offset,
            ) === 1) {
                // Espaço no lugar da tag: <h2>Quinta<span>12 de março</span></h2>.
                $text = strip_tags(str_replace('<', ' <', $match[3][0]));
                $text = Str::squish(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                if ($text !== '') {
                    return $text;
                }

                $offset = $match[0][1] + strlen($match[0][0]);
            }
        }

        return null;
    }
}
