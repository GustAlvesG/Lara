<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Services\Docs\DocContent;
use App\Services\Docs\DocWriter;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * DocContent: o que vira o HTML da leitura. Markdown com código, tabela e
 * quadros; a limpeza (script, on*, javascript:); a âncora dos títulos e o
 * índice; os links para outras documentações gravados por id.
 */
class DocContentTest extends TestCase
{
    use CreatesDocsSchema;

    private DocContent $content;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();
        $this->content = app(DocContent::class);
    }

    public function test_markdown_com_codigo_tabela_e_titulos(): void
    {
        $md = "# Visão geral\n\nTexto com `sqlcmd`.\n\n```powershell\n\$porta = 56183\n```\n\n| Banco | Tamanho |\n| --- | --- |\n| nGestao | 2,54 GB |\n\n## Retenção\n\n## Retenção\n";

        $out = $this->content->compile('markdown', $md);

        $this->assertStringContainsString('<pre><code class="language-powershell">$porta = 56183', $out['html']);
        $this->assertStringContainsString('<code>sqlcmd</code>', $out['html']);
        $this->assertStringContainsString('<th>Banco</th>', $out['html']);
        $this->assertStringContainsString('<h1 id="visao-geral">', $out['html']);
        // Títulos repetidos ganham âncoras diferentes.
        $this->assertStringContainsString('<h2 id="retencao">', $out['html']);
        $this->assertStringContainsString('<h2 id="retencao-1">', $out['html']);
        $this->assertStringContainsString('nGestao 2,54 GB', $out['text']);

        $toc = $this->content->toc($out['html']);
        $this->assertSame(['visao-geral', 'retencao', 'retencao-1'], array_column($toc, 'id'));
        $this->assertSame([1, 2, 2], array_column($toc, 'level'));
    }

    public function test_quadros_de_aviso_pelo_markdown(): void
    {
        $out = $this->content->compile('markdown', "> [!ATENCAO]\n> Não usar o assistente \"Compartilhar com...\".\n\n> [!DICA] Use o SID.\n\n> Citação comum.");

        $this->assertMatchesRegularExpression('#<aside class="doc-callout doc-callout--warn">\s*<p>Não usar o assistente#u', $out['html']);
        $this->assertStringContainsString('<aside class="doc-callout doc-callout--tip">', $out['html']);
        $this->assertStringContainsString('Use o SID.', $out['html']);
        $this->assertStringContainsString('<blockquote>', $out['html']);
        $this->assertStringNotContainsString('[!', $out['html']);
    }

    public function test_limpa_script_eventos_e_links_perigosos(): void
    {
        $html = '<p onclick="x()">Oi<script>alert(1)</script></p>'
            . '<img src="x" onerror="alert(1)"><img src="/documentacoes/imagens/a.png" alt="ok">'
            . '<a href="javascript:alert(1)">ruim</a> <a href="https://exemplo.com" target="_blank">bom</a>'
            . '<div style="color:red">linha</div><iframe src="https://x"></iframe>'
            . '<aside class="doc-callout doc-callout--qualquer evil">aviso</aside>'
            . '<pre><code class="language-sql hljs">SELECT 1</code></pre>';

        $out = $this->content->compile('html', $html);

        $this->assertStringNotContainsString('script', $out['html']);
        $this->assertStringNotContainsString('onerror', $out['html']);
        $this->assertStringNotContainsString('onclick', $out['html']);
        $this->assertStringNotContainsString('javascript:', $out['html']);
        $this->assertStringNotContainsString('iframe', $out['html']);
        $this->assertStringNotContainsString('style=', $out['html']);
        $this->assertStringNotContainsString('target=', $out['html']);
        $this->assertStringNotContainsString('src="x"', $out['html']);
        $this->assertStringContainsString('<img src="/documentacoes/imagens/a.png" alt="ok">', $out['html']);
        $this->assertStringContainsString('ruim', $out['html']);
        $this->assertStringContainsString('<a href="https://exemplo.com">bom</a>', $out['html']);
        $this->assertStringContainsString('<p>linha</p>', $out['html']);
        $this->assertStringContainsString('<aside class="doc-callout doc-callout--note">aviso</aside>', $out['html']);
        $this->assertStringContainsString('<code class="language-sql">SELECT 1</code>', $out['html']);
    }

    public function test_markdown_com_html_cru_tambem_passa_pela_limpeza(): void
    {
        $out = $this->content->compile('markdown', "Texto\n\n<img src=x onerror=alert(1)>\n\n<script>alert(1)</script>");

        $this->assertStringNotContainsString('onerror', $out['html']);
        $this->assertStringNotContainsString('<script', $out['html']);
    }

    public function test_link_para_outra_documentacao_fica_gravado_pelo_id(): void
    {
        $author = $this->makeUser('Autora');
        $this->joinSector($author, 'TI');

        $target = app(DocWriter::class)->save(null, [
            'title' => 'Backup Veeam', 'summary' => null, 'format' => 'markdown', 'source' => "## Retenção\n\n8 dias.",
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => [], 'note' => null, 'minor' => false,
        ], $author)['doc'];

        $out = $this->content->compile('markdown', "Ver [backup](doc:backup-veeam#retencao), [pelo id](doc:{$target->id}), "
            . "[pelo endereço](/documentacoes/backup-veeam) e [sumida](doc:nao-existe).");

        $this->assertStringContainsString('<a data-doc-id="' . $target->id . '" data-doc-anchor="retencao">backup</a>', $out['html']);
        $this->assertSame([$target->id], $out['links']);
        $this->assertSame(['nao-existe'], $out['missing']);
        $this->assertStringNotContainsString('href="doc:', $out['html']);
        $this->assertStringNotContainsString('/documentacoes/backup-veeam', $out['html']);
    }
}
