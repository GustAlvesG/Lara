<?php

namespace App\Http\Controllers\Sso;

use App\Http\Controllers\Controller;
use App\Models\Sso\SsoSession;
use App\Models\User;
use App\Services\Sso\SsoBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * As duas pontas do login integrado com a Plataforma que passam pelo
 * navegador (28/12/2026). Regras no App\Services\Sso\SsoBroker e em
 * docs/funcionalidades/sso-plataforma.md.
 */
class SsoController extends Controller
{
    public function __construct(private SsoBroker $broker)
    {
    }

    /**
     * Item do menu e botão "Entrar com o Lara" da Plataforma. Quem não está
     * logado passa pela tela de login do Lara e volta aqui. O destino é
     * sempre o SSO_CALLBACK_URL do .env — nunca um endereço da requisição.
     */
    public function enter(Request $request): RedirectResponse
    {
        abort_unless(SsoBroker::enabled(), 404);

        $data = $request->validate([
            'state' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._~-]+$/'],
        ]);

        /** @var User $user */
        $user = $request->user();
        abort_unless(SsoBroker::userCanEnter($user), 403, 'Usuário inativo.');

        $issued = $this->broker->issue($user, $request->session()->getId(), $request->ip());

        return redirect()->away($this->broker->callbackUrl($issued['code'], $data['state'] ?? null));
    }

    /**
     * "Sair" da Plataforma: encerra o Lara também. Só desloga se o `sid` for
     * desta sessão do navegador — um link forjado não derruba ninguém.
     */
    public function leave(Request $request): RedirectResponse
    {
        $sid = (string) $request->query('sid', '');
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;

        if ($sid !== '' && $sessionId !== null && Auth::guard('web')->check()
            && $this->broker->belongsToLaraSession($sid, $sessionId)) {
            // A entrada que pediu a saída não precisa de aviso de volta.
            $session = SsoSession::query()->where('sid', $sid)->first();
            $this->broker->revoke($session, SsoBroker::REVOKED_PLATFORM_LOGOUT);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $target = config('sso.post_logout_url');

        return filled($target) ? redirect()->away($target) : redirect()->route('login');
    }
}
