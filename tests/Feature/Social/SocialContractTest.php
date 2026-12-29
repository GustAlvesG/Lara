<?php

namespace Tests\Feature\Social;

use App\Exceptions\SocialBookingException;
use App\Models\Place;
use App\Models\PlaceGroup;
use App\Models\SignatureAuditEvent;
use App\Models\SignatureDocument;
use App\Models\SignatureTemplate;
use App\Models\Social\SocialBeverage;
use App\Models\Social\SocialBooking;
use App\Services\Signature\SignatureDocumentService;
use App\Services\Signature\SignatureFieldTypes;
use App\Services\Signature\SignatureStateMachine;
use App\Services\Social\SocialBookingService;
use App\Services\Social\SocialContractService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesSignatureSchema;
use Tests\Concerns\CreatesSocialBookingSchema;
use Tests\TestCase;

/**
 * Contrato da reserva social pelo modelo de Assinaturas (01/12/2026):
 * modelo no grupo com exceção no espaço, documento em rascunho preenchido com
 * os dados da reserva, sócio como signatário, edição travada enquanto o
 * documento vive e "contrato ok" sozinho quando todos assinam (o manual
 * continua).
 */
class SocialContractTest extends TestCase
{
    use CreatesSignatureSchema;
    use CreatesSocialBookingSchema;
    use \Tests\Concerns\MocksSignatureUser;

    private const TODAY = '2026-12-01 10:00:00';
    private const EVENT = '2026-12-19';

    private PlaceGroup $group;
    private Place $place;
    private SignatureTemplate $template;
    private int $memberId;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Carbon::setTestNow(self::TODAY);
        $this->createSocialBookingSchema();
        $this->createSignatureSchema();

        $this->template = SignatureTemplate::create([
            'name' => 'Contrato de locação de espaço',
            'body_html' => '<p>[[socio_nome]], CPF [[socio_cpf]], loca [[espaco]] em [[data_evento]] por [[valor_total]] ([[valor_por_extenso]]). Itens: [[itens]].</p>'
                . '[[assinatura:locatario]][[assinatura:clube]]',
            'variables' => [
                ['key' => 'socio_nome', 'label' => 'Nome', 'type' => SignatureFieldTypes::TEXT],
                ['key' => 'socio_cpf', 'label' => 'CPF', 'type' => SignatureFieldTypes::CPF],
                ['key' => 'espaco', 'label' => 'Espaço', 'type' => SignatureFieldTypes::TEXT],
                ['key' => 'data_evento', 'label' => 'Data', 'type' => SignatureFieldTypes::DATE_LONG],
                // Texto recebe o valor já escrito.
                ['key' => 'valor_total', 'label' => 'Valor', 'type' => SignatureFieldTypes::TEXT],
                ['key' => 'itens', 'label' => 'Itens', 'type' => SignatureFieldTypes::TEXTAREA],
                // Não é dado da reserva: fica para o atendente.
                ['key' => 'valor_por_extenso', 'label' => 'Valor por extenso', 'type' => SignatureFieldTypes::TEXT],
            ],
            'parties' => [
                ['key' => 'locatario', 'label' => 'Locatário'],
                ['key' => 'clube', 'label' => 'Clube'],
            ],
            'created_by' => 1,
        ]);
        $this->template->sectors()->sync([1]);

        $this->group = PlaceGroup::create([
            'name' => 'Churrasqueiras',
            'category' => PlaceGroup::CATEGORY_SOCIAL,
            'minimum_antecedence' => 2,
            'maximum_antecedence' => 180,
            'social_contract_template_id' => $this->template->root_id,
        ]);
        $this->group->weekdays()->attach(range(1, 7));

        $this->place = Place::create([
            'name' => 'Churrasqueira da Sauna', 'place_group_id' => $this->group->id, 'status_id' => 1,
            'price' => 800, 'capacity' => 80, 'max_guests' => 20, 'extra_guests' => 5, 'extra_guest_price' => 15,
        ]);

        $this->memberId = DB::table('members')->insertGetId(['cpf' => '39053344705', 'name' => 'Ana Sócia', 'email' => 'ana@teste.local', 'title' => '1001']);
        DB::table('users')->insert(['id' => 9, 'name' => 'Secretaria']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function contracts(): SocialContractService
    {
        return app(SocialContractService::class);
    }

    private function booking(): SocialBooking
    {
        $water = SocialBeverage::create(['name' => 'Água (fardo)', 'unit' => 'fardo', 'price' => 30, 'active' => true]);

        return app(SocialBookingService::class)->request($this->place, $this->memberId, [
            'date' => self::EVENT,
            'event_type' => 'Aniversário',
            'extra_guests' => 2,
            'items' => [['beverage_id' => $water->id, 'quantity' => 3]],
        ]);
    }

    /** Leva o documento até "assinado" pela máquina de estados (a captura em si é testada em Assinaturas). */
    private function signAll(SignatureDocument $document): void
    {
        $states = app(SignatureStateMachine::class);
        $document->forceFill(['status' => SignatureDocument::STATUS_AWAITING_SIGNATURE])->save();
        $states->documentTo($document->fresh(), SignatureDocument::STATUS_SIGNED, SignatureAuditEvent::EVENT_SIGNED);
    }

    public function test_gera_rascunho_preenchido_com_o_socio_na_parte_dele(): void
    {
        $booking = $this->booking();

        $result = $this->contracts()->generate($booking, 9, 'Secretaria');
        $document = $result['document']->fresh('signers');

        $this->assertSame(SignatureDocument::STATUS_DRAFT, $document->status);
        $this->assertSame($document->id, $booking->fresh()->signature_document_id);
        $this->assertStringContainsString('reserva social #' . $booking->id, $document->title);
        $this->assertSame('Secretaria', $document->created_by_name);

        $this->assertSame('Ana Sócia', $document->data['socio_nome']);
        $this->assertSame('39053344705', $document->data['socio_cpf']);
        $this->assertSame('Churrasqueira da Sauna', $document->data['espaco']);
        $this->assertSame(self::EVENT, $document->data['data_evento']);
        // 800 + 2 × 15 + 3 × 30
        $this->assertSame('R$ 920,00', $document->data['valor_total']);
        $this->assertStringContainsString('3× Água (fardo)', $document->data['itens']);
        $this->assertArrayNotHasKey('valor_por_extenso', $document->data);

        $this->assertCount(1, $document->signers);
        $signer = $document->signers->first();
        $this->assertSame('locatario', $signer->party);
        $this->assertSame('39053344705', $signer->cpf);
        $this->assertSame($this->memberId, (int) $signer->member_id);

        // A parte do clube fica para o atendente escolher no rascunho.
        $this->assertNotEmpty(array_filter($result['warnings'], fn ($w) => str_contains($w, '"Clube"')));
    }

    public function test_o_modelo_do_espaco_vence_o_do_grupo(): void
    {
        $outro = $this->criaModeloDeAssinatura(['name' => 'Contrato do salão']);
        $this->place->update(['social_contract_template_id' => $outro->root_id]);

        $this->assertSame($outro->id, $this->contracts()->templateFor($this->place->fresh())->id);
        $this->assertSame('espaço', $this->contracts()->templateSource($this->place->fresh()));

        $this->place->update(['social_contract_template_id' => null]);
        $this->assertSame($this->template->id, $this->contracts()->templateFor($this->place->fresh())->id);
        $this->assertSame('grupo', $this->contracts()->templateSource($this->place->fresh()));
    }

    public function test_usa_a_versao_ativa_do_modelo(): void
    {
        $nova = $this->template->newVersion(['name' => 'Contrato de locação de espaço (rev.)'], 1);

        $document = $this->contracts()->generate($this->booking(), 9)['document'];

        $this->assertSame($nova->id, $document->signature_template_id);
        $this->assertSame(2, $document->template_version);
    }

    public function test_modelo_sem_partes_poe_o_socio_como_unico_signatario(): void
    {
        $simples = $this->criaModeloDeAssinatura(['name' => 'Termo simples']);
        $this->place->update(['social_contract_template_id' => $simples->root_id]);

        $result = $this->contracts()->generate($this->booking(), 9);

        $this->assertSame([], $result['warnings']);
        $this->assertSame(['Ana Sócia'], $result['document']->signers()->pluck('name')->all());
    }

    public function test_recusa_espaco_sem_modelo_socio_sem_cpf_e_documento_em_andamento(): void
    {
        $booking = $this->booking();

        $this->group->update(['social_contract_template_id' => null]);
        $this->assertUnavailable(fn () => $this->contracts()->generate($booking->fresh(), 9));

        $this->group->update(['social_contract_template_id' => $this->template->root_id]);
        DB::table('members')->where('id', $this->memberId)->update(['cpf' => '123']);
        $this->assertUnavailable(fn () => $this->contracts()->generate($booking->fresh(), 9));

        DB::table('members')->where('id', $this->memberId)->update(['cpf' => '39053344705']);
        $this->contracts()->generate($booking->fresh(), 9);
        $this->assertUnavailable(fn () => $this->contracts()->generate($booking->fresh(), 9));
    }

    public function test_documento_cancelado_deixa_gerar_outro(): void
    {
        $booking = $this->booking();
        $primeiro = $this->contracts()->generate($booking, 9)['document'];

        app(SignatureDocumentService::class)->cancel($primeiro, 'dados errados', 9);

        $segundo = $this->contracts()->generate($booking->fresh(), 9)['document'];

        $this->assertNotSame($primeiro->id, $segundo->id);
        $this->assertSame($segundo->id, $booking->fresh()->signature_document_id);
    }

    public function test_documento_vivo_trava_a_edicao_da_pre_reserva(): void
    {
        $booking = $this->booking();
        $this->assertTrue($booking->isEditable());

        $this->contracts()->generate($booking, 9);
        $booking = $booking->fresh();

        $this->assertFalse($booking->isEditable());

        try {
            app(SocialBookingService::class)->updateDetails($booking, ['event_type' => 'Casamento']);
            $this->fail('Esperava contract_closed.');
        } catch (SocialBookingException $e) {
            $this->assertSame(SocialBookingException::CONTRACT_CLOSED, $e->reason);
        }
    }

    public function test_assinado_por_todos_marca_o_contrato_ok_sozinho(): void
    {
        $booking = $this->booking();
        $document = $this->contracts()->generate($booking, 9)['document'];

        $this->signAll($document);

        $booking = $booking->fresh();
        $this->assertTrue($booking->contractOk());
        $this->assertNull($booking->contract_ok_by);
        $this->assertTrue($booking->contractDocumentSigned());

        // Aprovar segue o caminho de sempre.
        $approved = app(SocialBookingService::class)->approve($booking, 0, null, 9);
        $this->assertSame(SocialBooking::STAGE_AWAITING_PAYMENT, $approved->stage);
    }

    public function test_contrato_ok_manual_continua_com_modelo(): void
    {
        $booking = $this->booking();
        $document = $this->contracts()->generate($booking, 9)['document'];

        app(SocialBookingService::class)->markContract($booking->fresh(), 9, 'social-contracts/papel.pdf');
        $okAt = $booking->fresh()->contract_ok_at;

        // Assinado depois, não muda quem marcou nem quando.
        $this->signAll($document);

        $booking = $booking->fresh();
        $this->assertSame(9, (int) $booking->contract_ok_by);
        $this->assertTrue($okAt->equalTo($booking->contract_ok_at));
    }

    public function test_api_diz_em_que_pe_esta_o_documento_de_contrato(): void
    {
        $booking = $this->booking();
        $present = fn () => (fn (SocialBooking $b) => $this->presentContract($b))
            ->call(app(\App\Http\Controllers\Api\SocialBookingApiController::class), $booking->fresh());

        $this->assertSame(['ok' => false, 'status' => null], $present());

        $document = $this->contracts()->generate($booking, 9)['document'];
        $this->assertSame(['ok' => false, 'status' => 'preparing'], $present());

        $document->forceFill(['status' => SignatureDocument::STATUS_AWAITING_SIGNATURE])->save();
        $this->assertSame(['ok' => false, 'status' => 'awaiting_signature'], $present());

        $states = app(SignatureStateMachine::class);
        $states->documentTo($document->fresh(), SignatureDocument::STATUS_SIGNED, SignatureAuditEvent::EVENT_SIGNED);
        $this->assertSame(['ok' => true, 'status' => 'signed'], $present());
    }

    public function test_assinatura_de_outro_documento_nao_mexe_na_reserva(): void
    {
        $booking = $this->booking();
        $outro = $this->criaDocumentoDeAssinatura();

        $this->signAll($outro);

        $this->assertFalse($booking->fresh()->contractOk());
    }

    public function test_escolha_do_modelo_aceita_so_modelo_ativo_e_guarda_a_raiz(): void
    {
        $nova = $this->template->newVersion(['name' => 'v2'], 1);
        $usuario = $this->usuarioComPermissoes();

        $this->assertSame($this->template->root_id, $this->contracts()->normalizeChoice((string) $nova->root_id, $usuario));
        $this->assertNull($this->contracts()->normalizeChoice('', $usuario));

        $avulso = $this->criaModeloDeAssinatura(['single_use' => true]);
        $this->expectException(ValidationException::class);
        $this->contracts()->normalizeChoice($avulso->root_id, $usuario);
    }

    /** Assinaturas por setor (29/12/2026). */
    public function test_modelo_de_outro_setor_nao_e_oferecido_mas_o_atual_continua(): void
    {
        $this->template->sectors()->sync([2]);
        $usuario = $this->usuarioComPermissoes();
        $raiz = $this->template->root_id;

        $this->assertCount(0, $this->contracts()->templateOptions($usuario));
        $this->assertCount(1, $this->contracts()->templateOptions($usuario, [$raiz]));
        $this->assertSame($raiz, $this->contracts()->normalizeChoice($raiz, $usuario, [$raiz]));

        $this->expectException(ValidationException::class);
        $this->contracts()->normalizeChoice($raiz, $usuario);
    }

    public function test_documento_da_reserva_nasce_no_setor_do_modelo(): void
    {
        $gerado = $this->contracts()->generate($this->booking(), 7, 'Atendente', $this->usuarioComPermissoes());

        $this->assertSame(1, $gerado['document']->sector_id);
        $this->assertSame('Atendimento', $gerado['document']->sector_name);
    }

    private function assertUnavailable(callable $action): void
    {
        try {
            $action();
            $this->fail('Esperava contract_unavailable.');
        } catch (SocialBookingException $e) {
            $this->assertSame(SocialBookingException::CONTRACT_UNAVAILABLE, $e->reason, $e->getMessage());
        }
    }
}
