<?php

namespace App\Services\Signature\MinorTerms;

use App\Mail\MinorTermReceiptMail;
use App\Models\SignatureMinorAuthorization;
use App\Models\SignatureSigner;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * O comprovante do Termo de Menores (18/12/2026): o código e o QR que a
 * entrada do evento lê, por e-mail ao pai ou à mãe.
 *
 * Sai quando o PAI ou a MÃE assina — não quando o documento fica assinado:
 * no termo com acompanhante, a segunda assinatura é colhida justamente na
 * entrada, com o comprovante na mão. Vai para os termos do site e do balcão;
 * o do tablet já sai com a tela verde e a via, na hora.
 *
 * Chamado pela SignatureStateMachine depois do commit; a falha só vai para o
 * log — a entrada acha o termo também pelo nome do menor.
 */
class MinorTermReceiptService
{
    public function signerSigned(SignatureSigner $signer): void
    {
        if ($signer->role !== SignatureSigner::ROLE_GUARDIAN) {
            return;
        }

        $autorizacao = SignatureMinorAuthorization::with(['term', 'document.signers'])
            ->where('signature_document_id', $signer->signature_document_id)
            ->first();

        if (!$autorizacao
            || $autorizacao->origin === SignatureMinorAuthorization::ORIGIN_TABLET
            || $autorizacao->receipt_sent_at !== null
            || !$autorizacao->receipt_code) {
            return;
        }

        $email = $autorizacao->responsible_email ?: $signer->email;

        if (!$email) {
            return;
        }

        try {
            Mail::to($email)->send(new MinorTermReceiptMail($autorizacao, $this->qrTable($autorizacao->receiptPayload())));
            $autorizacao->forceFill(['receipt_sent_at' => now()])->save();
        } catch (Throwable $e) {
            Log::warning('Termo de Menores: comprovante não enviado.', [
                'autorizacao' => $autorizacao->id,
                'erro' => $e->getMessage(),
            ]);
        }
    }

    /**
     * O QR como tabela HTML: aparece em qualquer leitor de e-mail (o Gmail
     * não mostra SVG, e imagem anexada vira "clique para ver").
     */
    public function qrTable(string $content, int $cell = 5): string
    {
        $matriz = Encoder::encode($content, ErrorCorrectionLevel::M())->getMatrix();
        $lado = $matriz->getWidth();
        $linhas = '';

        for ($y = -2; $y < $lado + 2; $y++) {
            $linhas .= '<tr>';

            for ($x = -2; $x < $lado + 2; $x++) {
                $preto = $x >= 0 && $y >= 0 && $x < $lado && $y < $lado && $matriz->get($x, $y) === 1;
                $linhas .= '<td style="width:' . $cell . 'px;height:' . $cell . 'px;padding:0;background:' . ($preto ? '#000' : '#fff') . ';"></td>';
            }

            $linhas .= '</tr>';
        }

        return '<table role="img" aria-label="QR Code do comprovante" cellpadding="0" cellspacing="0" border="0" '
            . 'style="border-collapse:collapse;margin:0 auto;background:#fff;">' . $linhas . '</table>';
    }
}
