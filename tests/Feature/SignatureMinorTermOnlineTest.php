<?php

namespace Tests\Feature;

use App\Mail\MinorTermEmailCodeMail;
use App\Mail\MinorTermReceiptMail;
use App\Mail\SignatureRemoteLinkMail;
use App\Models\ApiTokens\ApiIntegration;
use App\Models\Member;
use App\Models\SignatureAttachment;
use App\Models\SignatureAuditEvent;
use App\Models\SignatureDocument;
use App\Models\SignatureKioskDevice;
use App\Models\SignatureMinorAuthorization;
use App\Models\SignatureMinorTerm;
use App\Models\SignatureSigner;
use App\Models\SignatureTemplate;
use App\Services\ApiTokens\ApiTokenManager;
use App\Services\Signature\MinorTerms\KioskDeviceService;
use App\Services\Signature\MinorTerms\MinorTermException;
use App\Services\Signature\MinorTerms\MinorTermMemberDirectory;
use App\Services\Signature\MinorTerms\MinorTermOnlineService;
use App\Services\Signature\RemoteSignatureService;
use App\Support\ApiTokens\ApiScopes;
use Database\Seeders\MinorTermTemplateSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesSignatureSchema;
use Tests\Concerns\MocksSignatureUser;
use Tests\TestCase;

/**
 * Termo de Menores fora do tablet (18/12/2026): o link fixo do evento no site
 * (formulário declarado e sócio com login), o termo com acompanhante, a
 * conferência na entrada pelo site e o balcão.
 *
 * O site é simulado chamando a API como o servidor dele faz: token com o
 * escopo `termo-menores` para o termo e o token da assinatura remota para a
 * tela de assinatura. O MultiClubes é simulado no container.
 */
class SignatureMinorTermOnlineTest extends TestCase
{
    use CreatesSignatureSchema;
    use MocksSignatureUser;

    private const REMOTE_TOKEN = 'token-da-assinatura-remota-0123456789';
    private const CPF_MAE = '11144477735';
    private const CPF_MENOR = '39053344705';
    private const CPF_VIZINHO = '74682489070';
    private const CPF_OPERADOR = '52998224725';

    private SignatureMinorTerm $termo;

    private string $tokenTermo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSignatureSchema();
        $this->createPermissionSchema();
        (require database_path('migrations/2026_11_17_100000_create_api_integrations_tables.php'))->up();

        Storage::fake(config('signature.disk'));
        Queue::fake();
        Mail::fake();

        config([
            'signature.remote.site_url' => 'https://site.example.com',
            'signature.remote.api_token' => self::REMOTE_TOKEN,
            'signature.remote.legacy_token_enabled' => true,
            'signature.remote.allowed_ips' => [],
        ]);

        (new MinorTermTemplateSeeder())->run();

        $this->termo = SignatureMinorTerm::create([
            'name' => 'OKTOBERPET 2026',
            'signature_template_id' => SignatureTemplate::where('name', MinorTermTemplateSeeder::NAME)->value('id'),
            'companion_template_id' => SignatureTemplate::where('name', MinorTermTemplateSeeder::COMPANION_NAME)->value('id'),
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(2)->toDateString(),
            'online_enabled' => true,
            'online_code' => 'evento2026x',
        ]);

        $integracao = ApiIntegration::create(['name' => 'Site', 'system' => 'nextjs', 'active' => true]);
        $this->tokenTermo = app(ApiTokenManager::class)->generate($integracao, 'produção', [ApiScopes::TERMO_MENORES], null)['plain'];

        $this->app->instance(MinorTermMemberDirectory::class, new class extends MinorTermMemberDirectory {
            public function __construct()
            {
            }

            public function title(string $code): ?array
            {
                if ($code !== '777') {
                    return null;
                }

                $p = fn(int $id, string $nome, Carbon $nasc, ?int $par, string $sexo, string $cpf, ?string $email = null) => [
                    'id' => $id, 'name' => $nome, 'birth_date' => $nasc, 'cpf' => $cpf, 'rg' => null,
                    'email' => $email, 'titular' => $id === 10, 'parentage' => $par, 'sex' => $sexo,
                ];

                return [
                    'code' => '777',
                    'address' => 'Rua A, 1 - Volta Redonda/RJ',
                    'people' => [
                        $p(10, 'Carla Mendes Rocha', now()->subYears(38), null, 'F', SignatureMinorTermOnlineTest::CPF_TITULAR, 'carla@example.com'),
                        $p(11, 'Bia Mendes Rocha', now()->subYears(9), 276, 'F', ''),
                        $p(12, 'Rafa Mendes Rocha', now()->subYears(25), 268, 'M', '74682489070'),
                    ],
                ];
            }
        });
    }

    public const CPF_TITULAR = '86288366757';

    /* ---------------------------------------------------------------- */

    /** O servidor do site, na API do termo. */
    private function site(array $extra = []): self
    {
        return $this->withHeaders(array_merge([
            'Authorization' => 'Bearer ' . $this->tokenTermo,
            'X-Signer-Ip' => '177.10.20.30',
            'X-Signer-User-Agent' => 'Celular',
        ], $extra));
    }

    /** O servidor do site, na API da assinatura remota. */
    private function assinaturaRemota(?string $sessao = null): self
    {
        $headers = ['Authorization' => 'Bearer ' . self::REMOTE_TOKEN, 'X-Signer-Ip' => '177.10.20.30'];

        if ($sessao !== null) {
            $headers['X-Signature-Session'] = $sessao;
        }

        return $this->withHeaders($headers);
    }

    /** Pede o código, tira do e-mail. @return array{0: string, 1: string} verificação e código */
    private function codigoDoEmail(string $email = 'mae@example.com'): array
    {
        $verificacao = $this->site()
            ->postJson(route('api.termo-menores.code', 'evento2026x'), ['email' => $email])
            ->assertOk()
            ->json('verification');

        preg_match('/\b(\d{6})\b/', Mail::sent(MinorTermEmailCodeMail::class)->last()->render(), $m);

        return [$verificacao, $m[1]];
    }

    /** @return array<string, mixed> */
    private function declarado(string $verificacao, ?string $codigo, array $extra = []): array
    {
        return array_replace_recursive([
            'verification' => $verificacao,
            'code' => $codigo,
            'kind' => 'responsavel',
            'responsible' => [
                'name' => 'Paula Andrade Lima',
                'cpf' => '111.444.777-35',
                'relationship' => 'mae',
                'address' => 'Rua B, 2',
            ],
            'minor' => [
                'name' => 'Theo Andrade Lima',
                'birth_date' => now()->subYears(13)->toDateString(),
                'cpf' => self::CPF_MENOR,
            ],
        ], $extra);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    /** @return array<string, mixed> */
    private function assinatura(): array
    {
        $pontos = [];

        for ($i = 0; $i < 60; $i++) {
            $pontos[] = ['x' => $i, 'y' => $i % 20, 't' => $i * 12];
        }

        return [
            'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            'strokes' => [['points' => $pontos]],
            'photo' => 'data:image/jpeg;base64,' . base64_encode("\xFF\xD8\xFF\xE0" . str_repeat("\x00", 128)),
            'photo_consent' => true,
            'accepted' => true,
            'read_seconds' => 40,
            'scrolled_to_end' => true,
        ];
    }

    /** Abre a assinatura remota pelo token e confere o CPF. Devolve a sessão. */
    private function abreEConfere(string $signToken, string $cpf): string
    {
        $sessao = $this->assinaturaRemota()
            ->postJson(route('api.assinatura-remota.open'), ['token' => $signToken])
            ->assertOk()
            ->json('session_token');

        $this->assinaturaRemota($sessao)->postJson(route('api.assinatura-remota.identity'), ['cpf' => $cpf])->assertOk();

        return $sessao;
    }

    /** Pareia um aparelho da entrada pela API e identifica o operador. Devolve o segredo. */
    private function entrada(): string
    {
        $pareamento = app(KioskDeviceService::class)->startPairing('Portão', 1, 'Atendente', SignatureKioskDevice::KIND_ENTRY);

        $this->assertStringStartsWith('https://site.example.com/termo-menores/entrada/parear#', $pareamento['payload']);

        $segredo = $this->site()
            ->postJson(route('api.termo-menores.entry.pair'), ['payload' => $pareamento['payload']])
            ->assertOk()
            ->json('device_token');

        $this->site(['X-Entry-Device' => $segredo])
            ->postJson(route('api.termo-menores.entry.operator'), ['name' => 'Rita Portaria Souza', 'cpf' => self::CPF_OPERADOR])
            ->assertOk();

        return $segredo;
    }

    /* ---------------------------------------------------------------- */

    public function test_api_pede_o_token_com_o_escopo_do_termo(): void
    {
        $this->getJson(route('api.termo-menores.show', 'evento2026x'))->assertStatus(401);

        $integracao = ApiIntegration::create(['name' => 'Outro', 'system' => 'nextjs', 'active' => true]);
        $doSite = app(ApiTokenManager::class)->generate($integracao, 'site', [ApiScopes::SITE], null)['plain'];

        $this->withHeaders(['Authorization' => 'Bearer ' . $doSite])
            ->getJson(route('api.termo-menores.show', 'evento2026x'))
            ->assertStatus(403);

        $this->site()->getJson(route('api.termo-menores.show', 'evento2026x'))
            ->assertOk()
            ->assertJsonPath('event.name', 'OKTOBERPET 2026')
            ->assertJsonPath('open', true)
            ->assertJsonPath('companion_available', true);
    }

    public function test_link_desligado_nao_existe_e_antes_da_abertura_diz_quando_abre(): void
    {
        $this->site()->getJson(route('api.termo-menores.show', 'naoexiste1'))->assertStatus(404)->assertJsonPath('reason', 'not_found');

        $this->termo->update(['online_opens_on' => now()->addDay()->toDateString()]);

        $this->site()->getJson(route('api.termo-menores.show', 'evento2026x'))->assertOk()->assertJsonPath('open', false);
        $this->site()->postJson(route('api.termo-menores.code', 'evento2026x'), ['email' => 'mae@example.com'])
            ->assertStatus(409)
            ->assertJsonFragment(['error' => 'O termo deste evento abre no site em ' . now()->addDay()->format('d/m/Y') . '.']);

        $this->termo->update(['online_opens_on' => null, 'online_enabled' => false]);
        $this->site()->getJson(route('api.termo-menores.show', 'evento2026x'))->assertStatus(404);
    }

    public function test_codigo_errado_nao_gera_termo_e_cinco_erros_pedem_outro_codigo(): void
    {
        [$verificacao] = $this->codigoDoEmail();

        for ($i = 1; $i <= 4; $i++) {
            $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, '000000'))
                ->assertStatus(422);
        }

        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, '000000'))
            ->assertStatus(429);

        $this->assertSame(0, SignatureMinorAuthorization::count());
    }

    public function test_declarado_pede_os_documentos_antes_de_assinar_e_manda_o_comprovante(): void
    {
        [$verificacao, $codigo] = $this->codigoDoEmail();

        $resposta = $this->site()
            ->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, $codigo))
            ->assertStatus(201)
            ->assertJsonPath('kind', 'responsavel')
            ->assertJsonPath('attachments_required', ['Documento do pai ou da mãe (com foto)', 'Documento do menor (com a filiação)']);

        $autorizacao = SignatureMinorAuthorization::sole();
        $this->assertSame(SignatureMinorAuthorization::ORIGIN_SITE_DECLARED, $autorizacao->origin);
        $this->assertSame('mae', $autorizacao->responsible_relationship);
        $this->assertSame('cpf:' . self::CPF_MENOR, $autorizacao->minor_key);
        $this->assertSame('mae@example.com', $autorizacao->responsible_email);
        $this->assertNull($autorizacao->minor_member_id);
        $this->assertSame(8, strlen($autorizacao->receipt_code));
        $this->assertSame('mãe', $autorizacao->document->data['parentesco_responsavel']);

        // O link também vai por e-mail, para retomar.
        Mail::assertSent(SignatureRemoteLinkMail::class, fn($m) => $m->hasTo('mae@example.com'));

        $sessao = $this->abreEConfere($resposta->json('sign_token'), self::CPF_MAE);

        // Sem os documentos, não assina.
        $this->assinaturaRemota($sessao)->postJson(route('api.assinatura-remota.sign'), $this->assinatura())
            ->assertStatus(409)
            ->assertJsonPath('reason', 'attachments_missing');

        foreach ([SignatureMinorAuthorization::ATTACHMENT_RESPONSIBLE, SignatureMinorAuthorization::ATTACHMENT_MINOR] as $item) {
            $this->assinaturaRemota($sessao)
                ->post(route('api.assinatura-remota.attachments.store'), ['key' => $item, 'file' => $this->pdf()])
                ->assertStatus(201);
        }

        $this->assinaturaRemota($sessao)->postJson(route('api.assinatura-remota.sign'), $this->assinatura())->assertOk();

        $autorizacao->refresh();
        $this->assertTrue($autorizacao->isAuthorized());
        $this->assertNotNull($autorizacao->receipt_sent_at);

        Mail::assertSent(MinorTermReceiptMail::class, function ($mail) use ($autorizacao) {
            $html = $mail->render();

            return $mail->hasTo('mae@example.com')
                && str_contains($html, $autorizacao->receipt_code)
                && str_contains($html, 'QR Code do comprovante')
                && !str_contains($html, self::CPF_MAE);
        });

        $this->assertSame(1, SignatureAuditEvent::where('event', SignatureAuditEvent::EVENT_MINOR_TERM_ISSUED)->count());
    }

    public function test_menor_ja_autorizado_nao_ganha_outro_termo_e_o_segundo_filho_nao_pede_codigo_de_novo(): void
    {
        [$verificacao, $codigo] = $this->codigoDoEmail();

        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, $codigo))
            ->assertStatus(201);

        SignatureMinorAuthorization::sole()->document->forceFill(['status' => SignatureDocument::STATUS_SIGNED])->save();

        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, null))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'conflict');

        // Outro filho, mesma conferência de e-mail: sem código.
        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, null, [
            'minor' => ['name' => 'Lia Andrade Lima', 'cpf' => null, 'birth_date' => now()->subYears(6)->toDateString()],
        ]))->assertStatus(201);

        $this->assertSame(2, SignatureMinorAuthorization::count());
        $this->assertStringStartsWith('nb:', SignatureMinorAuthorization::latest('id')->first()->minor_key);
    }

    public function test_declarado_recusa_maior_de_idade_e_acompanhante_que_e_o_proprio_pai(): void
    {
        [$verificacao, $codigo] = $this->codigoDoEmail();

        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, $codigo, [
            'minor' => ['birth_date' => now()->subYears(18)->toDateString()],
        ]))->assertStatus(422)->assertJsonPath('reason', 'invalid');

        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, $codigo, [
            'kind' => 'acompanhante',
            'companion' => ['name' => 'Paula Andrade Lima', 'cpf' => self::CPF_MAE],
        ]))->assertStatus(422);

        $this->assertSame(0, SignatureMinorAuthorization::count());
    }

    public function test_acompanhante_assina_na_entrada_com_o_documento_dele_e_a_entrada_confere(): void
    {
        [$verificacao, $codigo] = $this->codigoDoEmail();

        $resposta = $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, $codigo, [
            'kind' => 'acompanhante',
            'companion' => ['name' => 'Vizinho Bom de Paz', 'cpf' => '746.824.890-70'],
        ]))->assertStatus(201)->assertJsonPath('companion_signs_at_entry', true);

        $autorizacao = SignatureMinorAuthorization::sole();
        $this->assertTrue($autorizacao->isCompanion());
        $this->assertCount(2, $autorizacao->document->signers);
        $this->assertSame('Vizinho Bom de Paz', $autorizacao->document->data['nome_acompanhante']);

        // O pai/mãe assina pelo site, com os documentos.
        $sessao = $this->abreEConfere($resposta->json('sign_token'), self::CPF_MAE);
        foreach ([SignatureMinorAuthorization::ATTACHMENT_RESPONSIBLE, SignatureMinorAuthorization::ATTACHMENT_MINOR] as $item) {
            $this->assinaturaRemota($sessao)->post(route('api.assinatura-remota.attachments.store'), ['key' => $item, 'file' => $this->pdf()])->assertStatus(201);
        }
        $this->assinaturaRemota($sessao)->postJson(route('api.assinatura-remota.sign'), $this->assinatura())->assertOk();

        $autorizacao->refresh();
        $this->assertFalse($autorizacao->isAuthorized());
        Mail::assertSent(MinorTermReceiptMail::class, fn($m) => str_contains($m->render(), 'Falta a assinatura do acompanhante'));

        // A entrada.
        $aparelho = $this->entrada();
        $entrada = fn() => $this->site(['X-Entry-Device' => $aparelho]);

        $entrada()->getJson(route('api.termo-menores.entry.search', ['q' => 'LARA-TM:' . $autorizacao->receipt_code]))
            ->assertOk()
            ->assertJsonPath('results.0.minor_name', 'Theo Andrade Lima')
            ->assertJsonPath('results.0.authorized', false);

        $entrada()->getJson(route('api.termo-menores.entry.search', ['q' => 'vizinho']))
            ->assertOk()
            ->assertJsonCount(1, 'results');

        $cartao = $entrada()->getJson(route('api.termo-menores.entry.show', $autorizacao->receipt_code))
            ->assertOk()
            ->assertJsonPath('origin', SignatureMinorAuthorization::ORIGIN_SITE_DECLARED)
            ->assertJsonPath('responsible.relationship', 'Mãe')
            ->assertJsonPath('responsible.has_photo', true)
            ->assertJsonPath('can_check', false)
            ->assertJsonPath('can_collect_companion', true)
            ->assertJsonCount(2, 'attachments')
            ->assertJsonPath('attachments.0.page', 1)
            ->assertJsonPath('attachments.1.page', 2)
            ->assertDontSee(self::CPF_MAE)
            ->json();

        // Cada anexo e a foto saem sem cache.
        $entrada()->get(route('api.termo-menores.entry.attachment', [$autorizacao->receipt_code, $cartao['attachments'][0]['id']]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $entrada()->get(route('api.termo-menores.entry.photo', [$autorizacao->receipt_code, 'responsavel']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');

        // Ainda não autorizado: não confere.
        $entrada()->postJson(route('api.termo-menores.entry.check', $autorizacao->receipt_code))->assertStatus(409);

        // Abre a assinatura do acompanhante, que pede o documento dele.
        $token = $entrada()->postJson(route('api.termo-menores.entry.companion', $autorizacao->receipt_code))
            ->assertStatus(201)
            ->json('sign_token');

        $this->assertContains(
            SignatureMinorAuthorization::ATTACHMENT_COMPANION,
            array_column($autorizacao->document->fresh()->attachmentRequirements(), 'key'),
        );

        $sessaoAcompanhante = $this->abreEConfere($token, self::CPF_VIZINHO);

        $this->assinaturaRemota($sessaoAcompanhante)->postJson(route('api.assinatura-remota.sign'), $this->assinatura())
            ->assertStatus(409)
            ->assertJsonPath('reason', 'attachments_missing');

        // Foto do documento tirada na hora.
        $this->assinaturaRemota($sessaoAcompanhante)->post(route('api.assinatura-remota.attachments.store'), [
            'key' => SignatureMinorAuthorization::ATTACHMENT_COMPANION,
            'file' => UploadedFile::fake()->image('doc.jpg', 400, 300),
        ])->assertStatus(201);

        $this->assinaturaRemota($sessaoAcompanhante)->postJson(route('api.assinatura-remota.sign'), $this->assinatura())->assertOk();

        $this->assertTrue($autorizacao->fresh()->isAuthorized());

        // Agora confere, com o operador identificado.
        $entrada()->postJson(route('api.termo-menores.entry.check', $autorizacao->receipt_code))
            ->assertOk()
            ->assertJsonPath('checked', true)
            ->assertJsonPath('check.by', 'Rita Portaria Souza')
            ->assertJsonCount(3, 'attachments');

        $autorizacao->refresh();
        $this->assertSame(self::CPF_OPERADOR, $autorizacao->checked_by_cpf);
        $evento = SignatureAuditEvent::where('event', SignatureAuditEvent::EVENT_MINOR_ENTRY_CHECKED)->sole();
        $this->assertSame('Rita Portaria Souza', $evento->payload['conferido_por']);
        $this->assertStringNotContainsString(self::CPF_OPERADOR, json_encode($evento->payload));
    }

    public function test_trocar_o_acompanhante_cancela_o_termo_que_nao_foi_assinado(): void
    {
        [$verificacao, $codigo] = $this->codigoDoEmail();
        $comAcompanhante = fn(string $nome, string $cpf) => $this->declarado($verificacao, $codigo, [
            'kind' => 'acompanhante',
            'companion' => ['name' => $nome, 'cpf' => $cpf],
        ]);

        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $comAcompanhante('Vizinho Bom de Paz', self::CPF_VIZINHO))->assertStatus(201);
        $primeiro = SignatureMinorAuthorization::sole();

        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $comAcompanhante('Amiga da Familia', self::CPF_OPERADOR))->assertStatus(201);

        $this->assertSame(SignatureDocument::STATUS_CANCELED, $primeiro->document->fresh()->status);
        $this->assertSame('Amiga da Familia', SignatureMinorAuthorization::latest('id')->first()->companion_name);
    }

    public function test_aparelho_da_entrada_e_tablet_nao_valem_um_pelo_outro(): void
    {
        $this->site(['X-Entry-Device' => 'qualquer-coisa'])->getJson(route('api.termo-menores.entry.state'))
            ->assertStatus(401)
            ->assertJsonPath('reason', 'device_unpaired');

        // QR do tablet não pareia a entrada.
        $doTablet = app(KioskDeviceService::class)->startPairing('Tablet', 1, 'Atendente');
        $this->site()->postJson(route('api.termo-menores.entry.pair'), ['payload' => $doTablet['payload']])->assertStatus(422);

        // Pareada pelo código digitado; o segredo da entrada não abre o tablet.
        $daEntrada = app(KioskDeviceService::class)->startPairing(null, 1, 'Atendente', SignatureKioskDevice::KIND_ENTRY);
        $segredo = $this->site()->postJson(route('api.termo-menores.entry.pair'), ['code' => $daEntrada['manual_code']])
            ->assertOk()
            ->json('device_token');

        $this->assertNull(app(KioskDeviceService::class)->fromCookie($segredo));
        $this->site(['X-Entry-Device' => $segredo])->getJson(route('api.termo-menores.entry.state'))
            ->assertOk()
            ->assertJsonPath('operator', null)
            ->assertJsonPath('event.name', 'OKTOBERPET 2026');

        // Sem operador identificado, não confere nem abre assinatura.
        [$verificacao, $codigo] = $this->codigoDoEmail();
        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, $codigo))->assertStatus(201);

        $this->site(['X-Entry-Device' => $segredo])
            ->postJson(route('api.termo-menores.entry.check', SignatureMinorAuthorization::sole()->receipt_code))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'operator_required');
    }

    public function test_socio_com_login_so_o_pai_ou_a_mae_e_so_os_filhos_menores(): void
    {
        $servico = app(MinorTermOnlineService::class);
        $titular = new Member(['title' => '777', 'cpf' => self::CPF_TITULAR]);

        $contexto = $servico->memberContext($this->termo, $titular);
        $this->assertSame('Carla Mendes Rocha', $contexto['responsible']['name']);
        $this->assertSame('mae', $contexto['responsible']['relationship']);
        $this->assertSame(['Bia Mendes Rocha'], array_column($contexto['minors'], 'name'));

        // O filho adulto do título não entra pelo login.
        try {
            $servico->memberContext($this->termo, new Member(['title' => '777', 'cpf' => '74682489070']));
            $this->fail('Filho adulto não deveria entrar pelo login do sócio.');
        } catch (MinorTermException $e) {
            $this->assertSame(403, $e->status);
        }

        $resultado = $servico->memberIssue($this->termo, $titular, ['minor_id' => 11, 'relationship' => 'mae', 'kind' => 'responsavel']);

        $autorizacao = SignatureMinorAuthorization::sole();
        $this->assertSame(SignatureMinorAuthorization::ORIGIN_SITE_MEMBER, $autorizacao->origin);
        $this->assertSame('mc:11', $autorizacao->minor_key);
        $this->assertSame('777', $autorizacao->title_code);
        $this->assertSame([], $resultado['attachments_required']);
        $this->assertSame([], $autorizacao->document->attachmentRequirements());
        $this->assertNotEmpty($resultado['sign_token']);

        // Pelo HTTP, sem o login do site, nada.
        $this->site()->getJson(route('api.termo-menores.member', 'evento2026x'))->assertStatus(400);
    }

    public function test_painel_nao_manda_link_de_termo_de_menores(): void
    {
        [$verificacao, $codigo] = $this->codigoDoEmail();
        $this->site()->postJson(route('api.termo-menores.declared', 'evento2026x'), $this->declarado($verificacao, $codigo))->assertStatus(201);

        $signatario = SignatureMinorAuthorization::sole()->responsibleSigner();

        $this->assertStringContainsString('não é enviado por link pelo painel', app(RemoteSignatureService::class)->blockReason($signatario));
    }

    public function test_balcao_exige_a_conferencia_dos_originais_e_gera_o_termo(): void
    {
        $atendente = $this->usuarioComPermissoes(['assinatura.termo-menores.emitir']);

        $dados = [
            'signature_minor_term_id' => $this->termo->id,
            'kind' => 'responsavel',
            'responsible_name' => 'Joana Prado Alves',
            'responsible_cpf' => self::CPF_MAE,
            'responsible_email' => 'joana@example.com',
            'responsible_relationship' => 'mae',
            'minor_name' => 'Davi Prado Alves',
            'minor_birth_date' => now()->subYears(10)->toDateString(),
        ];

        $this->actingAs($atendente)->get(route('minor-terms.counter'))->assertOk()->assertSee('Conferi os documentos originais');

        $this->actingAs($atendente)->post(route('minor-terms.counter.issue'), $dados)->assertSessionHasErrors('originals_checked');
        $this->assertSame(0, SignatureMinorAuthorization::count());

        $this->actingAs($atendente)->post(route('minor-terms.counter.issue'), $dados + ['originals_checked' => '1'])
            ->assertRedirect(route('minor-terms.counter'))
            ->assertSessionHas('success');

        $autorizacao = SignatureMinorAuthorization::sole();
        $this->assertSame(SignatureMinorAuthorization::ORIGIN_COUNTER, $autorizacao->origin);
        $this->assertSame('Atendente de Teste', $autorizacao->issued_by_name);
        $this->assertSame(SignatureDocument::STATUS_AWAITING_SIGNATURE, $autorizacao->document->status);

        $evento = SignatureAuditEvent::where('event', SignatureAuditEvent::EVENT_MINOR_TERM_ISSUED)->sole();
        $this->assertSame('Atendente de Teste', $evento->payload['documentos_originais_conferidos_por']);

        // O pai/mãe assinou (no tablet do balcão): o comprovante vai por e-mail.
        app(\App\Services\Signature\SignatureStateMachine::class)->signerTo(
            $autorizacao->responsibleSigner(),
            SignatureSigner::STATUS_SIGNED,
            SignatureAuditEvent::EVENT_SIGNED,
            ['signed_at' => now()],
        );
        Mail::assertSent(MinorTermReceiptMail::class, fn($m) => $m->hasTo('joana@example.com'));
    }

    public function test_tela_da_entrada_gera_o_qr_do_site_e_nao_mistura_com_os_tablets(): void
    {
        $usuario = $this->usuarioComPermissoes(['assinatura.termo-menores.entrada', 'assinatura.termo-menores.parear']);

        $this->actingAs($usuario)->get(route('minor-terms.entry-devices'))
            ->assertOk()
            ->assertSee('https://site.example.com/termo-menores/entrada');

        $resposta = $this->actingAs($usuario)->postJson(route('minor-terms.entry-devices.pair'), ['name' => 'Portão 2'])
            ->assertOk()
            ->json();

        $this->assertMatchesRegularExpression('/^[2-9A-Z]{8}$/', $resposta['manual_code']);
        $this->assertSame(SignatureKioskDevice::KIND_ENTRY, SignatureKioskDevice::findOrFail($resposta['device'])->kind);

        $this->site()->postJson(route('api.termo-menores.entry.pair'), ['code' => $resposta['manual_code']])->assertOk();

        $this->actingAs($usuario)->get(route('minor-terms.entry-devices'))->assertOk()->assertSee('Portão 2');
        $this->actingAs($usuario)->get(route('minor-terms.devices'))->assertOk()->assertDontSee('Portão 2');

        // O despareamento da entrada não passa pela rota do tablet.
        $this->actingAs($usuario)->delete(route('minor-terms.devices.revoke', $resposta['device']))->assertNotFound();
        $this->actingAs($usuario)->delete(route('minor-terms.entry-devices.revoke', $resposta['device']))->assertRedirect();
        $this->assertNotNull(SignatureKioskDevice::findOrFail($resposta['device'])->revoked_at);
    }

    public function test_cadastro_do_termo_liga_o_link_do_site_e_confere_o_modelo_com_acompanhante(): void
    {
        $gestor = $this->usuarioComPermissoes(['assinatura.termo-menores.gerenciar']);
        $comum = SignatureTemplate::where('name', MinorTermTemplateSeeder::NAME)->value('id');
        SignatureTemplate::find($comum)->sectors()->sync([1]);

        // O modelo comum não serve como modelo com acompanhante (falta [[nome_acompanhante]]).
        $this->actingAs($gestor)->post(route('minor-terms.store'), [
            'name' => 'Festa Junina',
            'signature_template_id' => $comum,
            'companion_template_id' => $comum,
            'starts_on' => now()->addDays(10)->toDateString(),
            'ends_on' => now()->addDays(11)->toDateString(),
        ])->assertSessionHasErrors('companion_template_id');

        $this->actingAs($gestor)->post(route('minor-terms.store'), [
            'name' => 'Festa Junina',
            'signature_template_id' => $comum,
            'starts_on' => now()->addDays(10)->toDateString(),
            'ends_on' => now()->addDays(11)->toDateString(),
            'online_enabled' => '1',
            'online_opens_on' => now()->addDays(3)->toDateString(),
        ])->assertRedirect(route('minor-terms.terms'));

        $novo = SignatureMinorTerm::where('name', 'Festa Junina')->sole();
        $this->assertTrue($novo->online_enabled);
        $this->assertMatchesRegularExpression('/^[a-z2-9]{10}$/', $novo->online_code);
        $this->assertSame('https://site.example.com/termo-menores/' . $novo->online_code, $novo->onlineUrl());
        $this->assertFalse($novo->isOpenOnline());
        $this->assertTrue($novo->isOpenOnline(now()->addDays(3)));

        $this->actingAs($gestor)->get(route('minor-terms.edit', $novo))->assertOk()->assertSee($novo->onlineUrl());
    }
}
