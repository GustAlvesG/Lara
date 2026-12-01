<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Models\User;
use App\Services\Docs\DocWriter;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * GET /api/docs/search — o HAL (IA) busca nas documentações em nome de um
 * funcionário e só recebe o que essa pessoa leria na tela: geral, as do
 * setor dela, nada de rascunho; arquivada só se pedir.
 */
class DocSearchApiTest extends TestCase
{
    use CreatesDocsSchema;

    private User $manager;
    private User $porter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();

        config(['services.api.token' => 'token-de-teste', 'api_tokens.legacy_enabled' => true]);

        $this->manager = $this->makeUser('Gestora TI');
        $this->joinSector($this->manager, 'TI');
        $this->porter = $this->personIn('Porteiro', 'Portaria Teste');

        $this->doc('Backup do Multiclubes', "## Retenção\n\nOs backups ficam 8 dias no servidor Veeam.", ['tags' => ['backup', 'veeam']]);
        $this->doc('Senhas do backup', 'Backup: a senha fica no cofre.', ['visibility' => Doc::VISIBILITY_SECTORS, 'sector_ids' => [$this->sectorId('TI')]]);
        $this->doc('Rascunho de backup', 'backup em teste', ['status' => Doc::STATUS_DRAFT]);
        $archived = $this->doc('Backup antigo', 'backup pelo SQL Backup Master');
        $archived->update(['status' => Doc::STATUS_ARCHIVED]);
    }

    private function doc(string $title, string $source, array $extra = []): Doc
    {
        return app(DocWriter::class)->save(null, $extra + [
            'title' => $title, 'summary' => null, 'format' => 'markdown', 'source' => $source,
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => [], 'note' => null, 'minor' => false,
        ], $this->manager)['doc'];
    }

    private function search(string $query): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/docs/search?' . $query, ['Authorization' => 'Bearer token-de-teste']);
    }

    public function test_pede_token_e_quem_pergunta(): void
    {
        $this->getJson('/api/docs/search?q=backup&user_id=' . $this->porter->id)->assertUnauthorized();
        $this->search('q=backup')->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->search('q=backup&user_id=999999')->assertUnprocessable();
    }

    public function test_so_o_que_a_pessoa_le(): void
    {
        $titles = $this->search('q=backup&user_id=portal_' . $this->porter->id)->assertOk()->json('data.*.title');
        $this->assertSame(['Backup do Multiclubes'], $titles);

        $titles = $this->search('q=backup&user_id=' . $this->manager->id)->assertOk()->json('data.*.title');
        $this->assertEqualsCanonicalizing(['Backup do Multiclubes', 'Senhas do backup'], $titles);

        $titles = $this->search('q=backup&include_archived=1&user_id=' . $this->porter->id)->json('data.*.title');
        $this->assertEqualsCanonicalizing(['Backup do Multiclubes', 'Backup antigo'], $titles);
    }

    public function test_formato_da_resposta(): void
    {
        $this->search('q=quanto tempo fica o backup no veeam&user_id=' . $this->porter->id)
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Backup do Multiclubes')
            ->assertJsonPath('data.0.sections.0', 'Retenção')
            ->assertJsonPath('data.0.audience', 'geral')
            ->assertJsonPath('data.0.tags', ['backup', 'veeam'])
            ->assertJsonPath('data.0.archived', false)
            ->assertJsonPath('data.0.url', route('club-docs.show', 'backup-do-multiclubes'))
            ->assertJsonFragment(['content' => 'Retenção Os backups ficam 8 dias no servidor Veeam.']);
    }
}
