<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocCollection;
use App\Models\User;
use App\Services\Docs\DocLinkResolver;
use App\Services\Docs\DocWriter;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * Links entre documentações (resolvidos para quem lê; "indisponível" para
 * quem não lê o destino; "Citada em") e conjuntos (ordem, progresso,
 * Anterior/Próxima, e quem monta não tira o que não vê).
 */
class DocLinksAndCollectionsTest extends TestCase
{
    use CreatesDocsSchema;

    private User $manager;
    private User $editor;
    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();

        $this->manager = $this->makeUser('Gestora TI');
        $this->joinSector($this->manager, 'TI');
        $this->editor = $this->editorIn('Editor Secretaria', 'Secretaria Teste');
        $this->reader = $this->personIn('Leitor', 'Portaria Teste');
    }

    private function doc(string $title, string $source = 'Texto', array $extra = []): Doc
    {
        return app(DocWriter::class)->save(null, $extra + [
            'title' => $title, 'summary' => null, 'format' => 'markdown', 'source' => $source,
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => [], 'note' => null, 'minor' => false,
        ], $this->manager)['doc'];
    }

    public function test_link_resolvido_para_quem_le_e_indisponivel_para_quem_nao_le(): void
    {
        $general = $this->doc('Rede do clube', "## Faixas\n\n10.0.0.0/8");
        $secret = $this->doc('Cofre TI', 'x', ['visibility' => Doc::VISIBILITY_SECTORS, 'sector_ids' => [$this->sectorId('TI')]]);
        $source = $this->doc('Backup', "Ver [rede](doc:rede-do-clube#faixas) e [cofre](doc:cofre-ti).");

        $resolver = app(DocLinkResolver::class);
        $html = $source->currentVersion->html;

        $forReader = $resolver->forViewer($html, $this->reader);
        $this->assertStringContainsString('href="' . route('club-docs.show', $general) . '#faixas"', $forReader);
        $this->assertStringContainsString('<span class="doc-link-off" title="Documentação indisponível">cofre</span>', $forReader);
        $this->assertStringNotContainsString('Cofre TI', $forReader, 'o título de documentação alheia não vaza');

        $this->assertStringContainsString('href="' . route('club-docs.show', $secret) . '"', $resolver->forViewer($html, $this->manager));

        // Renomear o destino não quebra o link.
        app(DocWriter::class)->save($general, [
            'title' => 'Rede e VLANs', 'summary' => null, 'format' => 'markdown', 'source' => "## Faixas\n\nok",
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => [], 'note' => null, 'minor' => false,
        ], $this->manager);
        $this->assertStringContainsString('title="Rede e VLANs"', $resolver->forViewer($html, $this->reader));

        // "Citada em" só com o que a pessoa lê.
        $this->actingAs($this->reader)->get(route('club-docs.show', $general))->assertSee('Citada em')->assertSee('Backup');
        $this->assertSame([$source->id], $secret->citedBy()->pluck('docs.id')->map(fn ($id) => (int) $id)->all());

        // Excluída vira indisponível.
        $general->delete();
        $this->assertStringNotContainsString('href=', $resolver->forViewer($html, $this->reader));
    }

    public function test_busca_de_links_do_editor_so_traz_o_que_a_pessoa_le(): void
    {
        $this->doc('Rede do clube', "## Faixas\n\nx\n\n## VPN\n\ny");
        $this->doc('Cofre da TI', 'x', ['visibility' => Doc::VISIBILITY_SECTORS, 'sector_ids' => [$this->sectorId('TI')]]);

        $this->actingAs($this->editor)->getJson(route('club-docs.link-search', ['q' => '']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'rede-do-clube')
            ->assertJsonPath('data.0.sections.1.id', 'vpn');
    }

    public function test_conjunto_em_ordem_com_progresso_e_anterior_proxima(): void
    {
        $a = $this->doc('Parte A');
        $b = $this->doc('Parte B');
        $c = $this->doc('Parte C');

        $this->actingAs($this->editor)->post(route('club-docs.collections.store'), [
            'title' => 'Backups', 'description' => 'Tudo de backup', 'doc_ids' => [$b->id, $a->id, $c->id],
        ])->assertRedirect();

        $collection = DocCollection::where('slug', 'backups')->firstOrFail();
        $this->assertSame([$b->id, $a->id, $c->id], $collection->docs()->pluck('docs.id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($this->reader)->post(route('club-docs.complete', $b));
        $this->actingAs($this->reader)->get(route('club-docs.collections.show', $collection))
            ->assertOk()->assertSee('1 de 3')->assertSee('Continuar');

        $this->actingAs($this->reader)->get(route('club-docs.show', [$a, 'conjunto' => 'backups']))
            ->assertOk()->assertSee('2 de 3')->assertSee('Anterior')->assertSee('Próxima do conjunto: Parte C');

        $this->actingAs($this->reader)->get(route('club-docs.collections.index'))->assertOk()->assertSee('Backups');
        $this->actingAs($this->reader)->get(route('club-docs.collections.create'))->assertForbidden();
        $this->actingAs($this->editor)->delete(route('club-docs.collections.destroy', $collection))->assertForbidden();
    }

    public function test_quem_monta_nao_tira_do_conjunto_o_que_nao_ve(): void
    {
        $visible = $this->doc('Geral');
        $hidden = $this->doc('Só TI', 'x', ['visibility' => Doc::VISIBILITY_SECTORS, 'sector_ids' => [$this->sectorId('TI')]]);

        $collection = DocCollection::create(['slug' => 'infra', 'title' => 'Infra']);
        $collection->docs()->sync([$hidden->id => ['position' => 1], $visible->id => ['position' => 2]]);

        $this->actingAs($this->editor)->get(route('club-docs.collections.edit', $collection))->assertOk()->assertSee('Mais 1 documentação');

        $this->actingAs($this->editor)->put(route('club-docs.collections.update', $collection), [
            'title' => 'Infra', 'doc_ids' => [$visible->id, $hidden->id],
        ])->assertRedirect();

        $this->assertSame([$visible->id, $hidden->id], $collection->docs()->pluck('docs.id')->map(fn ($id) => (int) $id)->all());

        // Conjunto só com documentação que a pessoa não lê some para ela.
        $onlyHidden = DocCollection::create(['slug' => 'cofre', 'title' => 'Cofre']);
        $onlyHidden->docs()->sync([$hidden->id => ['position' => 1]]);
        $this->actingAs($this->reader)->get(route('club-docs.collections.show', $onlyHidden))->assertNotFound();
        $this->actingAs($this->reader)->get(route('club-docs.collections.index'))->assertDontSee('Cofre');
    }
}
