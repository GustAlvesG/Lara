<?php

namespace Tests\Feature;

use App\Models\Sector;
use App\Models\SignatureContract;
use App\Models\SignatureContractImport;
use App\Models\User;
use App\Services\Signature\Contracts\ContractRecipients;
use App\Services\Signature\Directors\DirectorAreaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsContractDocx;
use Tests\Concerns\CreatesContractSchema;
use Tests\Concerns\MocksSignatureUser;
use Tests\TestCase;

/**
 * Novo contrato a partir de um Word, pela tela (10/12/2026).
 *
 * O que estes testes travam: o envio no modo automático cria o contrato e
 * abre o editor na aba Importação; o modo "eu marco" abre a marcação, a
 * prévia responde sem gravar e "Criar o contrato" grava uma vez só; o .doc
 * antigo e o que não é Word são recusados com o caminho; o Word original
 * fica guardado; e só quem enviou mexe na importação.
 */
class SignatureContractImportTest extends TestCase
{
    use BuildsContractDocx;
    use CreatesContractSchema;
    use MocksSignatureUser;

    private Sector $compras;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createContractSchema();
        $this->createPermissionSchema();

        Storage::fake(config('signature.disk'));
        Queue::fake();
        Mail::fake();

        $this->compras = Sector::create(['name' => 'Compras']);
        $this->criaPresidente();

        $destinatarios = \Mockery::mock(ContractRecipients::class);
        $destinatarios->shouldReceive('reviewers')->andReturn([]);
        $destinatarios->shouldReceive('author')->andReturn(null);
        $this->app->instance(ContractRecipients::class, $destinatarios);

        $diretores = \Mockery::mock(DirectorAreaService::class);
        $diretores->shouldReceive('options')->andReturn([]);
        $this->app->instance(DirectorAreaService::class, $diretores);
    }

    private function usuario(int $id = 1): User
    {
        $user = $this->usuarioComPermissoes(['assinatura.contratos']);
        $user->id = $id;
        $user->shouldReceive('sectorIds')->andReturn([$this->compras->id]);
        $user->shouldReceive('isManagementMember')->andReturn(false);

        return $user;
    }

    private function word(string $nome = 'Contrato Verde Vivo.docx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nome, (string) file_get_contents($this->docx($this->contratoBaguncado())));
    }

    public function test_criar_pela_tela_mostra_a_opcao_do_word(): void
    {
        $this->actingAs($this->usuario())->get(route('contracts.create'))
            ->assertOk()
            ->assertSee('A partir de um Word')
            ->assertSee(route('contracts.import.store'), false);
    }

    public function test_modo_automatico_cria_o_contrato_e_abre_a_importacao(): void
    {
        $resposta = $this->actingAs($this->usuario())->post(route('contracts.import.store'), [
            'sector_id' => $this->compras->id,
            'file' => $this->word(),
            'mode' => 'auto',
        ]);

        $contrato = SignatureContract::latest('id')->first();
        $this->assertNotNull($contrato);
        $resposta->assertRedirect(route('contracts.edit', ['signatureContract' => $contrato, 'importacao' => 1]));

        $this->assertSame(SignatureContract::STATUS_DRAFT, $contrato->status);
        // O nome do contrato é o do arquivo, sem o .docx (11/12/2026).
        $this->assertSame('Contrato Verde Vivo', $contrato->title);
        $this->assertSame('Contrato Verde Vivo', $contrato->content['title']);
        $this->assertSame('Limpeza 2026', \App\Services\Signature\Contracts\Import\ContractImporter::titleFromFileName('Limpeza__2026.DOCX'));
        $this->assertSame(['Do objeto', 'Do preço', 'Do prazo', 'Do foro'], array_column($contrato->content['clauses'], 'title'));
        $this->assertSame('VERDE VIVO PAISAGISMO LTDA', $contrato->content['parties'][0]['name']);
        $this->assertSame('pet', $contrato->content['establishment']);

        $importacao = SignatureContractImport::first();
        $this->assertSame($contrato->id, $importacao->signature_contract_id);
        $this->assertSame('auto', $importacao->mode);
        $this->assertSame('Contrato Verde Vivo.docx', $importacao->original_name);
        Storage::disk(config('signature.disk'))->assertExists($importacao->path);

        // O editor abre com a aba Importação (o que ficou em dúvida e o Word como era).
        $this->actingAs($this->usuario())->get(route('contracts.edit', ['signatureContract' => $contrato, 'importacao' => 1]))
            ->assertOk()
            ->assertSee('Contrato Verde Vivo.docx')
            ->assertViewHas('editorConfig', fn(array $c) => $c['import']['original'] === route('contracts.import.original', $importacao)
                && $c['import']['open'] === true
                && count($c['import']['paragraphs']) > 20);

        // O original baixa como foi enviado.
        $this->actingAs($this->usuario())->get(route('contracts.import.original', $importacao))->assertOk();
    }

    public function test_modo_eu_marco_abre_a_marcacao_e_cria_uma_vez_so(): void
    {
        $this->actingAs($this->usuario())->post(route('contracts.import.store'), [
            'sector_id' => $this->compras->id,
            'file' => $this->word(),
            'mode' => 'manual',
        ])->assertRedirect(route('contracts.import.show', SignatureContractImport::first()));

        $importacao = SignatureContractImport::first();
        $this->assertNull($importacao->signature_contract_id);
        $this->assertSame(0, SignatureContract::count());

        $this->actingAs($this->usuario())->get(route('contracts.import.show', $importacao))
            ->assertOk()
            ->assertSee('Nova cláusula começa aqui')
            // Os parágrafos vão em JSON para a tela (acentos escapados).
            ->assertSee('PRIMEIRA - DO OBJETO');

        $marcacao = [
            ['start' => 0, 'end' => 1, 'type' => 'opening'],
            ['start' => 2, 'end' => 3, 'type' => 'clause'],
            ['start' => 4, 'end' => 15, 'type' => 'clause'],
            ['start' => 16, 'end' => 22, 'type' => 'closing'],
        ];

        // A prévia não grava nada.
        $this->actingAs($this->usuario())
            ->postJson(route('contracts.import.preview', $importacao), ['segments' => $marcacao])
            ->assertOk()
            ->assertJsonCount(2, 'clauses');
        $this->assertSame(0, SignatureContract::count());

        $this->actingAs($this->usuario())
            ->post(route('contracts.import.build', $importacao), ['segments' => json_encode($marcacao)])
            ->assertRedirect();

        $contrato = SignatureContract::first();
        $this->assertCount(2, $contrato->content['clauses']);
        $this->assertSame('manual', $importacao->fresh()->mode);
        $this->assertSame($contrato->id, $importacao->fresh()->signature_contract_id);

        // De novo: não cria outro contrato, abre o que já existe.
        $this->actingAs($this->usuario())
            ->post(route('contracts.import.build', $importacao), ['segments' => json_encode($marcacao)])
            ->assertRedirect(route('contracts.edit', $contrato->id));
        $this->assertSame(1, SignatureContract::count());
    }

    public function test_marcacao_sem_clausula_e_recusada(): void
    {
        $this->actingAs($this->usuario())->post(route('contracts.import.store'), [
            'sector_id' => $this->compras->id,
            'file' => $this->word(),
            'mode' => 'manual',
        ]);

        $importacao = SignatureContractImport::first();

        $this->actingAs($this->usuario())
            ->from(route('contracts.import.show', $importacao))
            ->post(route('contracts.import.build', $importacao), ['segments' => json_encode([['start' => 0, 'end' => 22, 'type' => 'opening']])])
            ->assertRedirect(route('contracts.import.show', $importacao))
            ->assertSessionHas('warning');

        $this->assertSame(0, SignatureContract::count());
    }

    public function test_doc_antigo_e_arquivo_que_nao_e_word_sao_recusados(): void
    {
        $this->actingAs($this->usuario())->post(route('contracts.import.store'), [
            'sector_id' => $this->compras->id,
            'file' => UploadedFile::fake()->createWithContent('antigo.doc', 'xx'),
            'mode' => 'auto',
        ])->assertSessionHasErrors('file');
        $this->assertStringContainsString('Salvar como', session('errors')->first('file'));

        $this->actingAs($this->usuario())->post(route('contracts.import.store'), [
            'sector_id' => $this->compras->id,
            'file' => UploadedFile::fake()->createWithContent('falso.docx', 'não sou um Word'),
            'mode' => 'auto',
        ])->assertSessionHasErrors('file');

        $this->assertSame(0, SignatureContractImport::count());
        $this->assertSame(0, SignatureContract::count());
    }

    public function test_so_quem_enviou_mexe_na_importacao(): void
    {
        $this->actingAs($this->usuario())->post(route('contracts.import.store'), [
            'sector_id' => $this->compras->id,
            'file' => $this->word(),
            'mode' => 'manual',
        ]);

        $importacao = SignatureContractImport::first();
        $outro = $this->usuario(2);

        $this->actingAs($outro)->get(route('contracts.import.show', $importacao))->assertForbidden();
        $this->actingAs($outro)->postJson(route('contracts.import.preview', $importacao), ['segments' => []])->assertForbidden();
        $this->actingAs($outro)->post(route('contracts.import.build', $importacao), ['segments' => '[]'])->assertForbidden();
        $this->actingAs($outro)->get(route('contracts.import.original', $importacao))->assertForbidden();
    }
}
