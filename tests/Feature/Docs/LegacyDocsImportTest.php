<?php

namespace Tests\Feature\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocVersion;
use App\Models\User;
use App\Services\Docs\DocFiles;
use App\Services\Docs\LegacyDocsImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\CreatesDocsSchema;
use Tests\TestCase;

/**
 * docs:import-legacy — o site antigo (export do Mongo) entra no Docs com o
 * caso a caso decidido em 01/12/2026: o que fica de fora, o que entra
 * arquivado, setores pela sigla, autor pelo e-mail ou nome, senhas
 * mascaradas, links do site antigo viram links do Docs, imagens baixadas.
 */
class LegacyDocsImportTest extends TestCase
{
    use CreatesDocsSchema;

    private const SECRET = 'SenhaReal#2026';

    private string $dir;
    private User $erick;
    private User $gustavo;
    private User $ti;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDocsSchema();
        Storage::fake(DocFiles::DISK);
        Http::preventStrayRequests();

        $this->erick = $this->makeUser('Erick Porto', ['email' => 'erick@clube.test']);
        $this->gustavo = $this->makeUser('Gustavo Alves', ['email' => 'gustavo@clube.test']);
        $this->ti = $this->makeUser('Pessoa da TI');
        $this->joinSector($this->ti, 'TI');
        $this->sectorWith('Comercial');

        // O guia do SIV que substitui a documentação vazia do site antigo.
        Doc::create(['slug' => 'siv-guia-de-uso', 'title' => 'SIV — guia de uso', 'status' => Doc::STATUS_PUBLISHED, 'visibility' => Doc::VISIBILITY_GENERAL, 'source_path' => 'docs/guias/siv.md']);

        $this->dir = sys_get_temp_dir() . '/lara-legacy-' . uniqid();
        File::ensureDirectoryExists($this->dir);
        $this->writeExport();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function writeExport(array $extraDocs = []): void
    {
        $oid = fn (string $id) => ['$oid' => $id];
        $date = fn (string $d) => ['$date' => $d];
        $doc = fn (string $id, string $slug, string $title, string $content, ?string $sector, string $author, array $tags = []) => [
            '_id' => $oid($id), 'title' => $title, 'icon' => 'x', 'slug' => $slug, 'content' => $content,
            'tags' => array_map($oid, $tags), 'badgeIcon' => 'egg', 'badgeName' => 'Conquista', 'authorId' => $author,
            'targetSector' => $sector, 'createdAt' => $date('2026-03-02T13:00:00.000Z'), 'updatedAt' => $date('2026-04-10T18:30:00.000Z'), '__v' => 0,
        ];

        $documents = array_merge([
            $doc('d1', 'esp', 'Microcontroladores ESP', "# ESP\n\nPlaca do clube.\n\n```cpp\nconst char* password = \"" . self::SECRET . "\";\n```\n\nVeja a [rádio](https://docs.clubedosfuncionarios.com.br/#/docs/radio) e o [SIV](https://docs.clubedosfuncionarios.com.br/#/docs/sistema-de-identificacao-veicular).\n\n[![Ver documentação](https://img.shields.io/badge/Ver-x?style=for-the-badge)](https://docs.clubedosfuncionarios.com.br/)\n\n![Pinout](https://i.imgur.com/pinout.jpeg)\n\n![Foto do rack](img)\n\n![React](https://img.shields.io/badge/react-x.svg)\n\nAutomação em [espaços](https://docs.clubedosfuncionarios.com.br).", 's-ti', 'u-erick', ['t1', 't2']),
            $doc('d2', 'radio', 'Rádio', "# Rádio\n\nSom do parque.\n\n<img width=\"250px\" src=\"[https://i.imgur.com/caixa.jpeg](https://www.google.com/search?q=https://i.imgur.com/caixa.jpeg)\">\n\n![Sumiu](https://i.imgur.com/sumiu.png)", 's-ti', 'u-gustavo', ['t2']),
            $doc('d3', 'keepass', 'KeePass', "# KeePass\n\nCofre de senhas.", null, 'u-gustavo'),
            $doc('d4', 'token-gpos', 'Token GPOS', "# Tokens\n\nCadastro de tokens.", 's-com', 'u-denise'),
            $doc('d5', 'lara', 'Lara', "# Lara\n\nO sistema.", 's-ti', 'u-gustavo'),
            $doc('d6', 'glpi', 'GLPI', '# Introdução', 's-ti', 'u-erick'),
            $doc('d7', 'eventos-final-de-semana', 'EVENTOS', "### FESTAS\n\nSábado.", 's-atd', 'u-denise'),
        ], $extraDocs);

        $files = [
            'documents' => $documents,
            'tags' => [
                ['_id' => $oid('t1'), 'name' => 'CFCSN DOCS'],
                ['_id' => $oid('t2'), 'name' => 'Hardware'],
            ],
            'sectors' => [
                ['_id' => $oid('s-ti'), 'name' => 'Tecnologia da Informação'],
                ['_id' => $oid('s-com'), 'name' => 'Comercial'],
                ['_id' => $oid('s-atd'), 'name' => 'Atendimento'],
                ['_id' => $oid('s-nao'), 'name' => 'Setor Que Não Existe'],
            ],
            'users' => [
                ['_id' => $oid('u-erick'), 'name' => 'Erick', 'email' => 'ERICK@clube.test', 'sector' => []],
                ['_id' => $oid('u-gustavo'), 'name' => 'Gustavo Delgado Alves Gonçalves', 'email' => 'pessoal@gmail.test', 'sector' => []],
                ['_id' => $oid('u-denise'), 'name' => 'Denise Tonaz', 'email' => 'denise@clube.test', 'sector' => []],
            ],
            'progresses' => [
                ['_id' => $oid('p1'), 'docId' => $oid('d1'), 'userId' => $oid('u-erick'), 'highestPercentage' => 100, 'isCompleted' => true],
            ],
        ];

        foreach ($files as $name => $rows) {
            File::put($this->dir . '/' . $name . '.json', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }

    private function fakeImages(): void
    {
        Http::fake([
            'i.imgur.com/pinout.jpeg' => Http::response('JPEGDATA', 200, ['Content-Type' => 'image/jpeg']),
            'i.imgur.com/caixa.jpeg' => Http::response('JPEGDATA2', 200, ['Content-Type' => 'image/jpeg; charset=binary']),
            'i.imgur.com/sumiu.png' => Http::response('não achei', 404),
        ]);
    }

    private function doc(string $legacyId): Doc
    {
        return Doc::where('legacy_id', $legacyId)->firstOrFail();
    }

    public function test_ensaio_nao_grava_nem_baixa_e_nao_mostra_o_texto(): void
    {
        $this->artisan('docs:import-legacy', ['dir' => $this->dir, '--dry-run' => true])
            ->expectsOutputToContain('importa arquivada')
            ->expectsOutputToContain('fica de fora — vazia (só o título)')
            ->expectsOutputToContain('Sem conta no Lara (a documentação fica sem autor): Denise Tonaz.')
            ->doesntExpectOutputToContain(self::SECRET)
            ->expectsOutputToContain('Ensaio: nada foi gravado.')
            ->assertSuccessful();

        $this->assertSame(0, Doc::whereNotNull('legacy_id')->count());
        Http::assertNothingSent();
    }

    public function test_importa_com_o_caso_a_caso(): void
    {
        $this->fakeImages();
        $this->artisan('docs:import-legacy', ['dir' => $this->dir])
            ->doesntExpectOutputToContain(self::SECRET)
            ->expectsOutputToContain('Imagem não baixada (fica o endereço de fora): https://i.imgur.com/sumiu.png — HTTP 404')
            ->assertSuccessful();

        // De fora: a vazia e a dos eventos. Arquivada: Lara.
        $this->assertSame(4, Doc::whereNotNull('legacy_id')->where('status', Doc::STATUS_PUBLISHED)->count());
        $this->assertFalse(Doc::where('legacy_id', 'd6')->exists());
        $this->assertFalse(Doc::where('legacy_id', 'd7')->exists());
        $this->assertSame(Doc::STATUS_ARCHIVED, $this->doc('d5')->status);

        // Setores: "Tecnologia da Informação" → TI pela sigla; sem setor → geral; Token GPOS → Comercial + TI.
        $esp = $this->doc('d1');
        $this->assertSame(Doc::VISIBILITY_SECTORS, $esp->visibility);
        $this->assertSame(['TI'], $esp->sectors()->pluck('name')->all());
        $this->assertSame(Doc::VISIBILITY_GENERAL, $this->doc('d3')->visibility);
        $this->assertEqualsCanonicalizing(['Comercial', 'TI'], $this->doc('d4')->sectors()->pluck('name')->all());

        // Autor: pelo e-mail (sem caixa), pelo nome, ou ninguém.
        $this->assertSame($this->erick->id, (int) $esp->created_by);
        $this->assertSame($this->gustavo->id, (int) $this->doc('d2')->created_by);
        $this->assertNull($this->doc('d4')->created_by);

        // Datas de lá; slug antigo; tags sem a do site antigo; uma versão, com nota.
        $this->assertSame('2026-03-02 13:00', $esp->created_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-04-10 18:30', $esp->fresh()->updated_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('esp', $esp->slug);
        $this->assertSame(['hardware'], $esp->tags()->pluck('name')->all());
        $this->assertSame(1, $esp->versions_count);
        $version = $esp->currentVersion;
        $this->assertSame(LegacyDocsImport::NOTE, $version->note);
        $this->assertSame(DocVersion::FORMAT_MARKDOWN, $version->format);
        $this->assertSame('2026-04-10 18:30', $version->created_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('Placa do clube.', $esp->summary);

        // Progresso não vem: todo mundo começa do zero.
        $this->assertSame(0, DB::table('doc_reads')->count());
    }

    public function test_senha_mascarada_links_e_imagens(): void
    {
        $this->fakeImages();
        $this->artisan('docs:import-legacy', ['dir' => $this->dir])->assertSuccessful();

        $esp = $this->doc('d1')->currentVersion;
        $radio = $this->doc('d2');

        // A senha nunca entra, nem no histórico.
        $this->assertSame(0, DocVersion::where('source', 'like', '%' . self::SECRET . '%')->count());
        $this->assertStringContainsString('password = "' . LegacyDocsImport::MASK . '"', $esp->source);

        // Link do site antigo → documentação importada; o da vazia → guia do SIV.
        $this->assertStringContainsString('data-doc-id="' . $radio->id . '"', $esp->html);
        $this->assertStringContainsString('data-doc-id="' . Doc::where('source_path', 'docs/guias/siv.md')->value('id') . '"', $esp->html);
        $this->assertStringNotContainsString('docs.clubedosfuncionarios', $esp->source);
        $this->assertStringContainsString('Automação em espaços.', $esp->source, 'link para a página inicial vira texto');
        $this->assertStringNotContainsString('Ver documentação', $esp->source, 'selo para o site antigo sai');
        $this->assertStringContainsString('`React`', $esp->source, 'selo solto vira texto');
        $this->assertStringNotContainsString('](img)', $esp->source, 'imagem sem endereço sai');
        $this->assertEqualsCanonicalizing([$radio->id, Doc::where('source_path', 'docs/guias/siv.md')->value('id')], $this->doc('d1')->linksTo()->pluck('docs.id')->all());

        // Imagens baixadas para o Lara; a que falhou fica com o endereço de fora.
        $this->assertMatchesRegularExpression('#!\[Pinout\]\(/documentacoes/imagens/[0-9a-f-]{36}\.jpg\)#', $esp->source);
        $this->assertCount(2, Storage::disk(DocFiles::DISK)->files('Lara/Docs/imagens'));
        $radioSource = $radio->currentVersion->source;
        $this->assertMatchesRegularExpression('#<img width="250px" src="/documentacoes/imagens/[0-9a-f-]{36}\.jpg">#', $radioSource);
        $this->assertStringContainsString('https://i.imgur.com/sumiu.png', $radioSource);

        // A imagem abre para quem está logado.
        preg_match('#/documentacoes/imagens/([0-9a-f-]{36}\.jpg)#', $esp->source, $m);
        $this->actingAs($this->ti)->get(route('club-docs.images.show', $m[1]))->assertOk();
        $this->actingAs($this->ti)->get(route('club-docs.show', 'esp'))->assertOk()->assertSee('Placa do clube.');
    }

    public function test_de_novo_nao_duplica_nem_versiona_e_respeita_excluida(): void
    {
        $this->fakeImages();
        $this->artisan('docs:import-legacy', ['dir' => $this->dir])->assertSuccessful();
        $this->doc('d3')->delete();

        $this->artisan('docs:import-legacy', ['dir' => $this->dir, '--sem-imagens' => true])
            ->expectsOutputToContain('já importada (e excluída depois)')
            ->expectsOutputToContain('0 importa(m), 0 arquivada(s), 2 de fora, 5 já no Docs')
            ->assertSuccessful();

        $this->assertSame(5, Doc::withTrashed()->whereNotNull('legacy_id')->count());
        $this->assertSame(1, $this->doc('d1')->versions_count);
    }

    public function test_setor_que_nao_existe_no_lara_trava_tudo(): void
    {
        $this->writeExport([[
            '_id' => ['$oid' => 'd9'], 'title' => 'Órfã', 'slug' => 'orfa', 'content' => 'Texto.', 'tags' => [],
            'authorId' => 'u-erick', 'targetSector' => 's-nao', 'createdAt' => ['$date' => '2026-03-02T13:00:00.000Z'],
        ]]);

        $this->artisan('docs:import-legacy', ['dir' => $this->dir, '--dry-run' => true])
            ->expectsOutputToContain('setor "Setor Que Não Existe" não existe no Lara')
            ->assertFailed();

        $this->expectException(RuntimeException::class);
        try {
            app(LegacyDocsImport::class)->run($this->dir, false);
        } finally {
            $this->assertSame(0, Doc::whereNotNull('legacy_id')->count());
        }
    }

    public function test_sem_o_export_avisa(): void
    {
        $this->artisan('docs:import-legacy', ['dir' => $this->dir . '/nao-existe'])
            ->expectsOutputToContain('Não achei documents.json')
            ->assertFailed();
    }
}
