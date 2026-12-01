<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocCollection;
use App\Models\User;
use App\Services\Docs\DocWriter;
use App\Services\Docs\RepositoryDocsSync;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * docs:sync-repo — os .md de docs/ viram documentações do Docs: guias para
 * todos os setores, o resto só para a TI. Só versiona o que mudou, arquiva o
 * que saiu, não se edita pela tela, e a antiga tela Documentação passa a
 * redirecionar (com a régua do setor valendo).
 */
class RepositoryDocsSyncTest extends TestCase
{
    use CreatesDocsSchema;

    private string $dir;
    private User $ti;
    private User $porter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();

        $this->ti = $this->makeUser('Pessoa da TI');
        $this->joinSector($this->ti, 'TI');
        $this->porter = $this->personIn('Porteiro', 'Portaria Teste');

        $this->dir = sys_get_temp_dir() . '/lara-docs-' . uniqid();
        File::ensureDirectoryExists($this->dir . '/guias');
        File::ensureDirectoryExists($this->dir . '/funcionalidades');

        File::put($this->dir . '/guias/ingressos.md', "---\nmodulo: Ingressos\npalavras: ingresso\n---\n\n# Ingressos — guia de uso\n\nVender ingressos no balcão.\n\n## Emitir\n<!-- telas: tickets.index -->\n\nNa tela **Ingressos**. Detalhes em [técnica](../funcionalidades/ingressos.md#tabelas).\n\n## Dúvidas comuns\n");
        File::put($this->dir . '/guias/primeiros-passos.md', "---\nmodulo: Primeiros passos\npalavras: x\n---\n\n# Primeiros passos\n\nComeçando.\n");
        File::put($this->dir . '/funcionalidades/ingressos.md', "# Ingressos\n\nO módulo usa `<x-icon>` e o model `Ticket`.\n\n## Tabelas\n\n```sql\nSELECT * FROM tickets;\n```\n\nVer o [guia](../guias/ingressos.md) e o [resumo](../resumo-modulos/Ingressos.md).\n");
        File::put($this->dir . '/01-visao-geral.md', "# 1. Visão geral\n\nO Lara é o sistema do clube.\n");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function sync(): array
    {
        return (new RepositoryDocsSync(app(DocWriter::class), $this->dir))->run();
    }

    private function doc(string $path): Doc
    {
        return Doc::where('source_path', $path)->firstOrFail();
    }

    public function test_guias_para_todos_e_o_resto_so_para_a_ti(): void
    {
        $this->assertSame(['created' => 4, 'updated' => 0, 'unchanged' => 0, 'archived' => 0, 'missing_sector' => false], $this->sync());

        $guide = $this->doc('docs/guias/ingressos.md');
        $tech = $this->doc('docs/funcionalidades/ingressos.md');

        $this->assertSame(Doc::VISIBILITY_GENERAL, $guide->visibility);
        $this->assertSame('Ingressos — guia de uso', $guide->title);
        $this->assertSame('Vender ingressos no balcão.', $guide->summary);
        $this->assertEqualsCanonicalizing(['guia de uso', 'ingressos'], $guide->tags()->pluck('name')->all());

        $this->assertSame(Doc::VISIBILITY_SECTORS, $tech->visibility);
        $this->assertSame([$this->sectorId('TI')], $tech->sectors()->pluck('sectors.id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($this->porter)->get(route('club-docs.show', $guide))->assertOk()->assertSee('Vem do repositório do Lara');
        $this->actingAs($this->porter)->get(route('club-docs.show', $tech))->assertNotFound();
        $this->actingAs($this->ti)->get(route('club-docs.show', $tech))->assertOk();
    }

    public function test_conteudo_sem_cabecalho_com_links_entre_arquivos_e_html_cru_escapado(): void
    {
        $this->sync();

        $guide = $this->doc('docs/guias/ingressos.md')->currentVersion;
        $tech = $this->doc('docs/funcionalidades/ingressos.md');

        $this->assertStringNotContainsString('modulo:', $guide->html);
        $this->assertStringNotContainsString('telas:', $guide->html);
        $this->assertStringNotContainsString('<h1', $guide->html, 'o # virou o título');
        $this->assertStringContainsString('data-doc-id="' . $tech->id . '" data-doc-anchor="tabelas"', $guide->html);

        $html = $tech->currentVersion->html;
        $this->assertStringContainsString('<code>&lt;x-icon&gt;</code>', $html);
        $this->assertStringContainsString('<code class="language-sql">', $html);
        $this->assertStringContainsString('resumo', $html);
        $this->assertStringNotContainsString('resumo-modulos', $html, 'link para o que não veio fica só o texto');

        // O porteiro lê o guia, mas o link para a técnica aparece indisponível.
        $this->actingAs($this->porter)->get(route('club-docs.show', 'ingressos-guia-de-uso'))
            ->assertOk()->assertSee('Documentação indisponível');
    }

    public function test_so_versiona_o_que_mudou_e_arquiva_o_que_saiu(): void
    {
        $this->sync();
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 4, 'archived' => 0, 'missing_sector' => false], $this->sync());

        File::put($this->dir . '/01-visao-geral.md', "# 1. Visão geral\n\nO Lara é o sistema do clube. Agora com Docs.\n");
        File::delete($this->dir . '/guias/primeiros-passos.md');

        $this->assertSame(['created' => 0, 'updated' => 1, 'unchanged' => 2, 'archived' => 1, 'missing_sector' => false], $this->sync());

        $overview = $this->doc('docs/01-visao-geral.md');
        $this->assertSame(2, $overview->versions_count);
        $this->assertSame('Atualizada pelo deploy (docs/01-visao-geral.md)', $overview->currentVersion->note);
        $this->assertSame(Doc::STATUS_ARCHIVED, $this->doc('docs/guias/primeiros-passos.md')->status);
    }

    public function test_conjuntos_por_pasta_em_ordem(): void
    {
        $this->sync();

        $guides = DocCollection::where('source_key', 'repo-guias')->firstOrFail();
        $this->assertSame(
            ['docs/guias/primeiros-passos.md', 'docs/guias/ingressos.md'],
            $guides->docs()->pluck('source_path')->all(),
        );

        // O porteiro vê o conjunto dos guias; o técnico some para ele.
        $this->actingAs($this->porter)->get(route('club-docs.collections.index'))
            ->assertSee('Guias de uso')->assertDontSee('O Lara — funcionalidades');
    }

    public function test_nao_se_edita_pela_tela(): void
    {
        $this->sync();
        $guide = $this->doc('docs/guias/ingressos.md');
        $collection = DocCollection::where('source_key', 'repo-guias')->firstOrFail();

        $this->assertFalse($guide->isEditableBy($this->ti));
        $this->actingAs($this->ti)->get(route('club-docs.edit', $guide))->assertForbidden();
        $this->actingAs($this->ti)->post(route('club-docs.history.restore', [$guide, 1]))->assertForbidden();
        $this->actingAs($this->ti)->post(route('club-docs.archive', $guide))->assertForbidden();
        $this->actingAs($this->ti)->delete(route('club-docs.destroy', $guide))->assertForbidden();
        // O conjunto da pasta, ao contrário, se edita.
        $this->actingAs($this->ti)->get(route('club-docs.collections.edit', $collection))->assertOk();
        $this->actingAs($this->ti)->get(route('club-docs.show', $guide))->assertDontSee(route('club-docs.edit', $guide));
    }

    public function test_conjunto_da_pasta_se_edita_e_o_deploy_respeita(): void
    {
        $this->sync();
        $collection = DocCollection::where('source_key', 'repo-guias')->firstOrFail();
        $first = $this->doc('docs/guias/primeiros-passos.md');
        $guide = $this->doc('docs/guias/ingressos.md');
        $other = Doc::create(['slug' => 'manual', 'title' => 'Manual do caixa', 'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL]);

        $this->actingAs($this->ti)->get(route('club-docs.collections.index'))
            ->assertSee(route('club-docs.collections.edit', $collection));

        // Renomeia, tira "Primeiros passos", inverte a ordem e põe uma documentação de fora.
        $this->actingAs($this->ti)->put(route('club-docs.collections.update', $collection), [
            'title' => 'Como usar o Lara', 'description' => 'Os guias.', 'doc_ids' => [$other->id, $guide->id],
        ])->assertRedirect(route('club-docs.collections.show', $collection));

        // Arquivo novo na pasta.
        File::put($this->dir . '/guias/torneios.md', "---
modulo: Torneios
palavras: x
---

# Torneios — guia de uso

Texto.
");
        $this->sync();

        $collection->refresh();
        $this->assertSame('Como usar o Lara', $collection->title);
        $this->assertSame(
            [$other->id, $guide->id, $this->doc('docs/guias/torneios.md')->id],
            $collection->docs()->pluck('docs.id')->map(fn ($id) => (int) $id)->all(),
            'o que tirei não volta; o arquivo novo entra no fim',
        );
        $this->assertNotContains($first->id, $collection->docs()->pluck('docs.id')->all());

        // Excluído por quem gerencia, não é recriado.
        $this->actingAs($this->ti)->delete(route('club-docs.collections.destroy', $collection))->assertRedirect();
        $this->sync();
        $this->assertSame(0, DocCollection::where('source_key', 'repo-guias')->count());
    }

    public function test_a_tela_antiga_redireciona_e_a_regua_vale(): void
    {
        // A tela antiga lê o docs/ de verdade: sincroniza o de verdade.
        $stats = app(RepositoryDocsSync::class)->run();
        $this->assertGreaterThan(20, $stats['created']);

        $guide = Doc::where('source_path', 'docs/guias/ingressos.md')->firstOrFail();
        $this->actingAs($this->porter)->get(route('docs.show', 'guias/ingressos'))->assertRedirect(route('club-docs.show', $guide));
        $this->actingAs($this->porter)->get(route('docs.index'))->assertRedirect(route('club-docs.index'));

        $tech = Doc::where('source_path', 'docs/funcionalidades/docs.md')->firstOrFail();
        $this->actingAs($this->porter)->get(route('docs.show', 'funcionalidades/docs'))->assertRedirect(route('club-docs.show', $tech));
        $this->actingAs($this->porter)->get(route('club-docs.show', $tech))->assertNotFound();

        // O que o Docs não traz (resumo-modulos) só abre para quem gerencia.
        $this->actingAs($this->porter)->get(route('docs.show', 'resumo-modulos/Docs'))->assertNotFound();
        $this->actingAs($this->ti)->get(route('docs.show', 'resumo-modulos/Docs'))->assertOk();
    }
}
