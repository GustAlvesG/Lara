<?php

namespace App\Jobs;

use App\Models\SignatureDocument;
use App\Services\Signature\SignatureArchiver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A cópia PARCIAL de um documento de contrato no servidor de arquivos (NAS),
 * desde a aprovação da Gerência e trocada a cada assinatura (decisão do
 * usuário, 11/12/2026). Também retira a cópia quando o documento é encerrado
 * sem assinar. Regras em SignatureArchiver::archiveProgress.
 *
 * Em fila, como a cópia final: o servidor de arquivos é de fora, e a queda
 * dele não pode atrasar a assinatura de ninguém. Falhou de vez, fica no log —
 * a próxima assinatura grava de novo, e a final (ArchiveSignatureDocument, com
 * o `signature:archive` de hora em hora) substitui tudo no fim.
 */
class ArchiveSignatureProgress implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function __construct(public int $documentId)
    {
    }

    /**
     * Despacha, se o arquivo no servidor de arquivos está ligado
     * (SIGNATURE_ARCHIVE_ENABLED). Depois do commit de quem chamou.
     */
    public static function dispatchFor(SignatureDocument $document): void
    {
        if (!config('signature.archive.enabled')) {
            return;
        }

        self::dispatch($document->id)->afterCommit();
    }

    public function handle(SignatureArchiver $archiver): void
    {
        if (!$archiver->enabled()) {
            return;
        }

        $document = SignatureDocument::find($this->documentId);

        if ($document) {
            $archiver->archiveProgress($document);
        }
    }

    public function failed(Throwable $e): void
    {
        Log::warning('Contrato: a cópia parcial no servidor de arquivos não foi gravada.', [
            'document_id' => $this->documentId,
            'erro' => $e->getMessage(),
        ]);
    }
}
