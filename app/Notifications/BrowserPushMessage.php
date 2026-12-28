<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notificação push no computador (28/12/2026). Não é criada à mão: o
 * App\Services\Notifications\BrowserPush a dispara quando uma notificação do
 * sino com `popup: true` é gravada, com o mesmo título e texto. Sai pela fila
 * (o serviço de push do Google/Microsoft pode demorar).
 *
 * `tag` = id da notificação do sino: o aviso do navegador que a tela aberta
 * mostra (layout) usa a mesma tag, então o Windows não mostra dois.
 * `onlyEndpoint`: só para um computador (o teste de "Receber avisos").
 */
class BrowserPushMessage extends Notification implements ShouldQueue
{
    use Queueable;

    /** O serviço de push guarda até 3 dias para o computador desligado. */
    public const TTL_SECONDS = 259200;

    public function __construct(
        public string $title,
        public string $body,
        public string $url,
        public string $tag,
        public ?string $onlyEndpoint = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage())
            ->title($this->title)
            ->body($this->body)
            ->icon(asset('favicon.ico'))
            ->tag($this->tag)
            ->requireInteraction()
            ->data(['url' => $this->url])
            ->options(['TTL' => self::TTL_SECONDS, 'urgency' => 'high']);
    }
}
