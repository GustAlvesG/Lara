<?php

namespace Tests\Feature\Sso;

use App\Models\ApiTokens\ApiIntegration;
use App\Models\Sso\SsoSession;
use App\Models\User;
use App\Services\ApiTokens\ApiTokenManager;
use App\Services\Sso\SsoBroker;
use App\Support\ApiTokens\ApiScopes;
use App\View\Navigation;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\MigratesAccessSchema;
use Tests\Concerns\SharesSqliteWithUserConnection;
use Tests\TestCase;

/**
 * Login integrado com a Plataforma (Django), 28/12/2026: o /sso/entrar
 * entrega um código de uso único, a Plataforma troca pelo `sid` e pela pessoa
 * (setores e permissões), confere o `sid` de tempos em tempos e ele morre
 * quando a pessoa sai do Lara — e sair da Plataforma pelo /sso/sair encerra o
 * Lara. Ver docs/funcionalidades/sso-plataforma.md.
 */
class SsoPlatformTest extends TestCase
{
    use MigratesAccessSchema;
    use SharesSqliteWithUserConnection;

    private const CALLBACK = 'https://plataforma.teste/sso/callback';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateAccessSchema();
        $this->shareSqliteWithUserConnection();

        (require database_path('migrations/2026_11_17_100000_create_api_integrations_tables.php'))->up();
        (require database_path('migrations/2026_12_28_120000_create_sso_sessions_table.php'))->up();

        config([
            'sso.callback_url' => self::CALLBACK,
            'sso.backchannel_logout_url' => null,
            'sso.post_logout_url' => null,
            'sso.code_ttl_seconds' => 60,
            'api_tokens.legacy_enabled' => false,
        ]);

        $integration = ApiIntegration::create(['name' => 'Plataforma', 'system' => 'sso', 'active' => true]);
        $this->token = app(ApiTokenManager::class)->generate($integration, 'produção', [ApiScopes::SSO], null)['plain'];
    }

    private function api(): static
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $this->token]);
    }

    /** Entra pelo Lara e devolve o código que foi para a Plataforma. */
    private function enter(User $user, array $query = []): string
    {
        $response = $this->actingAs($user)->get(route('sso.enter', $query));
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK . '?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);

        return $params['code'];
    }

    public function test_entrar_leva_a_plataforma_com_codigo_e_o_state_de_volta(): void
    {
        $user = $this->makeUser('Ana');

        $response = $this->actingAs($user)->get(route('sso.enter', ['state' => 'abc-123']));

        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame(64, strlen($params['code']));
        $this->assertSame('abc-123', $params['state']);

        // O código só existe como hash.
        $row = DB::table('sso_sessions')->first();
        $this->assertSame(hash('sha256', $params['code']), $row->code_hash);
        $this->assertNotSame($params['code'], $row->code_hash);
    }

    public function test_quem_nao_esta_logado_vai_para_o_login_do_lara(): void
    {
        $this->get(route('sso.enter'))->assertRedirect(route('login'));
    }

    public function test_sem_configuracao_o_sso_fica_desligado(): void
    {
        config(['sso.callback_url' => null]);

        $this->actingAs($this->makeUser('Ana'))->get(route('sso.enter'))->assertNotFound();
    }

    public function test_usuario_inativo_nao_entra(): void
    {
        $this->actingAs($this->makeUser('Suspenso', ['status_id' => 2]))->get(route('sso.enter'))->assertForbidden();
    }

    public function test_troca_devolve_sid_setores_e_permissoes_e_o_codigo_vale_uma_vez(): void
    {
        $user = $this->makeUser('Recepção', ['matricula' => '123', 'status_id' => 1]);
        $this->joinSector($user, 'Atendimento', 'coordinator');
        $code = $this->enter($user);

        $response = $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->assertOk();

        $this->assertSame(48, strlen($response->json('sid')));
        $this->assertSame('123', $response->json('user.matricula'));
        $this->assertSame('Atendimento', $response->json('user.sectors.0.name'));
        $this->assertSame('coordinator', $response->json('user.sectors.0.role'));
        $this->assertFalse($response->json('user.full_access'));
        $this->assertContains('siv.busca', $response->json('user.permissions'));
        $this->assertArrayNotHasKey('password', $response->json('user'));
        $this->assertArrayNotHasKey('cpf', $response->json('user'));

        $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->assertStatus(422);
    }

    public function test_codigo_vencido_nao_troca(): void
    {
        Carbon::setTestNow('2026-12-28 10:00:00');
        $code = $this->enter($this->makeUser('Ana'));

        Carbon::setTestNow('2026-12-28 10:01:01');
        $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->assertStatus(422);
    }

    public function test_sem_token_da_integracao_nao_troca(): void
    {
        $code = $this->enter($this->makeUser('Ana'));

        $this->postJson(route('api.sso.exchange'), ['code' => $code])->assertUnauthorized();
        $this->withHeaders(['Authorization' => 'Bearer outro'])->postJson(route('api.sso.exchange'), ['code' => $code])->assertUnauthorized();
    }

    public function test_conferencia_traz_a_pessoa_atualizada_e_morre_com_o_usuario_desativado(): void
    {
        $user = $this->makeUser('Ana');
        $sid = $this->api()->postJson(route('api.sso.exchange'), ['code' => $this->enter($user)])->json('sid');

        $this->api()->getJson(route('api.sso.session', $sid))->assertOk()->assertJson(['active' => true]);

        // Entrou num setor depois: a conferência já traz.
        $this->joinSector($user, 'Atendimento');
        $this->api()->getJson(route('api.sso.session', $sid))->assertJsonPath('user.sectors.0.name', 'Atendimento');

        DB::table('users')->where('id', $user->id)->update(['status_id' => 2]);
        $this->api()->getJson(route('api.sso.session', $sid))
            ->assertJson(['active' => false, 'reason' => SsoBroker::REVOKED_USER_INACTIVE]);
    }

    public function test_sid_desconhecido_nao_vale(): void
    {
        $this->api()->getJson(route('api.sso.session', 'nao-existe'))->assertOk()->assertJson(['active' => false]);
    }

    public function test_com_sessao_em_banco_o_sid_morre_quando_a_sessao_do_lara_vence(): void
    {
        $user = $this->makeUser('Ana');
        $laraSession = Str::random(40);
        $code = app(SsoBroker::class)->issue($user, $laraSession)['code'];

        config(['session.driver' => 'database', 'session.lifetime' => 120]);
        DB::table('sessions')->insert([
            'id' => $laraSession, 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null,
            'payload' => '', 'last_activity' => now()->getTimestamp(),
        ]);

        $sid = $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->assertOk()->json('sid');
        $this->api()->getJson(route('api.sso.session', $sid))->assertJson(['active' => true]);

        DB::table('sessions')->where('id', $laraSession)->update(['last_activity' => now()->subMinutes(121)->getTimestamp()]);
        $this->api()->getJson(route('api.sso.session', $sid))
            ->assertJson(['active' => false, 'reason' => SsoBroker::REVOKED_SESSION_ENDED]);
    }

    public function test_conferencia_viva_renova_a_sessao_do_lara(): void
    {
        $user = $this->makeUser('Ana');
        $laraSession = Str::random(40);
        $code = app(SsoBroker::class)->issue($user, $laraSession)['code'];

        config(['session.driver' => 'database', 'session.lifetime' => 120]);
        DB::table('sessions')->insert([
            'id' => $laraSession, 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null,
            'payload' => 'intocado', 'last_activity' => now()->getTimestamp(),
        ]);
        $sid = $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->assertOk()->json('sid');

        // 100 min sem abrir o Lara, mas usando a Plataforma: a conferência renova.
        DB::table('sessions')->where('id', $laraSession)->update(['last_activity' => now()->subMinutes(100)->getTimestamp()]);
        $this->api()->getJson(route('api.sso.session', $sid))->assertJson(['active' => true]);

        $row = DB::table('sessions')->where('id', $laraSession)->first();
        $this->assertGreaterThanOrEqual(now()->subMinute()->getTimestamp(), (int) $row->last_activity);
        $this->assertSame('intocado', $row->payload);

        // Sessão já vencida não ressuscita.
        DB::table('sessions')->where('id', $laraSession)->update(['last_activity' => now()->subMinutes(121)->getTimestamp()]);
        $this->api()->getJson(route('api.sso.session', $sid))
            ->assertJson(['active' => false, 'reason' => SsoBroker::REVOKED_SESSION_ENDED]);
        $this->assertLessThan(now()->subMinutes(120)->getTimestamp(), (int) DB::table('sessions')->where('id', $laraSession)->value('last_activity'));
    }

    public function test_sem_a_renovacao_a_conferencia_nao_mexe_na_sessao_do_lara(): void
    {
        $user = $this->makeUser('Ana');
        $laraSession = Str::random(40);
        $code = app(SsoBroker::class)->issue($user, $laraSession)['code'];

        config(['session.driver' => 'database', 'session.lifetime' => 120, 'sso.check_renews_session' => false]);
        $old = now()->subMinutes(100)->getTimestamp();
        DB::table('sessions')->insert([
            'id' => $laraSession, 'user_id' => $user->id, 'ip_address' => null, 'user_agent' => null,
            'payload' => '', 'last_activity' => $old,
        ]);
        $sid = $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->assertOk()->json('sid');
        $this->api()->getJson(route('api.sso.session', $sid))->assertJson(['active' => true]);

        $this->assertSame($old, (int) DB::table('sessions')->where('id', $laraSession)->value('last_activity'));
    }

    public function test_sair_do_lara_derruba_a_plataforma_e_manda_o_aviso(): void
    {
        Http::fake(['plataforma.teste/*' => Http::response(null, 204)]);
        config(['sso.backchannel_logout_url' => 'https://plataforma.teste/sso/backchannel-logout']);

        $user = $this->makeUser('Ana');
        $laraSession = Str::random(40);
        $code = app(SsoBroker::class)->issue($user, $laraSession)['code'];
        $sid = $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->json('sid');

        $store = app('session')->driver();
        $store->setId($laraSession);
        $request = Request::create('/logout', 'POST');
        $request->setLaravelSession($store);
        $this->app->instance('request', $request);

        event(new Logout('web', $user));
        $this->app->terminate();

        $this->assertSame(SsoBroker::REVOKED_LOGOUT, SsoSession::where('sid', $sid)->value('revoked_reason'));
        Http::assertSent(fn ($r) => $r->url() === 'https://plataforma.teste/sso/backchannel-logout' && $r['sid'] === $sid);
        $this->api()->getJson(route('api.sso.session', $sid))->assertJson(['active' => false]);
    }

    public function test_sair_da_plataforma_encerra_o_lara_so_com_o_sid_desta_sessao(): void
    {
        $user = $this->makeUser('Ana');
        $laraSession = Str::random(40);
        $code = app(SsoBroker::class)->issue($user, $laraSession)['code'];
        $sid = $this->api()->postJson(route('api.sso.exchange'), ['code' => $code])->json('sid');

        // Link com o sid de outra sessão: não desloga.
        $this->actingAs($user)->withCookie(config('session.cookie'), Str::random(40))
            ->get(route('sso.leave', ['sid' => $sid]))->assertRedirect(route('login'));
        $this->assertAuthenticatedAs($user);
        $this->assertNull(SsoSession::where('sid', $sid)->value('revoked_at'));

        // O sid desta sessão: desloga.
        $this->actingAs($user)->withCookie(config('session.cookie'), $laraSession)
            ->get(route('sso.leave', ['sid' => $sid]))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame(SsoBroker::REVOKED_PLATFORM_LOGOUT, SsoSession::where('sid', $sid)->value('revoked_reason'));
    }

    public function test_menu_mostra_a_plataforma_so_quando_configurada(): void
    {
        $routes = fn () => array_column(Navigation::build(null, Request::create('/'))['index'], 'key');

        $this->assertContains('sso.enter', $routes());

        config(['sso.callback_url' => null]);
        $this->assertNotContains('sso.enter', $routes());
    }
}
