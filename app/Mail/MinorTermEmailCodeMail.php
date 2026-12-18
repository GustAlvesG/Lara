<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Termo de Menores pelo link do site (formulário declarado, 18/12/2026): o
 * código de 6 números que confere o e-mail antes de o termo existir. Ver
 * MinorTermOnlineService::sendEmailCode().
 *
 * Sai na hora e fora da fila: a pessoa está na página esperando, e o código em
 * claro não pode ficar gravado na tabela de jobs.
 */
class MinorTermEmailCodeMail extends Mailable
{
    use Queueable;

    public function __construct(
        private string $eventName,
        private string $code,
        private int $minutes,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Seu código para o Termo de Menores — ' . $this->code,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.minor-term-email-code',
            with: [
                'eventName' => $this->eventName,
                'code' => $this->code,
                'minutes' => $this->minutes,
            ],
        );
    }
}
