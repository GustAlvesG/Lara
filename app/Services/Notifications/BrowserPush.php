<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\BrowserPushMessage;
use Illuminate\Auth\Events\Logout;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Log;
use NotificationChannels\WebPush\Events\NotificationFailed;

/**
 * Notificação push no computador (28/12/2026) — chega com o Chrome/Edge em
 * segundo plano, mesmo sem nenhuma janela do Lara aberta.
 *
 * Regra: toda notificação do sino gravada com `popup: true` (hoje, o envio da
 * escala ao RH e a resposta do RH) vira também um push para os computadores
 * inscritos de quem a recebeu. Ninguém chama o canal de push direto: marque a
 * notificação com `popup: true` e pronto.
 *
 * Sem as chaves VAPID no .env, tudo aqui fica desligado (o botão nem aparece)
 * e o resto segue igual. Falha no push nunca derruba quem notificou: registra
 * no log e segue. O endereço de inscrição (endpoint) é uma credencial: não
 * vai inteiro para o log.
 */
class BrowserPush
{
    /** Session: o endpoint deste navegador, para sair da inscrição no logout. */
    public const SESSION_KEY = 'push_endpoint';

    /**
     * Serviços de push aceitos na inscrição (host termina com um destes). O
     * servidor do Lara faz um POST no endpoint: sem esta lista, qualquer
     * usuário logado poderia apontá-lo para um endereço da rede interna.
     */
    public const ALLOWED_HOSTS = [
        'fcm.googleapis.com',            // Chrome
        'notify.windows.com',            // Edge (WNS)
        'push.services.mozilla.com',     // Firefox
        'push.apple.com',                // Safari
    ];

    public function enabled(): bool
    {
        return filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key'));
    }

    /** A chave pública vai para o navegador (é pública mesmo). */
    public function publicKey(): ?string
    {
        return $this->enabled() ? (string) config('webpush.vapid.public_key') : null;
    }

    public static function allowsEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);

        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }

        $host = strtolower($parts['host']);

        foreach (self::ALLOWED_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
                return true;
            }
        }

        return false;
    }

    /** Listener de NotificationSent: a notificação do sino com pop-up vira push. */
    public function handleSent(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || !$event->notifiable instanceof User || !$event->response instanceof DatabaseNotification) {
            return;
        }

        $data = $event->response->data;

        if (!is_array($data) || ($data['popup'] ?? false) !== true || !$this->enabled()) {
            return;
        }

        try {
            if (!$event->notifiable->pushSubscriptions()->exists()) {
                return;
            }

            $event->notifiable->notify(new BrowserPushMessage(
                (string) ($data['title'] ?? 'O Lara'),
                (string) ($data['message'] ?? ''),
                route('notifications.markRead', $event->response->id, false),
                (string) $event->response->id,
            ));
        } catch (\Throwable $e) {
            Log::warning('Push: não enviado.', ['usuario' => $event->notifiable->id, 'notificacao' => $event->response->id, 'erro' => $e->getMessage()]);
        }
    }

    /** Teste de "Receber avisos no computador": só para o computador que acabou de se inscrever. */
    public function sendTest(User $user, string $endpoint): void
    {
        try {
            $user->notify(new BrowserPushMessage(
                'Avisos do Lara ligados',
                'Pronto: os avisos do Lara vão aparecer neste computador, mesmo com o navegador minimizado.',
                route('dashboard', absolute: false),
                'lara-push-test',
                $endpoint,
            ));
        } catch (\Throwable $e) {
            Log::warning('Push: teste não enviado.', ['usuario' => $user->id, 'erro' => $e->getMessage()]);
        }
    }

    /**
     * Saiu do Lara: este navegador deixa de receber os avisos dessa pessoa
     * (computador compartilhado). Quem entrar depois e já tiver dado a
     * permissão é inscrito de novo pela tela.
     */
    public function handleLogout(Logout $event): void
    {
        try {
            $endpoint = session(self::SESSION_KEY);

            if ($endpoint && $event->user instanceof User) {
                $event->user->deletePushSubscription($endpoint);
            }
        } catch (\Throwable $e) {
            Log::warning('Push: inscrição não removida no logout.', ['erro' => $e->getMessage()]);
        }
    }

    /** O serviço de push recusou (a inscrição vencida o pacote já apaga). */
    public function handleFailed(NotificationFailed $event): void
    {
        Log::warning('Push: o serviço de push recusou.', [
            'usuario' => $event->subscription->subscribable_id,
            'servico' => parse_url($event->subscription->endpoint, PHP_URL_HOST),
            'motivo' => $event->report->getReason(),
            'vencida' => $event->report->isSubscriptionExpired(),
        ]);
    }
}
