<?php

namespace Tests\Feature\Docs;

use App\Authorization\Permissions as P;
use App\Models\Docs\Doc;
use App\Models\User;
use App\Services\Docs\DocWriter;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * A régua do módulo Docs: geral para todos; de setor só para quem está nele
 * (nem aparece na lista ou na busca); rascunho só para quem edita; quem
 * gerencia alcança tudo. Escrever: `documentacoes.editar` nos próprios
 * setores, sem tirar a documentação de setor alheio; arquivar e excluir são
 * de quem gerencia. E as telas, que precisam abrir.
 */
class DocAccessTest extends TestCase
{
    use CreatesDocsSchema;

    private User $manager;
    private User $infraEditor;
    private User $infraReader;
    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();

        // TI tem acesso total: gerencia as documentações sem configurar nada.
        $this->manager = $this->makeUser('Gestora TI');
        $this->joinSector($this->manager, 'TI');

        $this->infraEditor = $this->editorIn('Editor Infra', 'Infra');
        // Setor sem permissão nenhuma: só lê o que for dele.
        $this->infraReader = $this->personIn('Leitora Infra', 'Infra Leitura');

        $this->outsider = $this->personIn('Pessoa da Portaria', 'Portaria Teste');
    }

    private function doc(array $data = [], ?User $author = null): Doc
    {
        return app(DocWriter::class)->save(null, $data + [
            'title' => 'Backup dos bancos', 'summary' => 'Como o backup roda.', 'format' => 'markdown',
            'source' => "## Visão geral\n\nFull às 03:00.", 'status' => Doc::STATUS_PUBLISHED,
            'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => ['backup'], 'note' => null, 'minor' => false,
        ], $author ?? $this->manager)['doc'];
    }

    private function sectorDoc(array $sectors, array $data = []): Doc
    {
        return $this->doc($data + [
            'visibility' => Doc::VISIBILITY_SECTORS,
            'sector_ids' => array_map(fn ($name) => $this->sectorId($name), $sectors),
        ]);
    }

    private function form(array $data = []): array
    {
        return $data + [
            'title' => 'Procedimento novo', 'summary' => '', 'format' => 'visual', 'source' => '<p>Passo 1</p>',
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'tags' => ['rede', 'VPN'],
        ];
    }

    public function test_geral_abre_para_todo_mundo_e_aparece_na_lista(): void
    {
        $doc = $this->doc();

        $this->actingAs($this->outsider)->get(route('club-docs.show', $doc))->assertOk()->assertSee('Full às 03:00.');
        $this->actingAs($this->outsider)->get(route('club-docs.index'))->assertOk()->assertSee('Backup dos bancos');
    }

    public function test_de_setor_so_para_quem_esta_no_setor(): void
    {
        $doc = $this->sectorDoc(['Infra', 'Infra Leitura'], ['title' => 'Senhas do firewall']);

        $this->actingAs($this->outsider)->get(route('club-docs.show', $doc))->assertNotFound();
        $this->actingAs($this->outsider)->get(route('club-docs.index', ['q' => 'firewall']))->assertOk()->assertDontSee('Senhas do firewall');
        $this->actingAs($this->outsider)->get(route('club-docs.history', $doc))->assertNotFound();

        $this->actingAs($this->infraReader)->get(route('club-docs.show', $doc))->assertOk();
        $this->actingAs($this->infraReader)->get(route('club-docs.index', ['q' => 'firewall']))->assertSee('Senhas do firewall');
        $this->actingAs($this->manager)->get(route('club-docs.show', $doc))->assertOk();
    }

    public function test_rascunho_so_para_quem_pode_editar(): void
    {
        $doc = $this->sectorDoc(['Infra', 'Infra Leitura'], ['status' => Doc::STATUS_DRAFT, 'title' => 'Rascunho da VPN']);

        $this->actingAs($this->infraReader)->get(route('club-docs.show', $doc))->assertNotFound();
        $this->actingAs($this->infraReader)->get(route('club-docs.index'))->assertDontSee('Rascunho da VPN');
        $this->actingAs($this->infraEditor)->get(route('club-docs.show', $doc))->assertOk()->assertSee('Rascunho.');
        $this->actingAs($this->infraEditor)->get(route('club-docs.index'))->assertSee('Rascunho da VPN');
    }

    public function test_escrever_pede_permissao(): void
    {
        $this->actingAs($this->outsider)->get(route('club-docs.create'))->assertForbidden();
        $this->actingAs($this->outsider)->post(route('club-docs.store'), $this->form())->assertForbidden();
        $this->actingAs($this->outsider)->postJson(route('club-docs.preview'), ['format' => 'markdown', 'source' => 'x'])->assertForbidden();
    }

    public function test_criar_grava_a_versao_1_com_tags_e_setores(): void
    {
        $response = $this->actingAs($this->infraEditor)->post(route('club-docs.store'), $this->form([
            'visibility' => Doc::VISIBILITY_SECTORS,
            'sector_ids' => [$this->sectorId('Infra')],
        ]));

        $doc = Doc::where('slug', 'procedimento-novo')->firstOrFail();
        $response->assertRedirect(route('club-docs.show', $doc));

        $this->assertSame(1, $doc->versions_count);
        $this->assertSame('<p>Passo 1</p>', $doc->currentVersion->html);
        $this->assertSame(['rede', 'vpn'], $doc->tags()->pluck('name')->all());
        $this->assertSame([$this->sectorId('Infra')], $doc->sectors()->pluck('sectors.id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame($this->infraEditor->id, (int) $doc->created_by);
    }

    public function test_quem_so_edita_nao_escolhe_setor_alheio(): void
    {
        $this->actingAs($this->infraEditor)->post(route('club-docs.store'), $this->form([
            'visibility' => Doc::VISIBILITY_SECTORS,
            'sector_ids' => [$this->sectorId('Portaria Teste')],
        ]))->assertSessionHasErrors('sector_ids');

        $this->assertSame(0, Doc::count());
    }

    public function test_editar_mantem_o_setor_alheio_que_ja_estava(): void
    {
        $doc = $this->sectorDoc(['Infra', 'Portaria Teste']);

        $this->actingAs($this->infraEditor)->put(route('club-docs.update', $doc), $this->form([
            'base_version_id' => $doc->current_version_id,
            'visibility' => Doc::VISIBILITY_SECTORS,
            'sector_ids' => [$this->sectorId('Infra')],
            'title' => 'Backup dos bancos (revisto)',
        ]))->assertRedirect();

        $doc->refresh();
        $this->assertSame('Backup dos bancos (revisto)', $doc->title);
        $this->assertSame('backup-dos-bancos', $doc->slug, 'o endereço não muda com o título');
        $this->assertEqualsCanonicalizing(
            [$this->sectorId('Infra'), $this->sectorId('Portaria Teste')],
            $doc->sectors()->pluck('sectors.id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    public function test_editor_de_outro_setor_nao_edita(): void
    {
        $doc = $this->sectorDoc(['Portaria Teste']);

        $this->actingAs($this->infraEditor)->get(route('club-docs.edit', $doc))->assertNotFound();

        $general = $this->doc(['title' => 'Geral']);
        $this->actingAs($this->infraEditor)->get(route('club-docs.edit', $general))->assertOk();
    }

    public function test_conflito_de_edicao_nao_passa_por_cima_sem_confirmar(): void
    {
        $doc = $this->doc();
        $stale = $doc->current_version_id;
        app(DocWriter::class)->save($doc, [
            'title' => 'Backup dos bancos', 'summary' => null, 'format' => 'markdown', 'source' => 'Outra pessoa mudou.',
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => [], 'note' => null, 'minor' => false,
        ], $this->manager);

        $this->actingAs($this->infraEditor)->put(route('club-docs.update', $doc), $this->form(['base_version_id' => $stale]))
            ->assertSessionHas('doc_conflict');
        $this->assertSame(2, $doc->fresh()->versions_count);

        $this->actingAs($this->infraEditor)->put(route('club-docs.update', $doc), $this->form(['base_version_id' => $stale, 'force' => 1]))
            ->assertRedirect(route('club-docs.show', $doc));
        $this->assertSame(3, $doc->fresh()->versions_count);
    }

    public function test_arquivar_e_excluir_sao_de_quem_gerencia(): void
    {
        $doc = $this->doc();

        $this->actingAs($this->infraEditor)->post(route('club-docs.archive', $doc))->assertForbidden();
        $this->actingAs($this->infraEditor)->delete(route('club-docs.destroy', $doc))->assertForbidden();

        $this->actingAs($this->manager)->post(route('club-docs.archive', $doc))->assertRedirect();
        $this->assertSame(Doc::STATUS_ARCHIVED, $doc->fresh()->status);
        // Arquivada sai da lista, mas abre pelo endereço.
        $this->actingAs($this->outsider)->get(route('club-docs.index'))->assertDontSee('Backup dos bancos');
        $this->actingAs($this->outsider)->get(route('club-docs.show', $doc))->assertOk()->assertSee('Arquivada.');

        $this->actingAs($this->manager)->delete(route('club-docs.destroy', $doc))->assertRedirect(route('club-docs.index'));
        $this->assertSoftDeleted('docs', ['id' => $doc->id]);
        $this->actingAs($this->manager)->get(route('club-docs.show', $doc))->assertNotFound();
    }

    public function test_as_telas_abrem(): void
    {
        $doc = $this->doc(['source' => "## Um\n\n```sql\nSELECT 1\n```\n\n## Dois\n\ntexto"]);
        app(DocWriter::class)->save($doc, [
            'title' => 'Backup dos bancos', 'summary' => null, 'format' => 'markdown', 'source' => "## Um\n\nmudou\n\n## Dois\n\nainda aqui",
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => [], 'note' => 'Ajuste', 'minor' => false,
        ], $this->manager);

        $this->actingAs($this->manager);
        $this->get(route('club-docs.index'))->assertOk()->assertSee('Como o clube faz as coisas');
        $this->get(route('club-docs.show', $doc))->assertOk()->assertSee('Nesta documentação')->assertSee('Marcar como concluída');
        $this->get(route('club-docs.create'))->assertOk()->assertSee('Nova documentação');
        $this->get(route('club-docs.edit', $doc))->assertOk()->assertSee('Salvar nova versão')->assertSee('Digite e tecle Enter')->assertSee('name="tags[]"', false);
        $this->get(route('club-docs.history', $doc))->assertOk()->assertSee('Ajuste');
        $this->get(route('club-docs.history.show', [$doc, 1]))->assertOk()->assertSee('Esta não é a versão atual.');
        $this->get(route('club-docs.compare', [$doc, 'de' => 1, 'para' => 2]))->assertOk()->assertSee('linhas novas');
        $this->get(route('club-docs.readers', $doc))->assertOk()->assertSee('Gestora TI');
    }

    public function test_menu_mostra_docs_e_so_quem_escreve_ve_nova_documentacao(): void
    {
        $this->actingAs($this->outsider)->get(route('club-docs.index'))->assertSee('Documentações')->assertDontSee(route('club-docs.create'));
        $this->actingAs($this->infraEditor)->get(route('club-docs.index'))->assertSee(route('club-docs.create'));
        $this->assertTrue($this->infraEditor->can('escrever-documentacoes'));
        $this->assertFalse($this->infraEditor->can(P::DOCUMENTACOES_GERENCIAR));
    }
}
