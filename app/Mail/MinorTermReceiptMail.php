<?php

namespace App\Mail;

use App\Models\SignatureMinorAuthorization;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Comprovante do Termo de Menores (18/12/2026): o código e o QR que a entrada
 * do evento lê. Ver MinorTermReceiptService.
 */
class MinorTermReceiptMail extends Mailable
{
    use Queueable;

    public function __construct(
        public SignatureMinorAuthorization $authorization,
        private string $qrHtml,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Comprovante do Termo de Menores — ' . $this->authorization->term?->name,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.minor-term-receipt',
            with: [
                'authorization' => $this->authorization,
                'qrHtml' => $this->qrHtml,
            ],
        );
    }
}
