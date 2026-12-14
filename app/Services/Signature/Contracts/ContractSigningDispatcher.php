<?php

namespace App\Services\Signature\Contracts;

use App\Exceptions\SignatureDocumentLockedException;
use App\Jobs\ArchiveSignatureProgress;
use App\Jobs\NotifySignatureDirector;
use App\Models\SignatureContract;
use App\Models\SignatureDocument;
use App\Models\SignatureSigner;
use App\Services\Signature\RemoteSignatureService;
use App\Services\Signature\SignatureDocumentService;
use Illuminate\Support\Facades\Log;

/**
 * Envio automático do contrato para assinatura (decisão do usuário,
 * 11/12/2026). Antes, a Gerência aprovava e o documento nascia em rascunho:
 * quem redigiu conferia, congelava e mandava os links um a um. Agora:
 *
 *  1. Aprovou → o documento é CONGELADO na hora e o link de assinatura vai
 *     por e-mail a todos os envolvidos do Clube: a diretoria (presidente e
 *     outros diretores) e as testemunhas. A contratada e o fiador — quem é
 *     de fora — ainda NÃO recebem.
 *  2. O presidente assinou → o link vai à contratada e ao fiador.
 *
 * Sem presidente no documento (nenhum configurado), não há por quem esperar:
 * todos recebem já na aprovação. Quem não recebe o link (sem e-mail, CPF
 * inválido, assinatura remota não configurada) fica na lista de pendências —
 * vai no histórico do contrato e no aviso a quem redigiu — e o envio pode
 * ser feito à mão na tela do documento, como sempre. O diretor que não
 * recebe o link recebe o aviso de sempre para assinar no tablet.
 *
 * Nada aqui desfaz a aprovação: congelar ou enviar falhou, o contrato segue
 * aprovado e o documento fica onde parou, com o motivo no aviso.
 *
 * A cópia no servidor de arquivos (NAS) começa aqui também: o PDF congelado
 * vai para lá e é trocado a cada assinatura (ArchiveSignatureProgress).
 */
class ContractSigningDispatcher
{
    /** As partes de fora do Clube: esperam a assinatura do presidente. */
    public const EXTERNAL_PARTIES = [ContractContent::SIGNER_CONTRATADA, ContractContent::SIGNER_FIADOR];

    public const SENDER_NAME = 'Lara (envio automático)';

    public function __construct(
        private SignatureDocumentService $documents,
        private RemoteSignatureService $remote,
        private ContractRenderer $renderer,
        private ContractRecipients $recipients,
    ) {
    }

    /**
     * Congela e envia aos envolvidos do Clube. Chamado depois do commit da
     * aprovação e da geração do documento.
     *
     * @return array{frozen: bool, sent: array<int, string>, waiting: array<int, string>, warnings: array<int, string>}
     */
    public function afterApproval(SignatureContract $contract, SignatureDocument $document, ?int $userId, ?string $userName): array
    {
        $resultado = ['frozen' => false, 'sent' => [], 'waiting' => [], 'warnings' => []];

        try {
            $document = $this->documents->freeze($document, $userId, notifyDirectors: false);
        } catch (SignatureDocumentLockedException $e) {
            $resultado['warnings'][] = 'O documento ficou em rascunho e não foi enviado: ' . $e->getMessage()
                . ' Corrija na tela do documento, congele e envie os links por lá.';

            return $resultado;
        } catch (\Throwable $e) {
            Log::error('Contrato aprovado: o congelamento automático falhou.', ['contrato' => $contract->id, 'erro' => $e->getMessage()]);
            $resultado['warnings'][] = 'O documento ficou em rascunho: o congelamento automático falhou (' . $e->getMessage()
                . '). Congele e envie pela tela do documento.';

            return $resultado;
        }

        $resultado['frozen'] = true;
        $this->event($contract, 'document_frozen', $userId, $userName, ['documento' => $document->id]);

        // NAS (11/12/2026): o PDF congelado já vai para o servidor de arquivos.
        ArchiveSignatureProgress::dispatchFor($document);

        $papeis = $this->roles($contract);
        $signatarios = $document->signers()->orderBy('position')->get();
        $temPresidente = $signatarios->contains(fn(SignatureSigner $s) => ($papeis[$s->party]['president'] ?? false));

        foreach ($signatarios as $signer) {
            if ($signer->status !== SignatureSigner::STATUS_PENDING) {
                continue;
            }

            if ($temPresidente && $this->isExternal($papeis, $signer)) {
                $resultado['waiting'][] = $signer->name;

                continue;
            }

            $this->sendTo($contract, $signer, $userId, $resultado);
        }

        if (!$temPresidente && $resultado['sent'] !== []) {
            $resultado['warnings'][] = 'O documento não tem o presidente entre os signatários: o link foi para todos de uma vez, inclusive a contratada.';
        }

        $this->event($contract, 'signing_sent', $userId, $userName, array_filter([
            'para' => $resultado['sent'],
            'aguardam' => $resultado['waiting'],
            'pendencias' => $resultado['warnings'],
        ]));

        return $resultado;
    }

    /**
     * Uma assinatura entrou num documento de contrato (depois do commit). Se
     * foi a do presidente, o link vai à contratada e ao fiador. Devolve o
     * resultado do envio, ou null quando não era o presidente.
     *
     * @return array{sent: array<int, string>, warnings: array<int, string>}|null
     */
    public function afterSignature(SignatureContract $contract, SignatureDocument $document, SignatureSigner $signer): ?array
    {
        $papeis = $this->roles($contract);

        if (!($papeis[$signer->party]['president'] ?? false)) {
            return null;
        }

        $resultado = ['sent' => [], 'waiting' => [], 'warnings' => []];

        foreach ($document->signers()->orderBy('position')->get() as $outro) {
            if ($outro->status !== SignatureSigner::STATUS_PENDING || !$this->isExternal($papeis, $outro)) {
                continue;
            }

            // Já tem link válido (alguém mandou à mão antes): não manda outro.
            if ($outro->remoteLinks()->get()->contains(fn($l) => $l->isUsable())) {
                continue;
            }

            $this->sendTo($contract, $outro, null, $resultado);
        }

        if ($resultado['sent'] !== [] || $resultado['warnings'] !== []) {
            $this->event($contract, 'signing_sent', null, self::SENDER_NAME, array_filter([
                'para' => $resultado['sent'],
                'pendencias' => $resultado['warnings'],
                'depois_do_presidente' => true,
            ]));
        }

        return ['sent' => $resultado['sent'], 'warnings' => $resultado['warnings']];
    }

    /**
     * O papel de cada parte do documento (`p1`, `p2`…): a parte do contrato
     * (contratante, contratada, fiador, testemunha) e se é o presidente.
     *
     * @return array<string, array{party: string, president: bool}>
     */
    private function roles(SignatureContract $contract): array
    {
        $papeis = [];

        foreach ($this->renderer->documentSigners($contract->content ?? []) as $entrada) {
            $papeis[(string) $entrada['key']] = [
                'party' => (string) $entrada['party'],
                'president' => !empty($entrada['president']),
            ];
        }

        return $papeis;
    }

    /** @param  array<string, array{party: string, president: bool}>  $papeis */
    private function isExternal(array $papeis, SignatureSigner $signer): bool
    {
        return in_array($papeis[$signer->party]['party'] ?? null, self::EXTERNAL_PARTIES, true);
    }

    /**
     * Manda o link a um signatário; o que não deu vira pendência. Diretor sem
     * link recebe o aviso do tablet, como antes.
     *
     * @param  array{sent: array<int, string>, warnings: array<int, string>}  $resultado
     */
    private function sendTo(SignatureContract $contract, SignatureSigner $signer, ?int $userId, array &$resultado): void
    {
        $email = trim((string) $signer->email);
        $motivo = $email === '' ? 'sem e-mail cadastrado' : null;

        if ($motivo === null && ($bloqueio = $this->remote->blockReason($signer))) {
            $motivo = rtrim($bloqueio, '.');
        }

        if ($motivo === null) {
            try {
                $this->remote->send($signer, $email, $userId, self::SENDER_NAME, $this->recipients->author($contract));

                if ($signer->isDirector()) {
                    // O link é o aviso: o do tablet não sai de novo depois.
                    $signer->forceFill(['director_notified_at' => now()])->save();
                }

                $resultado['sent'][] = $signer->name;

                return;
            } catch (\Throwable $e) {
                Log::warning('Contrato: link de assinatura não enviado.', [
                    'contrato' => $contract->id,
                    'signatario' => $signer->id,
                    'erro' => $e->getMessage(),
                ]);
                $motivo = 'o e-mail não saiu (' . $e->getMessage() . ')';
            }
        }

        if ($signer->isDirector() && $signer->director_notified_at === null) {
            NotifySignatureDirector::dispatch($signer->id);
            $motivo .= ' — avisado para assinar no tablet';
        }

        $resultado['warnings'][] = $signer->name . ': ' . $motivo;
    }

    private function event(SignatureContract $contract, string $event, ?int $userId, ?string $userName, array $payload): void
    {
        app(ContractService::class)->event($contract, $event, $userId, $userName, $payload);
    }
}
