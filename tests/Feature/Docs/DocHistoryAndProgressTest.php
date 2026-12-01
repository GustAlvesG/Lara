<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocRead;
use App\Models\User;
use App\Services\Docs\DocFiles;
use App\Services\Docs\DocWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * Histórico (cada salvamento é uma versão; "Tornar versão atual" copia a
 * antiga para uma nova) e progresso de leitura (abrir = lendo, percentual só
 * sobe, concluir guarda a versão, versão nova que não é correção pequena =
 * "atualizada desde a sua leitura"). E a prévia e as imagens do editor.
 */
class DocHistoryAndProgressTest extends TestCase
{
    use CreatesDocsSchema;

    private User $author;
    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();

        $this->author = $this->makeUser('Autora TI');
        $this->joinSector($this->author, 'TI');
        $this->reader = $this->personIn('Leitor', 'Secretaria Teste');
    }

    private function save(?Doc $doc, string $source, array $extra = []): Doc
    {
        return app(DocWriter::class)->save($doc, $extra + [
            'title' => 'Firewall', 'summary' => null, 'format' => 'markdown', 'source' => $source,
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'sector_ids' => [], 'tags' => [], 'note' => null, 'minor' => false,
        ], $this->author)['doc'];
    }

    public function test_cada_salvamento_e_uma_versao_e_restaurar_cria_outra(): void
    {
        $doc = $this->save(null, "linha 1\nlinha 2");
        $doc = $this->save($doc, "linha 1\nlinha dois", ['title' => 'Firewall do clube', 'note' => 'corrige']);

        $this->assertSame(2, $doc->versions_count);
        $this->assertSame('Firewall do clube', $doc->title);
        $this->assertSame([2, 1], $doc->versions()->pluck('number')->all());

        $this->actingAs($this->reader)->post(route('club-docs.history.restore', [$doc, 1]))->assertForbidden();
        $this->actingAs($this->author)->post(route('club-docs.history.restore', [$doc, 1]))->assertRedirect(route('club-docs.show', $doc));

        $doc->refresh();
        $current = $doc->currentVersion;
        $this->assertSame(3, $current->number);
        $this->assertSame("linha 1\nlinha 2", $current->source);
        $this->assertSame('Firewall', $doc->title);
        $this->assertSame(1, $current->restoredFrom->number);
        $this->assertSame(3, $doc->versions()->count(), 'nada foi apagado');

        $this->actingAs($this->reader)->get(route('club-docs.compare', [$doc, 'de' => 1, 'para' => 2]))
            ->assertOk()->assertSee('linha dois')->assertSee('+1');
    }

    public function test_progresso_de_leitura(): void
    {
        $doc = $this->save(null, 'Texto');

        $this->actingAs($this->reader)->get(route('club-docs.show', $doc))->assertOk();
        $read = DocRead::where('doc_id', $doc->id)->where('user_id', $this->reader->id)->firstOrFail();
        $this->assertSame(DocRead::STATE_READING, DocRead::stateFor($doc, $read));

        $this->actingAs($this->reader)->post(route('club-docs.progress', $doc), ['percent' => 60])->assertNoContent();
        $this->actingAs($this->reader)->post(route('club-docs.progress', $doc), ['percent' => 30])->assertNoContent();
        $this->assertSame(60, $read->fresh()->percent, 'o percentual só sobe');

        $this->actingAs($this->reader)->post(route('club-docs.complete', $doc))->assertRedirect();
        $read->refresh();
        $this->assertSame(DocRead::STATE_DONE, DocRead::stateFor($doc->fresh(), $read));
        $this->assertSame($doc->current_version_id, (int) $read->completed_version_id);

        // Correção pequena não muda nada para quem já leu.
        $doc = $this->save($doc, 'Texto.', ['minor' => true]);
        $this->assertSame(DocRead::STATE_DONE, DocRead::stateFor($doc, $read));

        // Versão de verdade: "atualizada desde a sua leitura".
        $doc = $this->save($doc, 'Texto novo de verdade.');
        $this->assertSame(DocRead::STATE_UPDATED, DocRead::stateFor($doc, $read));
        $this->actingAs($this->reader)->get(route('club-docs.index', ['leitura' => DocRead::STATE_UPDATED]))->assertSee('Firewall');
        $this->actingAs($this->reader)->get(route('club-docs.show', $doc))->assertSee('Atualizada desde a sua leitura.');

        $this->actingAs($this->reader)->delete(route('club-docs.reopen', $doc))->assertRedirect();
        $this->assertNull($read->fresh()->completed_at);
    }

    public function test_quem_nao_le_nao_marca_progresso(): void
    {
        $doc = $this->save(null, 'Segredo', ['visibility' => Doc::VISIBILITY_SECTORS, 'sector_ids' => [$this->sectorId('TI')]]);

        $this->actingAs($this->reader)->post(route('club-docs.progress', $doc), ['percent' => 50])->assertNotFound();
        $this->actingAs($this->reader)->post(route('club-docs.complete', $doc))->assertNotFound();
        $this->assertSame(0, DocRead::count());
    }

    public function test_previa_e_o_mesmo_compile_da_gravacao_e_avisa_senha(): void
    {
        $this->actingAs($this->author)->postJson(route('club-docs.preview'), [
            'format' => 'markdown',
            'source' => "## Título\n\nPASSWORD = 'Abc12345'\n\n[x](doc:nao-existe)",
        ])->assertOk()
            ->assertJsonPath('toc.0.id', 'titulo')
            ->assertJsonPath('missing.0', 'nao-existe')
            ->assertJsonPath('warnings.0.kind', 'senha')
            ->assertJsonMissingPath('warnings.0.excerpt');
    }

    public function test_aviso_de_senha_ao_salvar_nao_repete_o_trecho(): void
    {
        $this->actingAs($this->author)->post(route('club-docs.store'), [
            'title' => 'Login SQL', 'format' => 'markdown', 'source' => "Senha: Abc12345\n\nPASSWORD = '********'",
            'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL,
        ])->assertSessionHas('doc_warnings', [['kind' => 'senha', 'line' => 1]]);
    }

    public function test_imagem_so_para_quem_esta_logado(): void
    {
        Storage::fake(DocFiles::DISK);
        Storage::fake('local');

        $url = $this->actingAs($this->author)->post(route('club-docs.images.store'), [
            'image' => UploadedFile::fake()->image('print.png', 40, 40),
        ], ['Accept' => 'application/json'])->assertOk()->json('url');

        $this->assertMatchesRegularExpression('#^/documentacoes/imagens/[0-9a-f-]{36}\.png$#', $url);
        // No FTP, nunca no servidor do Lara.
        Storage::disk(DocFiles::DISK)->assertExists(DocFiles::imagePath(basename($url)));
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->actingAs($this->reader)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->author)->post(route('club-docs.images.store'), [
            'image' => UploadedFile::fake()->create('script.php', 1, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_imagem_antiga_do_disco_local_ainda_abre_e_vai_para_o_ftp(): void
    {
        Storage::fake(DocFiles::DISK);
        Storage::fake('local');
        $name = '0b2d6f0e-1111-4222-8333-444455556666.png';
        Storage::disk('local')->put(DocFiles::LEGACY_IMAGE_DIR . '/' . $name, 'PNGDATA');
        Storage::disk('local')->put(DocFiles::LEGACY_IMAGE_DIR . '/leia-me.txt', 'x');

        // Enviada antes de 03/12/2026: ainda abre do disco local.
        $this->actingAs($this->reader)->get(route('club-docs.images.show', $name))->assertOk();

        $this->artisan('docs:images-to-ftp')->expectsOutputToContain('1 imagem(ns) levadas para o FTP.')->assertSuccessful();
        $this->assertSame('PNGDATA', Storage::disk(DocFiles::DISK)->get(DocFiles::imagePath($name)));
        Storage::disk('local')->assertMissing(DocFiles::LEGACY_IMAGE_DIR . '/' . $name);
        Storage::disk('local')->assertExists(DocFiles::LEGACY_IMAGE_DIR . '/leia-me.txt');
        $this->actingAs($this->reader)->get(route('club-docs.images.show', $name))->assertOk();

        // De novo: nada a levar.
        $this->artisan('docs:images-to-ftp')->expectsOutputToContain('nenhuma imagem')->assertSuccessful();
    }

    public function test_ftp_fora_na_imagem(): void
    {
        Storage::fake('local');
        $broken = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $broken->shouldReceive('writeStream', 'exists')->andThrow(new \RuntimeException('Connection refused'));
        Storage::set(DocFiles::DISK, $broken);

        $this->actingAs($this->author)->post(route('club-docs.images.store'), [
            'image' => UploadedFile::fake()->image('print.png', 40, 40),
        ], ['Accept' => 'application/json'])->assertStatus(503)->assertJson(['message' => DocFiles::FTP_DOWN]);

        $this->actingAs($this->reader)->get(route('club-docs.images.show', '0b2d6f0e-1111-4222-8333-444455556666.png'))->assertStatus(503);

        // O comando do deploy só avisa.
        Storage::disk('local')->put(DocFiles::LEGACY_IMAGE_DIR . '/0b2d6f0e-1111-4222-8333-444455556666.png', 'PNGDATA');
        $this->artisan('docs:images-to-ftp')->expectsOutputToContain('o FTP não respondeu')->assertSuccessful();
        Storage::disk('local')->assertExists(DocFiles::LEGACY_IMAGE_DIR . '/0b2d6f0e-1111-4222-8333-444455556666.png');
    }
}
