<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Um termo de menores assinado (ou em curso): um documento por menor.
 *
 * O documento é um SignatureDocument comum — manifesto, trilha, validação
 * pública, via e FTP vêm de lá. Esta linha só diz a que termo (evento) ele
 * pertence e quem são as pessoas, com o nome como estava no dia.
 *
 * "Autorizado" = documento assinado ou finalizado. Um termo abandonado no meio
 * (recusado, expirado, cancelado) não conta. No termo com ACOMPANHANTE o
 * documento só fica assinado com as duas assinaturas (pai ou mãe e o
 * acompanhante, colhida na entrada).
 *
 * De onde vem (`origin`, desde 18/12/2026): o tablet do evento, o balcão, o
 * site com o login do sócio ou o formulário declarado do site. Os ids do
 * MultiClubes (`*_member_id`) só existem para o sócio; quem identifica o
 * menor em qualquer origem é `minor_key` — `mc:<id>`, `cpf:<cpf>` ou, sem
 * CPF, `nb:<hash do nome + nascimento>` (ver MinorTermIssuer::minorKey).
 *
 * @property int $id
 * @property string $kind
 * @property string $origin
 * @property string $minor_name
 * @property ?string $minor_key
 * @property Carbon $minor_birth_date
 * @property string $responsible_name
 * @property ?string $receipt_code
 * @property ?Carbon $checked_at
 */
class SignatureMinorAuthorization extends Model
{
    /** Estados do documento em que o menor está autorizado. */
    public const AUTHORIZED_STATUSES = [
        SignatureDocument::STATUS_SIGNED,
        SignatureDocument::STATUS_FINALIZED,
    ];

    public const KIND_RESPONSIBLE = 'responsavel';
    public const KIND_COMPANION = 'acompanhante';

    public const KIND_LABELS = [
        self::KIND_RESPONSIBLE => 'Com o pai ou a mãe',
        self::KIND_COMPANION => 'Com acompanhante autorizado',
    ];

    public const ORIGIN_TABLET = 'tablet';
    public const ORIGIN_COUNTER = 'balcao';
    public const ORIGIN_SITE_MEMBER = 'site_socio';
    public const ORIGIN_SITE_DECLARED = 'site_declarado';

    public const ORIGIN_LABELS = [
        self::ORIGIN_TABLET => 'Tablet do evento',
        self::ORIGIN_COUNTER => 'Balcão',
        self::ORIGIN_SITE_MEMBER => 'Site (sócio, com login)',
        self::ORIGIN_SITE_DECLARED => 'Site (declarado, com documentos anexados)',
    ];

    /** As origens do site: assinadas pelo link, na tela da assinatura remota. */
    public const ONLINE_ORIGINS = [self::ORIGIN_SITE_MEMBER, self::ORIGIN_SITE_DECLARED];

    /** Os itens de anexo que o termo declarado pede (chave => rótulo). */
    public const ATTACHMENT_RESPONSIBLE = 'documento_responsavel';
    public const ATTACHMENT_MINOR = 'documento_menor';
    public const ATTACHMENT_COMPANION = 'documento_acompanhante';

    protected $fillable = [
        'signature_minor_term_id',
        'signature_document_id',
        'signature_kiosk_device_id',
        'kind',
        'origin',
        'title_code',
        'minor_member_id',
        'minor_key',
        'minor_cpf',
        'minor_name',
        'minor_birth_date',
        'responsible_member_id',
        'responsible_name',
        'responsible_cpf',
        'responsible_email',
        'responsible_relationship',
        'companion_name',
        'companion_cpf',
        'receipt_code',
        'receipt_sent_at',
        'issued_by',
        'issued_by_name',
        'checked_at',
        'checked_by_name',
        'checked_by_cpf',
        'checked_device_id',
    ];

    protected $attributes = [
        'kind' => self::KIND_RESPONSIBLE,
        'origin' => self::ORIGIN_TABLET,
    ];

    protected $casts = [
        'signature_minor_term_id' => 'integer',
        'signature_document_id' => 'integer',
        'signature_kiosk_device_id' => 'integer',
        'minor_member_id' => 'integer',
        'minor_birth_date' => 'date',
        'responsible_member_id' => 'integer',
        'receipt_sent_at' => 'datetime',
        'issued_by' => 'integer',
        'checked_at' => 'datetime',
        'checked_device_id' => 'integer',
    ];

    /**
     * @return BelongsTo<SignatureMinorTerm, SignatureMinorAuthorization>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(SignatureMinorTerm::class, 'signature_minor_term_id');
    }

    /**
     * @return BelongsTo<SignatureDocument, SignatureMinorAuthorization>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SignatureDocument::class, 'signature_document_id');
    }

    /**
     * Só as que valem como autorização.
     *
     * @param  Builder<SignatureMinorAuthorization>  $query
     */
    public function scopeAuthorized(Builder $query): void
    {
        $query->whereHas('document', fn($q) => $q->whereIn('status', self::AUTHORIZED_STATUSES));
    }

    /**
     * As que ainda podem virar autorização (documento aguardando assinatura).
     *
     * @param  Builder<SignatureMinorAuthorization>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereHas('document', fn($q) => $q->where('status', SignatureDocument::STATUS_AWAITING_SIGNATURE));
    }

    public function isAuthorized(): bool
    {
        return in_array($this->document?->status, self::AUTHORIZED_STATUSES, true);
    }

    public function isCompanion(): bool
    {
        return $this->kind === self::KIND_COMPANION;
    }

    public function isOnline(): bool
    {
        return in_array($this->origin, self::ONLINE_ORIGINS, true);
    }

    public function originLabel(): string
    {
        return self::ORIGIN_LABELS[$this->origin] ?? $this->origin;
    }

    public function kindLabel(): string
    {
        return self::KIND_LABELS[$this->kind] ?? $this->kind;
    }

    /** O signatário pai/mãe (o primeiro do documento). */
    public function responsibleSigner(): ?SignatureSigner
    {
        return $this->document?->signers->firstWhere('role', SignatureSigner::ROLE_GUARDIAN)
            ?? $this->document?->signers->first();
    }

    /** O signatário acompanhante (termo com acompanhante), ou null. */
    public function companionSigner(): ?SignatureSigner
    {
        if (!$this->isCompanion()) {
            return null;
        }

        return $this->document?->signers->firstWhere('role', SignatureSigner::ROLE_SIGNER);
    }

    /**
     * Situação para quem confere: autorizado, aguardando o acompanhante,
     * aguardando o pai/mãe, ou o estado do documento.
     */
    public function situationLabel(): string
    {
        if ($this->isAuthorized()) {
            return 'Autorizado';
        }

        $documento = $this->document;

        if ($documento?->status !== SignatureDocument::STATUS_AWAITING_SIGNATURE) {
            return $documento?->statusLabel() ?? 'Sem documento';
        }

        if ($this->responsibleSigner()?->status !== SignatureSigner::STATUS_SIGNED) {
            return 'Aguardando a assinatura do pai ou da mãe';
        }

        return 'Aguardando a assinatura do acompanhante (na entrada)';
    }

    /** Idade do menor num dia — por padrão, o da assinatura. */
    public function minorAgeOn(?Carbon $day = null): int
    {
        $dia = $day ?? $this->signedAt() ?? $this->created_at ?? now();

        return (int) $this->minor_birth_date->diffInYears($dia);
    }

    /** "Pai", "Mãe" ou null (termo de antes de 18/12/2026, sem a declaração). */
    public function relationshipLabel(): ?string
    {
        return match ($this->responsible_relationship) {
            'pai' => 'Pai',
            'mae' => 'Mãe',
            default => null,
        };
    }

    /** Hora da assinatura do responsável (servidor). */
    public function signedAt(): ?Carbon
    {
        return $this->responsibleSigner()?->signed_at;
    }

    /** O conteúdo do QR do comprovante — o que o aparelho da entrada lê. */
    public function receiptPayload(): ?string
    {
        return $this->receipt_code ? self::RECEIPT_PREFIX . $this->receipt_code : null;
    }

    public const RECEIPT_PREFIX = 'LARA-TM:';

    /** O código de um QR lido (ou digitado), sem prefixo nem espaços. */
    public static function receiptCodeFrom(?string $value): ?string
    {
        $valor = mb_strtoupper(trim((string) $value));

        if (str_starts_with($valor, self::RECEIPT_PREFIX)) {
            $valor = substr($valor, strlen(self::RECEIPT_PREFIX));
        }

        $valor = preg_replace('/[^A-Z0-9]/', '', $valor) ?? '';

        return preg_match('/^[A-Z0-9]{8}$/', $valor) === 1 ? $valor : null;
    }

    /** Código novo de comprovante: 8 caracteres sem ambiguidade. */
    public static function generateReceiptCode(): string
    {
        $alfabeto = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        do {
            $codigo = '';

            for ($i = 0; $i < 8; $i++) {
                $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
        } while (static::where('receipt_code', $codigo)->exists());

        return $codigo;
    }
}
