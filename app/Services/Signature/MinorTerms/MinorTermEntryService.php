<?php

namespace App\Services\Signature\MinorTerms;

use App\Exceptions\SignatureDocumentLockedException;
use App\Models\SignatureAttachment;
use App\Models\SignatureAuditEvent;
use App\Models\SignatureDocument;
use App\Models\SignatureKioskDevice;
use App\Models\SignatureMinorAuthorization;
use App\Models\SignatureMinorTerm;
use App\Models\SignatureSigner;
use App\Services\Signature\RemoteSignatureService;
use App\Services\Signature\SignatureStateMachine;
use App\Support\Cpf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A conferência do Termo de Menores na ENTRADA do evento (18/12/2026), pelo
 * site Next.js — o Lara é só rede interna, e a porta do evento não é.
 *
 * O aparelho da entrada é pareado por QR gerado no Lara (KioskDeviceService,
 * `kind` = entrada) e quem opera se identifica com NOME e CPF digitados — sem
 * conferir com usuário do Lara (decisão do usuário). O nome e o CPF ficam no
 * aparelho e vão para o "Conferido" e para a trilha do documento.
 *
 * O que a entrada faz:
 *
 *  - acha o termo pelo QR (ou código) do comprovante, ou busca por nome/CPF,
 *    sempre só nos termos do evento de HOJE;
 *  - mostra o cartão: menor, pai ou mãe, a origem, a situação, a foto da
 *    assinatura e cada anexo — o site os mostra em páginas;
 *  - "Conferido": registra quem conferiu e quando (só termo autorizado);
 *  - termo com acompanhante: abre a assinatura do acompanhante ali mesmo,
 *    pedindo o documento dele como anexo (foto na hora vale) — é a mesma tela
 *    da assinatura remota, com CPF completo e foto.
 *
 * Fotos e anexos saem desta API para o SERVIDOR do site, que os repassa ao
 * aparelho sem guardar (`no-store`). Nunca viram arquivo público.
 */
class MinorTermEntryService
{
    public function __construct(
        private KioskDeviceService $devices,
        private RemoteSignatureService $remote,
        private SignatureStateMachine $states,
    ) {
    }

    /**
     * @return array{device: SignatureKioskDevice, cookie: string}
     *
     * @throws MinorTermException
     */
    public function pair(?string $payload, ?string $code, ?string $ip): array
    {
        return $this->devices->pair($payload, $code, $ip, SignatureKioskDevice::KIND_ENTRY);
    }

    public function device(?string $secret, ?string $ip): ?SignatureKioskDevice
    {
        return $this->devices->fromCookie($secret, $ip, SignatureKioskDevice::KIND_ENTRY);
    }

    /** @throws MinorTermException */
    public function identifyOperator(SignatureKioskDevice $device, ?string $name, ?string $cpf): SignatureKioskDevice
    {
        $nome = Str::of((string) $name)->squish()->value();
        $cpf = Cpf::digits((string) $cpf);

        if (mb_strlen($nome) < 5 || !str_contains($nome, ' ')) {
            throw new MinorTermException('Informe o seu nome completo.');
        }

        if (!Cpf::isValid($cpf)) {
            throw new MinorTermException('O seu CPF não é válido.');
        }

        $device->forceFill(['operator_name' => mb_substr($nome, 0, 150), 'operator_cpf' => $cpf])->save();

        return $device;
    }

    /** O termo do evento de hoje, se houver. */
    public function currentTerm(): ?SignatureMinorTerm
    {
        return SignatureMinorTerm::current();
    }

    /**
     * Busca no evento de hoje: código do comprovante (lido ou digitado), CPF
     * (do responsável, do menor ou do acompanhante) ou nome (3 letras ou mais).
     * Fora termos cancelados, recusados e vencidos.
     *
     * @return Collection<int, SignatureMinorAuthorization>
     */
    public function search(?string $query): Collection
    {
        $termo = $this->currentTerm();
        $q = trim((string) $query);

        if (!$termo || $q === '') {
            return collect();
        }

        $base = SignatureMinorAuthorization::with(['term', 'document.signers'])
            ->where('signature_minor_term_id', $termo->id)
            ->whereHas('document', fn($d) => $d->whereIn('status', array_merge(
                SignatureMinorAuthorization::AUTHORIZED_STATUSES,
                [SignatureDocument::STATUS_AWAITING_SIGNATURE],
            )));

        if ($codigo = SignatureMinorAuthorization::receiptCodeFrom($q)) {
            $porCodigo = (clone $base)->where('receipt_code', $codigo)->get();

            if ($porCodigo->isNotEmpty()) {
                return $porCodigo;
            }
        }

        $digitos = Cpf::digits($q);

        if (strlen($digitos) === 11) {
            return $base->where(fn($w) => $w->where('responsible_cpf', $digitos)
                ->orWhere('minor_cpf', $digitos)
                ->orWhere('companion_cpf', $digitos))
                ->orderByDesc('id')->limit(20)->get();
        }

        if (mb_strlen($q) < 3) {
            return collect();
        }

        return $base->where(fn($w) => $w->where('minor_name', 'like', '%' . $q . '%')
            ->orWhere('responsible_name', 'like', '%' . $q . '%')
            ->orWhere('companion_name', 'like', '%' . $q . '%'))
            ->orderBy('minor_name')->limit(20)->get();
    }

    /**
     * O termo de um comprovante, no evento de hoje.
     *
     * @throws MinorTermException  404
     */
    public function find(?string $receipt): SignatureMinorAuthorization
    {
        $termo = $this->currentTerm();
        $codigo = SignatureMinorAuthorization::receiptCodeFrom($receipt);

        $autorizacao = ($termo && $codigo)
            ? SignatureMinorAuthorization::with(['term', 'document.signers.evidence', 'document.attachments'])
                ->where('signature_minor_term_id', $termo->id)
                ->where('receipt_code', $codigo)
                ->first()
            : null;

        if (!$autorizacao) {
            throw new MinorTermException('Termo não encontrado no evento de hoje.', 404);
        }

        return $autorizacao;
    }

    /**
     * A linha da busca: o suficiente para escolher, sem CPF.
     *
     * @return array<string, mixed>
     */
    public function row(SignatureMinorAuthorization $a): array
    {
        return [
            'receipt_code' => $a->receipt_code,
            'minor_name' => $a->minor_name,
            'minor_age' => $a->minorAgeOn(now()),
            'responsible_name' => $a->responsible_name,
            'relationship' => $a->relationshipLabel(),
            'kind' => $a->kind,
            'companion_name' => $a->companion_name,
            'authorized' => $a->isAuthorized(),
            'situation' => $a->situationLabel(),
            'checked' => $a->checked_at !== null,
        ];
    }

    /**
     * O cartão completo. Os endereços de foto e anexo são caminhos desta API:
     * o servidor do site os busca com o token e o segredo do aparelho.
     *
     * @return array<string, mixed>
     */
    public function card(SignatureMinorAuthorization $a): array
    {
        $a->loadMissing(['document.signers.evidence', 'document.attachments']);
        $responsavel = $a->responsibleSigner();
        $acompanhante = $a->companionSigner();
        $documento = $a->document;

        return $this->row($a) + [
            'event' => $a->term?->name,
            'minor_birth_date' => $a->minor_birth_date->toDateString(),
            'origin' => $a->origin,
            'origin_label' => $a->originLabel(),
            'kind_label' => $a->kindLabel(),
            'title_code' => $a->title_code,
            'responsible' => [
                'name' => $a->responsible_name,
                'relationship' => $a->relationshipLabel(),
                'cpf_masked' => $this->maskCpf($a->responsible_cpf),
                'signed' => $responsavel?->status === SignatureSigner::STATUS_SIGNED,
                'signed_at' => $responsavel?->signed_at?->toIso8601String(),
                'has_photo' => (bool) $responsavel?->evidence?->photo_path,
            ],
            'companion' => $a->isCompanion() ? [
                'name' => $a->companion_name,
                'cpf_masked' => $this->maskCpf($a->companion_cpf),
                'signed' => $acompanhante?->status === SignatureSigner::STATUS_SIGNED,
                'signed_at' => $acompanhante?->signed_at?->toIso8601String(),
                'has_photo' => (bool) $acompanhante?->evidence?->photo_path,
            ] : null,
            'document' => [
                'status' => $documento?->status,
                'status_label' => $documento?->statusLabel(),
                'validation_code' => $documento?->validation_code,
            ],
            // Cada anexo é uma "página" da tela da entrada; PDF de várias
            // páginas, o site pagina dentro dele (PDF.js).
            'attachments' => ($documento?->attachments ?? collect())
                ->sortBy('id')
                ->values()
                ->map(fn(SignatureAttachment $anexo, int $i) => [
                    'id' => $anexo->id,
                    'page' => $i + 1,
                    'label' => $anexo->label,
                    'requirement' => $anexo->requirement_key,
                    'type' => $anexo->extension(),
                    'mime' => $anexo->mime,
                    'size_label' => $anexo->sizeLabel(),
                    'sent_at' => $anexo->created_at?->toIso8601String(),
                ])->all(),
            // Quem conferiu e quando (a linha da busca traz só `checked`: sim/não).
            'check' => $a->checked_at ? [
                'at' => $a->checked_at->toIso8601String(),
                'by' => $a->checked_by_name,
            ] : null,
            'can_check' => $a->isAuthorized() && $a->checked_at === null,
            'can_collect_companion' => $this->companionBlockReason($a) === null,
            'companion_block_reason' => $a->isCompanion() ? $this->companionBlockReason($a) : null,
        ];
    }

    /**
     * A foto da assinatura (`responsavel` ou `acompanhante`): caminho no disco
     * privado, ou null.
     */
    public function photoPath(SignatureMinorAuthorization $a, string $who): ?string
    {
        $signatario = $who === 'acompanhante' ? $a->companionSigner() : $a->responsibleSigner();

        return $signatario?->evidence?->photo_path ?: null;
    }

    /** @throws MinorTermException  404 */
    public function attachment(SignatureMinorAuthorization $a, int $id): SignatureAttachment
    {
        $anexo = $a->document?->attachments->firstWhere('id', $id);

        if (!$anexo || !Storage::disk(config('signature.disk'))->exists($anexo->path)) {
            throw new MinorTermException('Anexo não encontrado.', 404);
        }

        return $anexo;
    }

    /**
     * "Conferido": quem conferiu (o operador identificado no aparelho) e quando.
     * Só termo autorizado; conferir de novo não troca o primeiro registro.
     *
     * @throws MinorTermException
     */
    public function check(SignatureMinorAuthorization $a, SignatureKioskDevice $device, array $context = []): SignatureMinorAuthorization
    {
        $this->requireOperator($device);

        if (!$a->isAuthorized()) {
            throw new MinorTermException('Este termo ainda não está autorizado: ' . mb_strtolower($a->situationLabel()) . '.', 409);
        }

        if ($a->checked_at !== null) {
            return $a;
        }

        DB::transaction(function () use ($a, $device, $context) {
            $a->forceFill([
                'checked_at' => now(),
                'checked_by_name' => $device->operator_name,
                'checked_by_cpf' => $device->operator_cpf,
                'checked_device_id' => $device->id,
            ])->save();

            $this->states->note($a->signature_document_id, SignatureAuditEvent::EVENT_MINOR_ENTRY_CHECKED, [
                'actor_type' => SignatureAuditEvent::ACTOR_KIOSK,
                'ip' => $context['ip'] ?? null,
                'user_agent' => $context['user_agent'] ?? null,
                'payload' => [
                    'aparelho' => $device->label(),
                    'conferido_por' => $device->operator_name,
                    'cpf_de_quem_conferiu' => $this->maskCpf($device->operator_cpf),
                ],
            ]);
        });

        return $a->fresh(['term', 'document.signers.evidence', 'document.attachments']);
    }

    /** Por que a assinatura do acompanhante não pode ser aberta agora. null = pode. */
    public function companionBlockReason(SignatureMinorAuthorization $a): ?string
    {
        if (!$a->isCompanion()) {
            return 'Este termo é com o pai ou a mãe: não tem acompanhante.';
        }

        $documento = $a->document;

        if ($documento?->status !== SignatureDocument::STATUS_AWAITING_SIGNATURE) {
            return $a->isAuthorized() ? 'O acompanhante já assinou.' : 'Termo ' . mb_strtolower($documento?->statusLabel() ?? 'sem documento') . '.';
        }

        if ($a->responsibleSigner()?->status !== SignatureSigner::STATUS_SIGNED) {
            return 'Falta a assinatura do pai ou da mãe: o acompanhante assina depois.';
        }

        if ($a->companionSigner()?->status !== SignatureSigner::STATUS_PENDING) {
            return 'A assinatura do acompanhante não está pendente.';
        }

        return null;
    }

    /**
     * Abre a assinatura do acompanhante no aparelho da entrada: o documento
     * passa a pedir o documento dele (obrigatório — a assinatura remota não
     * deixa assinar sem o anexo) e sai um link remoto sem e-mail. O site abre
     * a tela de assinatura com ele (`/api/assinatura/remota/abrir`).
     *
     * @return array{sign_token: string, sign_url: string}
     *
     * @throws MinorTermException
     */
    public function startCompanion(SignatureMinorAuthorization $a, SignatureKioskDevice $device, array $context = []): array
    {
        $this->requireOperator($device);

        if ($motivo = $this->companionBlockReason($a)) {
            throw new MinorTermException($motivo, 409);
        }

        $documento = $a->document;
        $pedidos = collect($documento->attachment_requirements ?? []);

        if (!$pedidos->contains('key', SignatureMinorAuthorization::ATTACHMENT_COMPANION)) {
            $pedidos->push([
                'key' => SignatureMinorAuthorization::ATTACHMENT_COMPANION,
                'label' => 'Documento do acompanhante (com foto)',
                'required' => true,
            ]);

            $documento->forceFill(['attachment_requirements' => $pedidos->values()->all()])->save();
        }

        try {
            $link = $this->remote->issueForMinorTerm(
                $a->companionSigner(),
                null,
                'Entrada do evento — ' . $device->operator_name,
            );
        } catch (SignatureDocumentLockedException $e) {
            throw new MinorTermException($e->getMessage(), 409);
        }

        $this->states->note($documento, SignatureAuditEvent::EVENT_MINOR_COMPANION_STARTED, [
            'actor_type' => SignatureAuditEvent::ACTOR_KIOSK,
            'ip' => $context['ip'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
            'payload' => [
                'aparelho' => $device->label(),
                'aberto_por' => $device->operator_name,
                'link' => $link['link']->id,
            ],
        ]);

        return ['sign_token' => $link['token'], 'sign_url' => $link['url']];
    }

    /** @throws MinorTermException  409 com reason `operator_required` no controller */
    public function requireOperator(SignatureKioskDevice $device): void
    {
        if (!$device->operator_name || !$device->operator_cpf) {
            throw new MinorTermException('Identifique-se (nome e CPF) antes de conferir.', 409);
        }
    }

    private function maskCpf(?string $cpf): ?string
    {
        $cpf = Cpf::digits((string) $cpf);

        return strlen($cpf) === 11 ? '***.' . substr($cpf, 3, 3) . '.' . substr($cpf, 6, 3) . '-**' : null;
    }
}
