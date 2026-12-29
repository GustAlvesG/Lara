<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocCollection;
use App\Models\User;
use App\Services\Docs\DocFiles;
use App\Services\Docs\DocLinkResolver;
use App\Services\Docs\DocWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;
use ZipArchive;

/**
 * Docs › Importar pacote: várias documentações de uma vez, links entre elas,
 * conjunto na ordem, reenvio que reconhece o arquivo e não passa por cima da
 * edição da tela, e a régua de setores (nunca vira Geral sozinho).
 */
class DocPackageImportTest extends TestCase
{
    use CreatesDocsSchema;

    private User $manager;
    private User $editor;
    private User $reader;

    private const README = "---\npacote: backup-veeam\nconjunto: Backup do clube\ndescricao: Rotina e restauração.\n---\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();
        Storage::fake(DocFiles::DISK);

        $this->manager = $this->makeUser('Gestora TI');
        $this->joinSector($this->manager, 'TI');
        $this->editor = $this->editorIn('Editor Secretaria', 'Secretaria Teste');
        $this->reader = $this->personIn('Leitor', 'Portaria Teste');
    }

    private function md(string $title, string $body, string $who = 'Geral', string $extra = ''): string
    {
        return "---\ntitulo: {$title}\nresumo: Resumo de {$title}\nquem_le: {$who}\ntags: backup, veeam\n{$extra}---\n\n{$body}\n";
    }

    private function pack(array $override = []): array
    {
        return array_filter($override + [
            'README.md' => self::README,
            '01-visao-geral.md' => $this->md('Visão geral do backup', "Veja [como restaurar](02-restaurar.md#se-der-errado)."),
            '02-restaurar.md' => $this->md('Restaurar uma VM', "Leia antes a [visão geral](./01-visao-geral.md).\n\n## Se der errado\n\nChame a TI."),
        ], fn ($c) => $c !== null);
    }

    private function send(User $user, string $route, array $files, array $extra = []): TestResponse
    {
        $uploads = [];
        foreach ($files as $name => $content) {
            $uploads[] = $content instanceof UploadedFile ? $content : UploadedFile::fake()->createWithContent($name, $content);
        }

        return $this->actingAs($user)->post(route('club-docs.import.' . $route), $extra + ['files' => $uploads, 'file_count' => count($uploads)], ['Accept' => 'application/json']);
    }

    private function check(array $files, ?User $user = null, array $extra = []): array
    {
        return $this->send($user ?? $this->manager, 'check', $files, $extra)->assertOk()->json();
    }

    /** Confere e importa com o que a conferência sugeriu, mais os ajustes. */
    private function import(array $files, ?User $user = null, array $changes = [], array $extra = []): TestResponse
    {
        $plan = $this->check($files, $user, $extra);
        $items = [];
        foreach ($plan['items'] as $item) {
            $items[$item['key']] = ($changes[$item['key']] ?? []) + $item;
        }

        return $this->send($user ?? $this->manager, 'store', $files, $extra + ['plan' => json_encode([
            'fingerprint' => $plan['fingerprint'], 'items' => $items, 'collection' => $plan['collection'],
        ])]);
    }

    private function doc(string $key): Doc
    {
        return Doc::where('package_key', 'backup-veeam/' . $key)->firstOrFail();
    }

    private function item(array $plan, string $key): array
    {
        return collect($plan['items'])->firstWhere('key', $key);
    }

    private function png(int $size = 2): string
    {
        $image = imagecreatetruecolor($size, $size);
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    public function test_cria_tudo_com_links_nos_dois_sentidos_e_o_conjunto_em_ordem(): void
    {
        $plan = $this->check($this->pack());
        $this->assertSame(['visao-geral', 'restaurar'], array_column($plan['items'], 'key'));
        $this->assertSame([[], []], array_column($plan['items'], 'warnings'));
        $this->assertSame(0, Doc::count(), 'a conferência não grava');

        $collection = fn () => DocCollection::where('package_key', 'backup-veeam')->firstOrFail();
        $response = $this->import($this->pack())->assertOk();
        $response->assertJsonPath('redirect', route('club-docs.collections.show', $collection()));

        [$overview, $restore] = [$this->doc('visao-geral'), $this->doc('restaurar')];
        $this->assertSame(Doc::STATUS_PUBLISHED, $overview->status);
        $this->assertSame('Resumo de Visão geral do backup', $overview->summary);
        $this->assertSame(['backup', 'veeam'], $overview->tags->pluck('name')->all());
        $this->assertStringNotContainsString('titulo:', $overview->currentVersion->source);

        $resolver = app(DocLinkResolver::class);
        $this->assertStringContainsString('href="' . route('club-docs.show', $restore) . '#se-der-errado"', $resolver->forViewer($overview->currentVersion->html, $this->reader));
        $this->assertStringContainsString('href="' . route('club-docs.show', $overview) . '"', $resolver->forViewer($restore->currentVersion->html, $this->reader));

        $this->assertSame('Backup do clube', $collection()->title);
        $this->assertSame([$overview->id, $restore->id], $collection()->docs()->pluck('docs.id')->all());
        $this->actingAs($this->reader)->get(route('club-docs.show', [$overview, 'conjunto' => 'backup-do-clube']))->assertOk()->assertSee('1 de 2');
    }

    public function test_zip_com_pasta_e_imagem(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pkg');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('lara-docs/README.md', self::README);
        $zip->addFromString('lara-docs/01-tela.md', $this->md('Tela', "![painel](prints/01.png)\n\n![login](PRINT: tela (aba A) e botão)\n\nVeja ![falta](prints/99.png) aqui."));
        $zip->addFromString('lara-docs/prints/01.png', $this->png());
        $zip->addFromString('lara-docs/script.exe', 'x');
        $zip->addFromString('__MACOSX/lara-docs/._01-tela.md', 'lixo');
        $zip->close();
        $upload = fn () => ['p.zip' => new UploadedFile($path, 'p.zip', 'application/zip', null, true)];

        $plan = $this->check($upload());
        $this->assertCount(1, $plan['items']);
        $this->assertStringContainsString('script.exe', implode(' ', $plan['notices']));
        $this->assertStringContainsString('Prints pendentes: login — tela (aba A) e botão; falta — 99.png.', implode(' ', $plan['items'][0]['warnings']));
        Storage::disk(DocFiles::DISK)->assertDirectoryEmpty('/');

        $this->import($upload())->assertOk();
        $html = $this->doc('tela')->currentVersion->html;
        $this->assertSame(1, preg_match('#src="/documentacoes/imagens/([^"]+)"#', $html, $m));
        Storage::disk(DocFiles::DISK)->assertExists(DocFiles::imagePath($m[1]));
        $this->actingAs($this->reader)->get('/documentacoes/imagens/' . $m[1])->assertOk();
        $this->assertStringContainsString('<aside class="doc-callout doc-callout--note"><p><strong>Print pendente:</strong> login — tela (aba A) e botão', preg_replace('/>\s+</', '><', $html));
        $this->assertStringContainsString('Veja <strong>Print pendente:</strong> falta', $html);

        // A mesma imagem dá o mesmo endereço: nada mudou.
        $this->assertSame('unchanged', $this->check($upload())['items'][0]['state']);
        unlink($path);
    }

    public function test_codigo_nao_e_reescrito(): void
    {
        $body = "Use `[x](02-restaurar.md)` assim:\n\n```markdown\n[y](02-restaurar.md)\n![p](PRINT: z)\n```\n\nE [z](02-restaurar.md \"dica\"), [r][1] e <a href=\"02-restaurar.md\">h</a>.\n\n[1]: 02-restaurar.md";
        $this->import($this->pack(['01-visao-geral.md' => $this->md('Visão', $body)]))->assertOk();

        $source = $this->doc('visao-geral')->currentVersion->source;
        $this->assertStringContainsString('`[x](02-restaurar.md)`', $source);
        $this->assertStringContainsString("[y](02-restaurar.md)\n![p](PRINT: z)\n```", $source);
        $this->assertStringContainsString('[z](doc:restaurar-uma-vm "dica")', $source);
        $this->assertSame(3, substr_count($this->doc('visao-geral')->currentVersion->html, 'data-doc-id="' . $this->doc('restaurar')->id . '"'));
    }

    public function test_reenvio_so_versiona_o_que_mudou_mesmo_renumerado(): void
    {
        $this->import($this->pack())->assertOk();

        $files = $this->pack(['02-restaurar.md' => null, '03-restaurar.md' => $this->md('Restaurar uma VM', "Texto novo.\n\n## Se der errado\n\nx"), '02-agenda.md' => $this->md('Agenda', 'Diário.')]);
        $files['01-visao-geral.md'] = str_replace('02-restaurar.md', '03-restaurar.md', $files['01-visao-geral.md']);
        $plan = $this->check($files);
        $this->assertSame(['unchanged', 'new', 'changed'], array_column($plan['items'], 'state'));
        $this->assertSame(['skip', 'import', 'import'], array_column($plan['items'], 'action'));

        $this->import($files)->assertOk();
        $this->assertSame(3, Doc::count());
        $this->assertSame(1, $this->doc('visao-geral')->versions_count);
        $this->assertSame(2, $this->doc('restaurar')->versions_count);
        $this->assertSame(['visao-geral', 'agenda', 'restaurar'], DocCollection::first()->docs->map(fn ($d) => explode('/', $d->package_key)[1])->all());

        // Só o arquivo que mudou, com o pacote na ficha: a ordem fica.
        $only = ['01-visao-geral.md' => $this->md('Visão geral do backup', 'Só isto, ver [a](03-restaurar.md).', 'Geral', "pacote: backup-veeam\n")];
        $plan = $this->check($only);
        $this->assertStringContainsString('Agenda', $plan['notices'][0]);
        $this->assertSame([], $plan['items'][0]['warnings'], 'o link acha o que já foi importado');
        $this->import($only)->assertOk();
        $this->assertSame(['visao-geral', 'agenda', 'restaurar'], DocCollection::first()->docs->map(fn ($d) => explode('/', $d->package_key)[1])->all());
        $this->assertSame('Backup do clube', DocCollection::first()->title);
    }

    public function test_edicao_pela_tela_fica_a_nao_ser_que_escolha_substituir(): void
    {
        $this->import($this->pack())->assertOk();
        $doc = $this->doc('restaurar');
        app(DocWriter::class)->save($doc, [
            'title' => 'Restaurar uma VM', 'summary' => null, 'format' => 'markdown', 'source' => 'Corrigido na tela.', 'status' => 'published',
            'visibility' => 'general', 'sector_ids' => [], 'tags' => [], 'note' => null, 'minor' => false,
        ], $this->manager);

        // O arquivo não mudou: nem pergunta.
        $this->assertSame('unchanged', $this->item($this->check($this->pack()), 'restaurar')['state']);

        $files = $this->pack(['02-restaurar.md' => $this->md('Restaurar uma VM', 'Do arquivo.'), '03-novo.md' => $this->md('Novo', 'x')]);
        $item = $this->item($this->check($files), 'restaurar');
        $this->assertSame(['conflict', 'skip'], [$item['state'], $item['action']]);
        $this->import($files)->assertOk();
        $this->assertSame('Corrigido na tela.', $doc->fresh()->currentVersion->source);
        $this->assertSame('unchanged', $this->item($this->check($files), 'restaurar')['state'], 'não pergunta de novo');

        $this->import($files, null, ['restaurar' => ['action' => 'import']])->assertOk();
        $this->assertSame('Do arquivo.', trim($doc->fresh()->currentVersion->source));
        $this->assertSame(3, $doc->fresh()->versions_count);
    }

    public function test_quem_le_nunca_vira_geral_sozinho(): void
    {
        $files = $this->pack([
            '01-visao-geral.md' => $this->md('Visão', 'a', 'Setor Inventado'),
            '02-restaurar.md' => "Sem ficha nenhuma.\n",
            '03-ti.md' => $this->md('Servidor', 'b', 'ti, Secretaria Teste'),
        ]);
        $plan = $this->check($files);
        $this->assertSame(['', '', 'sectors'], array_column($plan['items'], 'visibility'));
        $this->assertEqualsCanonicalizing([$this->sectorId('TI'), $this->sectorId('Secretaria Teste')], $plan['items'][2]['sector_ids']);

        $this->import($files)->assertUnprocessable()->assertJsonPath('errors.files.0', 'Escolha quem lê "Visão".');
        $this->assertSame(0, Doc::count());
        $this->assertSame(0, DocCollection::count());

        // Quem só edita não põe no setor dos outros.
        $this->assertSame([$this->sectorId('Secretaria Teste')], $this->item($this->check($files, $this->editor), 'ti')['sector_ids']);
        $this->import($files, $this->editor, ['visao-geral' => ['visibility' => 'sectors', 'sector_ids' => [$this->sectorId('TI')]]])->assertUnprocessable();
    }

    public function test_restrita_pela_tela_nao_reabre_no_reenvio(): void
    {
        $this->import($this->pack())->assertOk();
        $doc = $this->doc('restaurar');
        $doc->update(['visibility' => 'sectors']);
        $doc->sectors()->sync([$this->sectorId('TI')]);

        $files = $this->pack(['02-restaurar.md' => $this->md('Restaurar uma VM', "Mudou.\n\n## Se der errado\n\nx")]);
        $plan = $this->check($files);
        $this->assertSame('sectors', $this->item($plan, 'restaurar')['visibility']);
        $this->assertStringContainsString('mantido o que já está no Lara (TI)', $this->item($plan, 'restaurar')['warnings'][0]);
        $this->assertStringContainsString('nem todos os leitores', $this->item($plan, 'visao-geral')['warnings'][0]);
        $this->import($files)->assertOk();
        $this->assertFalse($doc->fresh()->isReadableBy($this->reader));

        // Quem não edita a do outro setor não mexe nem vê o título de lá.
        $item = $this->item($this->check($files, $this->editor), 'restaurar');
        $this->assertSame(['blocked', true, null], [$item['state'], $item['locked'], $item['url']]);
        $this->import($files, $this->editor, ['restaurar' => ['action' => 'import', 'visibility' => 'general']])->assertUnprocessable();
    }

    public function test_senha_entra_como_rascunho_e_o_conjunto_publica_depois(): void
    {
        $files = $this->pack(['01-visao-geral.md' => $this->md('Visão geral', "Texto.\n\nsenha: Abc12345")]);
        $item = $this->item($this->check($files), 'visao-geral');
        $this->assertSame('draft', $item['status']);
        $this->assertStringContainsString('senha na linha 10', $item['warnings'][0]);
        $this->assertStringNotContainsString('Abc12345', implode(' ', $item['warnings']));

        $this->import($files)->assertOk();
        $collection = DocCollection::firstOrFail();
        $this->actingAs($this->reader)->get(route('club-docs.collections.show', $collection))->assertOk()->assertDontSee('Visão geral')->assertSee('Restaurar uma VM');
        $this->actingAs($this->reader)->post(route('club-docs.collections.publish', $collection))->assertForbidden();

        // Editar o conjunto não tira o rascunho do lugar.
        $ids = $collection->docs()->pluck('docs.id')->all();
        $this->actingAs($this->manager)->get(route('club-docs.collections.edit', $collection))->assertOk();
        $this->actingAs($this->manager)->put(route('club-docs.collections.update', $collection), ['title' => 'Backup do clube', 'doc_ids' => $ids]);
        $this->assertSame($ids, $collection->docs()->pluck('docs.id')->all());

        $this->actingAs($this->manager)->get(route('club-docs.collections.show', $collection))->assertSee('1 rascunho neste conjunto');
        $this->actingAs($this->manager)->post(route('club-docs.collections.publish', $collection))->assertRedirect();
        $this->assertSame('published', $this->doc('visao-geral')->status);
    }

    public function test_pacote_antigo_usa_a_tabela_do_readme_e_pede_o_nome(): void
    {
        $files = [
            'README.md' => "# Documentação\n\n| Arquivo | Título | Resumo (1 frase, até 300 caracteres) | Quem lê | Tags |\n|---|---|---|---|---|\n| `01-a.md` | Título A | Resumo A | `TI` | rede, `vpn` |\n| [02-b.md](02-b.md) | Título B | Resumo \\| B | Geral (todos os funcionários) | rede |\n",
            '01-a.md' => "# Outro título\n\nTexto e [b](02-b.md).",
            '02-b.md' => 'Texto B.',
        ];
        $this->assertTrue($this->check($files)['needs_name']);

        $plan = $this->check($files, null, ['name' => 'Rede do clube']);
        $this->assertSame(['Título A', 'Título B'], array_column($plan['items'], 'title'));
        $this->assertSame(['Resumo A', 'Resumo | B'], array_column($plan['items'], 'summary'));
        $this->assertSame(['sectors', 'general'], array_column($plan['items'], 'visibility'));
        $this->assertSame(['rede', 'vpn'], $plan['items'][0]['tags']);

        $this->import($files, null, [], ['name' => 'Rede do clube'])->assertOk();
        $this->assertStringStartsWith('Texto e [b](doc:titulo-b)', Doc::where('package_key', 'rede-do-clube/a')->first()->currentVersion->source);

        // Conjunto renomeado na tela: o nome novo ainda acha o pacote.
        DocCollection::first()->update(['title' => 'Rede e VPN']);
        $this->assertSame('rede-do-clube', $this->check($files, null, ['name' => 'Rede e VPN'])['package']);
    }

    public function test_link_que_faltava_e_refeito_quando_o_arquivo_vem(): void
    {
        $this->import($this->pack(), null, ['restaurar' => ['action' => 'skip']])->assertOk();
        $this->assertStringNotContainsString('<a', $this->doc('visao-geral')->currentVersion->html);

        $plan = $this->check($this->pack());
        $this->assertSame(['changed', 'new'], array_column($plan['items'], 'state'));
        $this->import($this->pack())->assertOk();
        $this->assertStringContainsString('data-doc-id="' . $this->doc('restaurar')->id . '"', $this->doc('visao-geral')->currentVersion->html);
    }

    public function test_avisos_de_link_quebrado_e_secao_inexistente(): void
    {
        $plan = $this->check($this->pack(['01-visao-geral.md' => $this->md('Visão', '[a](99-nada.md) e [b](02-restaurar.md#nao-tem) e [c](https://x.com/y.md).')]));
        $warnings = implode(' ', $this->item($plan, 'visao-geral')['warnings']);
        $this->assertStringContainsString('"99-nada.md" fica só como texto', $warnings);
        $this->assertStringContainsString('"#nao-tem", que não existe', $warnings);
        $this->assertStringNotContainsString('x.com', $warnings);
    }

    public function test_mudou_depois_da_conferencia_ou_ftp_fora_nao_grava_nada(): void
    {
        $plan = $this->check($this->pack());
        $payload = fn ($plan) => ['plan' => json_encode(['fingerprint' => $plan['fingerprint'], 'items' => collect($plan['items'])->keyBy('key'), 'collection' => $plan['collection']])];
        $this->send($this->manager, 'store', $this->pack(['02-restaurar.md' => $this->md('X', 'outro')]), $payload($plan))
            ->assertUnprocessable()->assertJsonPath('errors.files.0', 'Os arquivos ou as documentações mudaram depois da conferência. Confira de novo antes de importar.');

        $files = $this->pack(['01-visao-geral.md' => $this->md('V', '![a](a.png)'), 'a.png' => $this->png(3)]);
        $plan = $this->check($files);
        config(['filesystems.disks.docs_ftp' => ['driver' => 'ftp', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'x', 'password' => 'x', 'timeout' => 1, 'throw' => true]]);
        Storage::forgetDisk(DocFiles::DISK);
        $this->send($this->manager, 'store', $files, $payload($plan))->assertStatus(503);
        $this->assertSame(0, Doc::count());
    }

    public function test_excluida_antes_e_criada_de_novo(): void
    {
        $this->import($this->pack())->assertOk();
        $old = $this->doc('restaurar');
        $old->delete();

        $this->import($this->pack())->assertOk();
        $this->assertNotSame($old->id, $this->doc('restaurar')->id);
        $this->assertTrue($old->fresh()->trashed());
    }

    public function test_envios_recusados_e_permissao(): void
    {
        $this->actingAs($this->reader)->get(route('club-docs.import.create'))->assertForbidden();
        $this->send($this->reader, 'check', $this->pack())->assertForbidden();
        $this->actingAs($this->editor)->get(route('club-docs.import.create'))->assertOk()->assertSee('Secretaria Teste')->assertSee('Conferir');

        $this->send($this->manager, 'check', ['a.txt' => 'x'])->assertUnprocessable();
        $this->send($this->manager, 'check', ['a.zip' => 'não é zip'])->assertUnprocessable();
        $this->send($this->manager, 'check', $this->pack(['04-restaurar.md' => 'x']))->assertUnprocessable();
        $this->send($this->manager, 'check', $this->pack(), ['file_count' => 30])->assertUnprocessable();
        $this->send($this->manager, 'check', $this->pack(['01-visao-geral.md' => $this->md('V', 'x', 'Geral', "pacote: outro\n")]))->assertUnprocessable();
        $this->assertTrue($this->item($this->check($this->pack(['02-restaurar.md' => $this->md('Vazia', '')])), 'restaurar')['locked']);
    }
}
