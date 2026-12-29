<?php

namespace Tests\Feature;

use App\Authorization\Permissions as P;
use App\Models\SignatureAuditEvent;
use App\Models\SignatureContract;
use App\Models\SignatureDocument;
use App\Models\SignatureMinorTerm;
use App\Models\SignatureTemplate;
use App\Models\User;
use App\Services\Signature\SignatureDocumentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesSignatureSchema;
use Tests\Concerns\MocksSignatureUser;
use Tests\TestCase;

/**
 * Assinaturas por setor (29/12/2026): modelos, documentos e assinatura só de
 * quem é do setor; acesso total vê tudo. Ver App\Services\Signature\SignatureSectors.
 */
class SignatureSectorTest extends TestCase
{
    use CreatesSignatureSchema;
    use MocksSignatureUser;

    private const ATENDIMENTO = 1;
    private const SOCIAL = 2;
    private const TI = 3;

    private const TODAS = [
        P::ASSINATURA_DOCUMENTOS, P::ASSINATURA_CONSULTAR, P::ASSINATURA_MODELOS,
        P::ASSINATURA_EVIDENCIAS, P::ASSINATURA_REVISAR,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSignatureSchema();
        $this->createPermissionSchema();
        DB::table('sectors')->insert([['id' => self::SOCIAL, 'name' => 'Social'], ['id' => self::TI, 'name' => 'TI']]);
        Storage::fake(config('signature.disk'));
    }

    /** @param  array<int, int>  $setores */
    private function pessoa(array $setores, array $permissoes = self::TODAS): User
    {
        $usuario = $this->usuarioComPermissoes($permissoes);
        $usuario->shouldReceive('sectorIds')->andReturn($setores);

        return $usuario;
    }

    private function gerente(): User
    {
        $usuario = $this->usuarioComPermissoes([], ['Gerência']);
        $usuario->shouldReceive('sectorIds')->andReturn([self::TI]);

        return $usuario;
    }

    private function envio(SignatureTemplate $modelo, array $extra = []): array
    {
        return $extra + [
            'signature_template_id' => $modelo->id,
            'signers' => [['name' => 'Maria de Souza', 'cpf' => '123.456.789-09', 'role' => 'signer']],
        ];
    }

    public function test_lista_so_os_documentos_do_setor(): void
    {
        $this->criaDocumentoDeAssinatura(['title' => 'Do atendimento']);
        $this->criaDocumentoDeAssinatura(['title' => 'Do social', 'sector_id' => self::SOCIAL, 'sector_name' => 'Social']);
        $this->criaDocumentoDeAssinatura(['title' => 'Sem dono', 'sector_id' => null, 'sector_name' => null]);

        $this->actingAs($this->pessoa([self::ATENDIMENTO]))->get(route('signature-documents.index'))
            ->assertOk()->assertSee('Do atendimento')->assertDontSee('Do social')->assertDontSee('Sem dono')
            ->assertDontSee('Todos os setores');

        // Sem setor nenhum: a permissão sozinha não mostra nada.
        $this->actingAs($this->pessoa([]))->get(route('signature-documents.index'))
            ->assertOk()->assertDontSee('Do atendimento')->assertDontSee('Sem dono');

        // Filtro por outro setor não fura o recorte.
        $this->actingAs($this->pessoa([self::ATENDIMENTO]))->get(route('signature-documents.index', ['setor' => self::SOCIAL]))
            ->assertOk()->assertDontSee('Do social');

        $this->actingAs($this->gerente())->get(route('signature-documents.index'))
            ->assertOk()->assertSee('Do atendimento')->assertSee('Do social')->assertSee('Sem dono')->assertSee('Todos os setores');
        $this->actingAs($this->gerente())->get(route('signature-documents.index', ['setor' => 'sem']))
            ->assertOk()->assertSee('Sem dono')->assertDontSee('Do social');
        $this->actingAs($this->pessoa([self::ATENDIMENTO, self::SOCIAL]))->get(route('signature-documents.index', ['setor' => self::SOCIAL]))
            ->assertOk()->assertSee('Do social')->assertDontSee('Do atendimento');
    }

    public function test_documento_de_outro_setor_nao_abre_nem_se_assina(): void
    {
        $documento = $this->criaDocumentoDeAssinatura();
        $signatario = $documento->signers()->first();
        $deFora = $this->pessoa([self::SOCIAL]);

        foreach (['show', 'edit', 'pdf', 'status'] as $rota) {
            $this->actingAs($deFora)->get(route('signature-documents.' . $rota, $documento))->assertForbidden();
        }

        foreach (['freeze', 'cancel', 'hide', 'govbr.prepare', 'attachments.store', 'review', 'answers.approve'] as $rota) {
            $this->actingAs($deFora)->post(route('signature-documents.' . $rota, $documento))->assertForbidden();
        }

        $this->actingAs($deFora)->post(route('signature-documents.release', [$documento, $signatario]))->assertForbidden();
        $this->actingAs($deFora)->post(route('signature-documents.remote-link.store', [$documento, $signatario]))->assertForbidden();
        $this->assertFalse($deFora->can('viewEvidence', $documento));
        $this->assertSame(SignatureDocument::STATUS_DRAFT, $documento->fresh()->status);

        $this->actingAs($this->pessoa([self::ATENDIMENTO]))->get(route('signature-documents.show', $documento))
            ->assertOk()->assertSee('Setor:')->assertDontSee('Trocar o setor');
        $this->actingAs($this->gerente())->get(route('signature-documents.show', $documento))->assertOk()->assertSee('Trocar o setor');
    }

    public function test_documento_fica_no_setor_de_quem_gera(): void
    {
        $modelo = $this->criaModeloDeAssinatura(['sectors' => [self::ATENDIMENTO, self::SOCIAL]]);

        $this->actingAs($this->pessoa([self::SOCIAL]))->post(route('signature-documents.store'), $this->envio($modelo))
            ->assertSessionHasNoErrors();
        $documento = SignatureDocument::latest('id')->first();
        $this->assertSame([self::SOCIAL, 'Social'], [$documento->sector_id, $documento->sector_name]);

        // Dois setores possíveis: precisa escolher, e só entre os dela.
        $dupla = $this->pessoa([self::ATENDIMENTO, self::SOCIAL]);
        $this->actingAs($dupla)->get(route('signature-documents.create', ['template' => $modelo->id]))->assertOk()->assertSee('Escolha o setor…');
        $this->actingAs($dupla)->post(route('signature-documents.store'), $this->envio($modelo))->assertSessionHasErrors('sector_id');
        $this->actingAs($dupla)->post(route('signature-documents.store'), $this->envio($modelo, ['sector_id' => self::TI]))->assertSessionHasErrors('sector_id');
        $this->actingAs($dupla)->post(route('signature-documents.store'), $this->envio($modelo, ['sector_id' => self::ATENDIMENTO]))->assertSessionHasNoErrors();
        $this->assertSame(self::ATENDIMENTO, SignatureDocument::latest('id')->first()->sector_id);
        $this->assertSame(2, SignatureDocument::count());
    }

    public function test_modelo_de_outro_setor_nao_aparece_nem_gera_documento(): void
    {
        $modelo = $this->criaModeloDeAssinatura(['name' => 'Ficha do atendimento']);
        $social = $this->pessoa([self::SOCIAL]);

        $this->actingAs($social)->get(route('signature-templates.index'))->assertOk()->assertDontSee('Ficha do atendimento');
        $this->actingAs($social)->get(route('signature-documents.create'))->assertOk()->assertDontSee('Ficha do atendimento');
        $this->actingAs($social)->get(route('signature-documents.index'))->assertOk()->assertDontSee('Ficha do atendimento');

        foreach (['show', 'edit', 'docx', 'link-info'] as $rota) {
            $this->actingAs($social)->get(route('signature-templates.' . $rota, $modelo))->assertForbidden();
        }

        $this->actingAs($social)->put(route('signature-templates.sectors', $modelo), ['sectors' => [self::SOCIAL]])->assertForbidden();
        $this->actingAs($social)->delete(route('signature-templates.destroy', $modelo))->assertForbidden();
        $this->actingAs($social)->post(route('signature-documents.store'), $this->envio($modelo))->assertSessionHasErrors('sector_id');
        $this->assertSame(0, SignatureDocument::count());
        $this->assertSame(1, SignatureTemplate::count());
    }

    public function test_setores_do_modelo_valem_para_todas_as_versoes(): void
    {
        $modelo = $this->criaModeloDeAssinatura(['name' => 'Ficha comum']);
        $atendente = $this->pessoa([self::ATENDIMENTO]);
        $social = $this->pessoa([self::SOCIAL]);

        $this->actingAs($atendente)->get(route('signature-templates.show', $modelo))->assertOk()->assertSee('Salvar setores');

        // Tirar o próprio setor deixaria a pessoa sem ver o modelo.
        $this->actingAs($atendente)->put(route('signature-templates.sectors', $modelo), ['sectors' => [self::SOCIAL]])->assertSessionHasErrors('sectors');
        $this->actingAs($atendente)->put(route('signature-templates.sectors', $modelo), [])->assertSessionHasErrors('sectors');
        $this->actingAs($atendente)->put(route('signature-templates.sectors', $modelo), ['sectors' => [self::ATENDIMENTO, self::SOCIAL]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, SignatureTemplate::count());

        $nova = $modelo->fresh()->newVersion(['name' => 'Ficha comum'], 1);
        $this->actingAs($social)->get(route('signature-templates.show', $nova))->assertOk();
        $this->actingAs($social)->get(route('signature-templates.index'))->assertSee('Ficha comum')->assertSee('Atendimento, Social');
    }

    public function test_modelo_novo_exige_o_setor_de_quem_cria(): void
    {
        $dados = ['name' => 'Novo', 'body_html' => '<p>Texto</p>[[assinatura]]', 'identity_check' => 'partial'];
        $dupla = $this->pessoa([self::ATENDIMENTO, self::SOCIAL]);

        $this->actingAs($dupla)->get(route('signature-templates.create'))->assertOk()->assertSee('Setores que usam este modelo');
        $this->actingAs($dupla)->post(route('signature-templates.store'), $dados)->assertSessionHasErrors('sectors');
        $this->actingAs($dupla)->post(route('signature-templates.store'), $dados + ['sectors' => [self::TI]])->assertSessionHasErrors('sectors');
        $this->assertSame(0, SignatureTemplate::count());

        $this->actingAs($dupla)->post(route('signature-templates.store'), $dados + ['sectors' => [self::SOCIAL, self::TI]])->assertSessionHasNoErrors();
        $this->assertSame([self::SOCIAL, self::TI], SignatureTemplate::first()->sectorIds());
    }

    public function test_vinculo_novo_so_com_modelo_do_setor(): void
    {
        $lgpd = $this->criaModeloDeAssinatura(['name' => 'LGPD', 'sectors' => [self::SOCIAL]]);
        $dados = ['name' => 'Ficha', 'body_html' => '<p>Texto</p>[[assinatura]]', 'identity_check' => 'partial', 'linked_templates' => [['root_id' => $lgpd->root_id]]];
        $atendente = $this->pessoa([self::ATENDIMENTO]);

        $this->actingAs($atendente)->post(route('signature-templates.store'), $dados)->assertSessionHasErrors('linked_templates.0.root_id');

        // O vínculo que já existia continua valendo na revisão e ao gerar documento.
        $ficha = $this->criaModeloDeAssinatura(['name' => 'Ficha', 'linked_templates' => [['root_id' => $lgpd->root_id, 'fields' => [], 'parties' => []]]]);
        $this->actingAs($atendente)->get(route('signature-templates.edit', $ficha))->assertOk()->assertSee('LGPD');
        $this->actingAs($atendente)->put(route('signature-templates.update', $ficha), $dados)->assertSessionHasNoErrors();
        $this->actingAs($atendente)->post(route('signature-documents.store'), $this->envio($ficha->currentVersion()))->assertSessionHasNoErrors();
    }

    public function test_so_o_acesso_total_troca_o_setor_e_fica_na_trilha(): void
    {
        $documento = $this->criaDocumentoDeAssinatura();

        $this->actingAs($this->pessoa([self::ATENDIMENTO]))
            ->put(route('signature-documents.sector', $documento), ['sector_id' => self::SOCIAL])->assertForbidden();

        $this->actingAs($this->gerente())->put(route('signature-documents.sector', $documento), ['sector_id' => 99])->assertSessionHasErrors('sector_id');
        $this->actingAs($this->gerente())->put(route('signature-documents.sector', $documento), ['sector_id' => self::SOCIAL])->assertSessionHasNoErrors();

        $documento->refresh();
        $this->assertSame([self::SOCIAL, 'Social'], [$documento->sector_id, $documento->sector_name]);
        $evento = $documento->auditEvents()->where('event', SignatureAuditEvent::EVENT_SECTOR_CHANGED)->sole();
        $this->assertSame(['Atendimento', 'Social'], [$evento->payload['de'], $evento->payload['para']]);
    }

    public function test_revisao_so_traz_o_setor(): void
    {
        Carbon::setTestNow('2026-12-29 10:00:00');

        foreach ([['Do atendimento', self::ATENDIMENTO], ['Do social', self::SOCIAL]] as [$titulo, $setor]) {
            $this->criaDocumentoDeAssinatura(['title' => $titulo, 'sector_id' => $setor])
                ->forceFill(['status' => SignatureDocument::STATUS_FINALIZED, 'finalized_at' => '2026-12-20 10:00:00'])->save();
        }

        $this->actingAs($this->pessoa([self::SOCIAL]))->get(route('signature-reviews.index'))
            ->assertOk()->assertSee('Do social')->assertDontSee('Do atendimento');
        $this->actingAs($this->gerente())->get(route('signature-reviews.index'))
            ->assertOk()->assertSee('Do social')->assertSee('Do atendimento');
    }

    public function test_documento_de_contrato_segue_o_setor_do_contrato(): void
    {
        $documento = $this->criaDocumentoDeAssinatura(['sector_id' => null, 'sector_name' => null]);
        SignatureContract::create(['title' => 'Contrato', 'signature_document_id' => $documento->id, 'sector_id' => self::SOCIAL]);

        $this->assertTrue($this->pessoa([self::SOCIAL])->can('view', $documento));
        $this->assertFalse($this->pessoa([self::ATENDIMENTO])->can('view', $documento));
        $this->assertFalse($this->gerente()->can('changeSector', $documento));
    }

    public function test_pdf_enviado_pronto_pergunta_o_setor_a_quem_tem_mais_de_um(): void
    {
        $this->actingAs($this->pessoa([self::ATENDIMENTO, self::SOCIAL]))->get(route('signature-documents.upload'))
            ->assertOk()->assertSee('Escolha o setor…');
        $this->actingAs($this->pessoa([self::ATENDIMENTO, self::SOCIAL]))->post(route('signature-documents.upload.store'), [])
            ->assertSessionHasErrors('sector_id');
        $this->actingAs($this->pessoa([]))->post(route('signature-documents.upload.store'), [])->assertSessionHasErrors('sector_id');
    }

    /** O que já existia: Atendimento, menos o de modelo criado por gente da TI. */
    public function test_migration_distribui_o_que_ja_existia_e_pode_rodar_de_novo(): void
    {
        (require base_path('database/migrations/2026_06_05_102715_create_user_sector_table.php'))->up();
        Schema::disableForeignKeyConstraints();
        DB::table('user_sector')->insert(['user_id' => 9, 'sector_id' => self::TI, 'role' => 'coordinator']);

        $comum = $this->criaModeloDeAssinatura(['created_by' => 5, 'sectors' => []]);
        $daTi = $this->criaModeloDeAssinatura(['created_by' => 9, 'sectors' => []]);
        // Revisado por outra pessoa: vale quem criou a primeira versão.
        $daTiV2 = $daTi->newVersion([], 5);
        $sem = ['sector_id' => null, 'sector_name' => null];
        // Gerado por alguém da TI, mas de modelo do Atendimento.
        $a = $this->criaDocumentoDeAssinatura($sem + ['template' => $comum, 'created_by' => 9]);
        $b = $this->criaDocumentoDeAssinatura($sem + ['template' => $daTiV2, 'created_by' => 5]);
        $contrato = $this->criaDocumentoDeAssinatura($sem + ['template' => $comum]);
        SignatureContract::create(['title' => 'Contrato', 'signature_document_id' => $contrato->id, 'sector_id' => self::SOCIAL]);
        $movido = $this->criaDocumentoDeAssinatura(['template' => $comum, 'sector_id' => self::SOCIAL, 'sector_name' => 'Social']);
        $termo = SignatureMinorTerm::create(['name' => 'Evento', 'signature_template_id' => $daTi->id, 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-02']);

        $migration = require base_path('database/migrations/2026_12_29_110000_add_sector_to_signature_tables.php');
        $migration->up();
        $migration->up();

        $this->assertSame([self::ATENDIMENTO], $comum->fresh()->sectorIds());
        $this->assertSame([self::TI], $daTiV2->fresh()->sectorIds());
        $this->assertSame([self::ATENDIMENTO, 'Atendimento'], [$a->fresh()->sector_id, $a->fresh()->sector_name]);
        $this->assertSame(self::TI, $b->fresh()->sector_id);
        $this->assertNull($contrato->fresh()->sector_id);
        $this->assertSame(self::SOCIAL, $movido->fresh()->sector_id);
        $this->assertSame(self::TI, $termo->fresh()->sector_id);
    }
}
