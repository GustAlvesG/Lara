<?php

namespace App\Services\Sso;

use App\Models\Sso\SsoSession;
use App\Models\User;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Login integrado (SSO) com a Plataforma (Django), desde 28/12/2026. É o
 * único lugar que grava e revoga `sso_sessions`.
 *
 *  1. /sso/entrar (pessoa logada no Lara) → issue(): nasce o `sid` e um código
 *     de uso único (60 s, guardado só como hash) e o navegador vai para a
 *     Plataforma com o código.
 *  2. A Plataforma troca o código (exchange()) servidor a servidor, com o
 *     token da integração (escopo `sso`), e recebe o `sid` e a pessoa: setores
 *     e permissões.
 *  3. A Plataforma confere o `sid` de tempos em tempos (status()). Ele morre
 *     quando a pessoa sai do Lara, quando a sessão do Lara vence ou quando o
 *     usuário é desativado — "saiu de um, saiu do outro".
 *  4. Sair da Plataforma passa pelo /sso/sair?sid=…, que encerra o Lara.
 *
 * Nada aqui registra o código, o `sid` inteiro ou o id da sessão em log.
 */
class SsoBroker
{
    /** Status de usuário que não entram (0 cancelado, 2 suspenso, 4 expirado, 7 excluído). */
    public const BLOCKED_STATUSES = [0, 2, 4, 7];

    public const REVOKED_LOGOUT = 'saiu_do_lara';
    public const REVOKED_SESSION_ENDED = 'sessao_do_lara_encerrada';
    public const REVOKED_USER_INACTIVE = 'usuario_inativo';
    public const REVOKED_PLATFORM_LOGOUT = 'saiu_da_plataforma';

    public static function enabled(): bool
    {
        return filled(config('sso.callback_url'));
    }

    public static function userCanEnter(?User $user): bool
    {
        return $user !== null
            && ! $user->trashed()
            && ! in_array($user->status_id === null ? null : (int) $user->status_id, self::BLOCKED_STATUSES, true);
    }

    /**
     * Nova entrada para a pessoa logada nesta sessão do Lara.
     *
     * @return array{session: SsoSession, code: string}
     */
    public function issue(User $user, string $laraSessionId, ?string $ip = null): array
    {
        $code = Str::random(64);

        $session = SsoSession::create([
            'sid' => Str::random(48),
            'user_id' => $user->id,
            'session_id' => $laraSessionId,
            'code_hash' => hash('sha256', $code),
            'code_expires_at' => now()->addSeconds(max(10, (int) config('sso.code_ttl_seconds', 60))),
            'ip' => $ip,
        ]);

        return ['session' => $session, 'code' => $code];
    }

    /** Endereço da Plataforma com o código; `state` volta como veio. */
    public function callbackUrl(string $code, ?string $state): string
    {
        $query = array_filter(['code' => $code, 'state' => $state], fn ($v) => $v !== null && $v !== '');
        $base = (string) config('sso.callback_url');

        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($query);
    }

    /**
     * Troca o código pelo `sid` e pela pessoa. Uso único: a segunda troca do
     * mesmo código falha, ainda que dentro do prazo.
     *
     * @return array{sid: string, user: array<string, mixed>}|null
     */
    public function exchange(string $code): ?array
    {
        $hash = hash('sha256', $code);

        $session = SsoSession::query()
            ->where('code_hash', $hash)
            ->whereNull('exchanged_at')
            ->whereNull('revoked_at')
            ->first();

        if ($session === null) {
            return null;
        }

        // Queima o código antes de qualquer outra coisa: quem perder a corrida
        // (duas trocas ao mesmo tempo) não leva nada.
        $burned = SsoSession::query()
            ->whereKey($session->id)
            ->where('code_hash', $hash)
            ->whereNull('exchanged_at')
            ->update(['code_hash' => null, 'exchanged_at' => now(), 'updated_at' => now()]);

        if ($burned !== 1 || $session->code_expires_at === null || $session->code_expires_at->isPast()) {
            return null;
        }

        $session->refresh();
        $status = $this->status($session);

        return $status['active'] ? ['sid' => $session->sid, 'user' => $status['user']] : null;
    }

    /**
     * O `sid` ainda vale? Volta a pessoa atualizada (setor e permissão mudam
     * no Lara a qualquer hora). Revoga na hora o que achar morto.
     *
     * @return array{active: bool, reason?: string, user?: array<string, mixed>}
     */
    public function status(SsoSession|string|null $session): array
    {
        if (is_string($session)) {
            $session = SsoSession::query()->where('sid', $session)->first();
        }

        if ($session === null || $session->exchanged_at === null) {
            return ['active' => false, 'reason' => 'desconhecida'];
        }

        if ($session->isRevoked()) {
            return ['active' => false, 'reason' => (string) $session->revoked_reason];
        }

        $user = User::withTrashed()->find($session->user_id);

        if (! self::userCanEnter($user)) {
            $this->revoke($session, self::REVOKED_USER_INACTIVE);

            return ['active' => false, 'reason' => self::REVOKED_USER_INACTIVE];
        }

        if (! $this->laraSessionAlive($session->session_id, $user->id)) {
            $this->revoke($session, self::REVOKED_SESSION_ENDED);

            return ['active' => false, 'reason' => self::REVOKED_SESSION_ENDED];
        }

        $session->forceFill(['last_checked_at' => now()])->saveQuietly();
        $this->renewLaraSession($session->session_id, $user->id);

        return ['active' => true, 'user' => $this->userPayload($user)];
    }

    /**
     * Uso na Plataforma conta como uso do Lara (decisão de 28/12/2026): a
     * conferência viva empurra o `last_activity` da sessão do Lara, e quem
     * trabalha só na Plataforma não cai depois de `session.lifetime`. Só o
     * relógio muda (o payload é do Lara). A Plataforma confere só em
     * requisição de verdade da pessoa, nunca em polling de fundo — senão a
     * sessão nunca vence. Desliga com SSO_CHECK_RENEWS_SESSION=false.
     */
    private function renewLaraSession(?string $laraSessionId, int $userId): void
    {
        if (! config('sso.check_renews_session', true)
            || config('session.driver') !== 'database'
            || blank($laraSessionId)) {
            return;
        }

        DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('id', $laraSessionId)
            ->where('user_id', $userId)
            ->update(['last_activity' => now()->getTimestamp()]);
    }

    /**
     * O que a Plataforma recebe da pessoa: quem é, os setores e as
     * permissões efetivas (já sem as negadas; acesso total = catálogo todo).
     * Sem senha, PIN, CPF nem telefone.
     *
     * @return array<string, mixed>
     */
    public function userPayload(User $user): array
    {
        $user->forgetAccess();
        $access = $user->access();

        return [
            'id' => $user->id,
            'matricula' => $user->matricula,
            'name' => $user->name,
            'email' => $user->email,
            'full_access' => $access->hasFullAccess(),
            'sectors' => $user->sectors()
                ->orderBy('sectors.name')
                ->get(['sectors.id', 'sectors.name', 'sectors.full_access'])
                ->map(fn ($sector) => [
                    'id' => $sector->id,
                    'name' => $sector->name,
                    'role' => $sector->pivot->role ?? 'collaborator',
                    'full_access' => (bool) $sector->full_access,
                ])->values()->all(),
            'permissions' => array_values($access->effectivePermissions()),
        ];
    }

    /**
     * A sessão do Lara a que a entrada se amarra ainda existe? Só dá para
     * saber com sessão em banco (SESSION_DRIVER=database, o padrão). Com
     * outro driver vale só a revogação na saída (handleLogout).
     */
    public function laraSessionAlive(?string $laraSessionId, int $userId): bool
    {
        if (config('session.driver') !== 'database') {
            return true;
        }

        if (blank($laraSessionId)) {
            return false;
        }

        return DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('id', $laraSessionId)
            ->where('user_id', $userId)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp())
            ->exists();
    }

    /** A entrada `sid` é desta sessão do Lara e ainda vale? (para o /sso/sair) */
    public function belongsToLaraSession(string $sid, string $laraSessionId): bool
    {
        return SsoSession::query()
            ->where('sid', $sid)
            ->where('session_id', $laraSessionId)
            ->whereNull('revoked_at')
            ->exists();
    }

    public function revoke(SsoSession $session, string $reason): void
    {
        if ($session->isRevoked()) {
            return;
        }

        $session->forceFill(['revoked_at' => now(), 'revoked_reason' => $reason, 'code_hash' => null])->saveQuietly();
    }

    /**
     * Saiu do Lara (evento Logout): morre toda entrada desta sessão, e a
     * Plataforma recebe o aviso depois que a resposta sai.
     */
    public function handleLogout(Logout $event): void
    {
        $request = request();

        if (! $request instanceof Request || ! $request->hasSession()) {
            return;
        }

        $this->revokeLaraSession($request->session()->getId(), self::REVOKED_LOGOUT);
    }

    public function revokeLaraSession(?string $laraSessionId, string $reason): void
    {
        if (blank($laraSessionId)) {
            return;
        }

        $sessions = SsoSession::query()
            ->where('session_id', $laraSessionId)
            ->whereNull('revoked_at')
            ->get();

        $notify = [];
        foreach ($sessions as $session) {
            $this->revoke($session, $reason);
            if ($session->exchanged_at !== null) {
                $notify[] = $session->sid;
            }
        }

        if ($notify !== [] && filled(config('sso.backchannel_logout_url'))) {
            app()->terminating(fn () => $this->notifyLogout($notify));
        }
    }

    /**
     * Aviso de saída à Plataforma. É só um aviso: a Plataforma confere o `sid`
     * no Lara antes de derrubar a sessão, então um aviso falso não derruba
     * ninguém. Falhou, a Plataforma descobre na próxima conferência.
     *
     * @param list<string> $sids
     */
    public function notifyLogout(array $sids): void
    {
        $url = (string) config('sso.backchannel_logout_url');

        foreach ($sids as $sid) {
            try {
                Http::timeout(3)->connectTimeout(2)->acceptJson()->asJson()->post($url, ['sid' => $sid]);
            } catch (Throwable $e) {
                Log::warning('SSO: aviso de saída à Plataforma falhou', ['erro' => class_basename($e)]);
            }
        }
    }
}
