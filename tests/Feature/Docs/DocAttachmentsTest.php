<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocAttachment;
use App\Models\User;
use App\Services\Docs\DocWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * Anexos de documentação: quem lê baixa, quem edita põe e tira; tirar não
 * apaga (fica no histórico, e só quem edita ainda baixa); tipos de cofre,
 * chave e HTML recusados; arquivo de texto com cara de senha avisa.
 */
class DocAttachmentsTest extends TestCase
{
    use CreatesDocsSchema;

    private User $editor;
    private User $reader;
    private User $outsider;
    private Doc $doc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();
        Storage::fake(DocAttachment::DISK);

        // Infra só lê; a permissão de editar vem de outro setor da editora.
        $this->reader = $this->personIn('Leitor Infra', 'Infra');
        $this->editor = $this->editorIn('Editora Infra', 'Editores Docs');
        $this->joinSector($this->editor, 'Infra');
        $this->outsider = $this->personIn('Pessoa da Portaria', 'Portaria Teste');

        $this->doc = app(DocWriter::class)->save(null, [
            'title' => 'Backup dos bancos', 'summary' => 'Como o backup roda.', 'format' => 'markdown',
            'source' => "## Visão geral\n\nFull às 03:00.", 'status' => Doc::STATUS_PUBLISHED,
            'visibility' => Doc::VISIBILITY_SECTORS, 'sector_ids' => [$this->sectorId('Infra')], 'tags' => [], 'note' => null, 'minor' => false,
        ], $this->editor)['doc'];
    }

    private function upload(User $user, array $files)
    {
        return $this->actingAs($user)->post(route('club-docs.attachments.store', $this->doc), ['files' => $files]);
    }

    public function test_quem_edita_anexa_e_quem_le_baixa(): void
    {
        $this->upload($this->editor, [
            UploadedFile::fake()->create('Manual do Veeam.pdf', 300, 'application/pdf'),
            UploadedFile::fake()->createWithContent('backup.ps1', "Write-Host 'ok'\n"),
        ])->assertRedirect(route('club-docs.show', $this->doc) . '#anexos')->assertSessionHas('success', '2 anexos adicionados.');

        $this->assertSame(2, $this->doc->attachments()->count());
        $pdf = $this->doc->attachments()->where('name', 'Manual do Veeam.pdf')->firstOrFail();
        $script = $this->doc->attachments()->where('name', 'backup.ps1')->firstOrFail();
        // No FTP, numa pasta por documentação, com nome UUID.
        Storage::disk(DocAttachment::DISK)->assertExists($pdf->path);
        $this->assertMatchesRegularExpression('#^Lara/Docs/anexos/' . $this->doc->id . '/[0-9a-f-]{36}\.pdf$#', $pdf->path);
        $this->assertFalse(Storage::disk('local')->exists($pdf->path), 'nada no servidor do Lara');
        $this->assertSame($this->editor->id, (int) $pdf->uploaded_by);

        $this->actingAs($this->reader)->get(route('club-docs.show', $this->doc))
            ->assertOk()->assertSee('Manual do Veeam.pdf')->assertSee('backup.ps1')
            ->assertDontSee('Escolher arquivos');

        // PDF abre no navegador; script sempre baixa, sem o navegador adivinhar o tipo.
        $this->actingAs($this->reader)->get(route('club-docs.attachments.download', [$this->doc, $pdf->id]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $download = $this->actingAs($this->reader)->get(route('club-docs.attachments.download', [$this->doc, $script->id]))->assertOk();
        $this->assertStringStartsWith('attachment;', $download->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $download->headers->get('Content-Type'));
    }

    public function test_a_regua_do_setor_vale_para_o_anexo(): void
    {
        $this->upload($this->editor, [UploadedFile::fake()->create('planilha.xlsx', 10)]);
        $file = $this->doc->attachments()->firstOrFail();

        $this->actingAs($this->outsider)->get(route('club-docs.attachments.download', [$this->doc, $file->id]))->assertNotFound();
        $this->upload($this->reader, [UploadedFile::fake()->create('x.pdf', 1)])->assertForbidden();
        $this->actingAs($this->reader)->delete(route('club-docs.attachments.destroy', [$this->doc, $file->id]))->assertForbidden();

        // Anexo de outra documentação não abre por esta.
        $other = Doc::create(['slug' => 'outra', 'title' => 'Outra', 'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL]);
        $this->actingAs($this->reader)->get(route('club-docs.attachments.download', [$other, $file->id]))->assertNotFound();
    }

    public function test_tirar_nao_apaga_e_fica_no_historico(): void
    {
        $this->upload($this->editor, [UploadedFile::fake()->create('antigo.pdf', 5)]);
        $file = $this->doc->attachments()->firstOrFail();

        $this->actingAs($this->editor)->delete(route('club-docs.attachments.destroy', [$this->doc, $file->id]))
            ->assertRedirect(route('club-docs.show', $this->doc) . '#anexos');

        $this->assertSame(0, $this->doc->attachments()->count());
        $file = DocAttachment::withTrashed()->findOrFail($file->id);
        $this->assertTrue($file->trashed());
        $this->assertSame($this->editor->id, (int) $file->removed_by);
        Storage::disk(DocAttachment::DISK)->assertExists($file->path);

        $this->flushSession(); // a mensagem "tirado" é da editora
        $this->actingAs($this->reader)->get(route('club-docs.show', $this->doc))->assertDontSee('antigo.pdf');
        $this->actingAs($this->reader)->get(route('club-docs.history', $this->doc))->assertOk()->assertSee('antigo.pdf')->assertSee('Editora Infra');
        $this->actingAs($this->reader)->get(route('club-docs.attachments.download', [$this->doc, $file->id]))->assertNotFound();
        $this->actingAs($this->editor)->get(route('club-docs.attachments.download', [$this->doc, $file->id]))->assertOk();
    }

    public function test_recusa_cofre_chave_e_html_e_avisa_senha_em_texto(): void
    {
        foreach (['senhas.kdbx', 'servidor.pem', '.env', 'pagina.html', 'logo.svg', 'instalar.exe'] as $name) {
            $this->upload($this->editor, [UploadedFile::fake()->create($name, 1)])->assertSessionHasErrors('files.0');
        }
        $this->assertSame(0, DocAttachment::withTrashed()->count());

        $this->upload($this->editor, [UploadedFile::fake()->createWithContent('config.ini', "[db]\nhost = 10.0.0.5\npassword = Segredo123\n")])
            ->assertSessionHas('doc_warnings', fn ($w) => count($w) === 1 && $w[0]['line'] === 3 && str_contains($w[0]['kind'], 'config.ini'));
    }

    public function test_ftp_fora_avisa_e_nao_grava(): void
    {
        $broken = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $broken->shouldReceive('writeStream')->andThrow(new \RuntimeException('Connection refused'));
        $broken->shouldReceive('exists')->andThrow(new \RuntimeException('Connection refused'));
        Storage::set(DocAttachment::DISK, $broken);

        $this->upload($this->editor, [UploadedFile::fake()->create('a.pdf', 1)])
            ->assertSessionHasErrors(['files' => 'O servidor de arquivos (FTP) não respondeu. Tente de novo em alguns minutos; se continuar, avise a TI. Nenhum arquivo foi anexado.']);
        $this->assertSame(0, DocAttachment::count());

        $file = DocAttachment::create(['doc_id' => $this->doc->id, 'name' => 'a.pdf', 'path' => 'Lara/Docs/anexos/x.pdf', 'size' => 1]);
        $this->actingAs($this->reader)->get(route('club-docs.attachments.download', [$this->doc, $file->id]))->assertStatus(503);
    }

    public function test_documentacao_do_repositorio_nao_recebe_anexo(): void
    {
        $repo = Doc::create(['slug' => 'guia', 'title' => 'Guia', 'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'source_path' => 'docs/guias/x.md']);
        $ti = $this->makeUser('Pessoa da TI');
        $this->joinSector($ti, 'TI');

        $this->actingAs($ti)->post(route('club-docs.attachments.store', $repo), ['files' => [UploadedFile::fake()->create('a.pdf', 1)]])->assertForbidden();
    }
}
