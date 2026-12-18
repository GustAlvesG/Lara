<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Contrato redigido no Lara (Assinaturas → Contratos).
 *
 * Ciclo: rascunho → em validação (Gerência) → devolvido → … → aprovado. Cada
 * envio à Gerência congela uma versão (`SignatureContractVersion`); o
 * `content` daqui é a cópia de trabalho. Aprovado, o contrato ganha número e
 * gera um documento de assinatura em RASCUNHO (`signature_document_id`) — a
 * partir daí vale o circuito comum do módulo. Ver ContractService.
 *
 * @property int $id
 * @property string $status
 * @property array<string, mixed>|null $content
 */
class SignatureContract extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_CANCELED = 'canceled';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Rascunho',
        self::STATUS_IN_REVIEW => 'Em validação',
        self::STATUS_RETURNED => 'Devolvido para ajustes',
        self::STATUS_APPROVED => 'Aprovado',
        self::STATUS_CANCELED => 'Cancelado',
    ];

    public const KIND_CONTRACT = 'contract';
    public const KIND_ADDENDUM = 'addendum';

    protected $fillable = [
        'sector_id',
        'sector_name',
        'kind',
        'parent_id',
        'addendum_seq',
        'number_seq',
        'number_year',
        'number',
        'title',
        'status',
        'content',
        'content_revision',
        'content_saved_by_name',
        'content_saved_at',
        'current_version',
        'approved_version_id',
        'signature_document_id',
        'created_by',
        'created_by_name',
        'submitted_at',
        'approved_at',
        'approved_by',
        'approved_by_name',
        'canceled_at',
        'archived_at',
        'archived_by_name',
        'signed_at',
        'expires_on',
        'expiry_alerts',
    ];

    /** Avisos de término (05/11/2026, decisão do usuário): dias antes do fim. */
    public const EXPIRY_ALERT_DAYS = [60, 30, 15];

    protected $attributes = [
        'kind' => self::KIND_CONTRACT,
        'status' => self::STATUS_DRAFT,
        'current_version' => 0,
        'content_revision' => 0,
    ];

    protected $casts = [
        'sector_id' => 'integer',
        'parent_id' => 'integer',
        'addendum_seq' => 'integer',
        'number_seq' => 'integer',
        'number_year' => 'integer',
        'content' => 'array',
        'content_revision' => 'integer',
        'content_saved_at' => 'datetime',
        'current_version' => 'integer',
        'approved_version_id' => 'integer',
        'signature_document_id' => 'integer',
        'created_by' => 'integer',
        'approved_by' => 'integer',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'canceled_at' => 'datetime',
        'archived_at' => 'datetime',
        'signed_at' => 'datetime',
        'expires_on' => 'date',
        'expiry_alerts' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (SignatureContract $contract) {
            $contract->parties_search = self::partiesSearchOf($contract->content ?? []);
        });
    }

    /**
     * O que a busca lê das partes: nome, representante e documento (só os
     * caracteres, como o ContractContent guarda). Ver a migration da coluna.
     *
     * @param  array<string, mixed>  $content
     */
    public static function partiesSearchOf(array $content): string
    {
        return collect($content['parties'] ?? [])
            ->flatMap(fn($parte) => [$parte['name'] ?? '', $parte['rep_name'] ?? '', $parte['document'] ?? ''])
            ->filter()
            ->join(' ');
    }

    /**
     * Separa da busca o número do contrato, do jeito que a pessoa digitar:
     * "cte3/26", "CT-e-3/26", "ct-e 3". Devolve o resto do texto e o padrão LIKE
     * do número (null se não há). O padrão pega também os aditivos ("… A1").
     * Os prefixos de antes (11/12/2026: "CTL") continuam achando os números
     * que já tinham sido dados ("ctl 3").
     *
     * @return array{0: string, 1: ?string}
     */
    public static function splitNumberSearch(?string $busca): array
    {
        $prefixos = array_values(array_unique(array_filter(array_merge(
            [(string) config('signature.contracts.number_prefix', 'CT-e')],
            (array) config('signature.contracts.legacy_number_prefixes', []),
        ))));

        foreach ($prefixos as $prefixo) {
            // O hífen de dentro do prefixo é opcional: "CT-e", "cte", "CT e".
            $padrao = implode('\s*-?\s*', array_map(fn($p) => preg_quote($p, '/'), explode('-', $prefixo)));
            $regex = '/(?<![\p{L}\d])' . $padrao . '\s*-?\s*(\d+)(?:\s*\/\s*(\d{2,4}))?(?![\p{L}\d])/iu';

            if (preg_match($regex, (string) $busca, $m) === 1) {
                $ano = isset($m[2]) ? substr($m[2], -2) : '';

                return [
                    trim(str_replace($m[0], ' ', (string) $busca)),
                    $prefixo . ' - ' . $m[1] . '/' . $ano . '%',
                ];
            }
        }

        return [trim((string) $busca), null];
    }

    /**
     * Busca da lista de contratos: número em qualquer grafia e cada palavra em
     * título, número, setor, quem redigiu, partes (nome e CNPJ, com ou sem
     * pontuação) ou no texto.
     */
    public function scopeSearch(Builder $query, ?string $busca): Builder
    {
        [$resto, $numero] = self::splitNumberSearch($busca);

        $query->when($numero, fn($q) => $q->where('number', 'like', $numero));

        foreach (array_slice(preg_split('/\s+/u', $resto, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 6) as $palavra) {
            $termo = '%' . addcslashes($palavra, '%_\\') . '%';
            $documento = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $palavra));

            $query->where(fn($w) => $w->where('title', 'like', $termo)
                ->orWhere('number', 'like', $termo)
                ->orWhere('sector_name', 'like', $termo)
                ->orWhere('created_by_name', 'like', $termo)
                ->orWhere('parties_search', 'like', $termo)
                ->orWhere('content', 'like', $termo)
                ->when(preg_match('/\d{3}/', $documento) === 1, fn($d) => $d->orWhere('parties_search', 'like', '%' . $documento . '%')));
        }

        return $query;
    }

    /** @return HasMany<SignatureContractVersion> */
    public function versions(): HasMany
    {
        return $this->hasMany(SignatureContractVersion::class)->orderByDesc('version');
    }

    /** @return HasMany<SignatureContractComment> */
    public function comments(): HasMany
    {
        return $this->hasMany(SignatureContractComment::class)->orderBy('id');
    }

    /** @return HasMany<SignatureContractEvent> */
    public function events(): HasMany
    {
        return $this->hasMany(SignatureContractEvent::class)->orderByDesc('id');
    }

    /** @return HasMany<SignatureContractAttachment> */
    public function attachments(): HasMany
    {
        return $this->hasMany(SignatureContractAttachment::class)->orderBy('id');
    }

    /** Revisões automáticas pelo Claude, a mais recente primeiro. */
    public function aiReviews(): HasMany
    {
        return $this->hasMany(SignatureContractAiReview::class)->orderByDesc('id');
    }

    /** @return BelongsTo<SignatureDocument, self> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SignatureDocument::class, 'signature_document_id');
    }

    /** O contrato de que este é aditivo. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Os aditivos deste contrato. */
    public function addenda(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('addendum_seq');
    }

    /** O Word de que o contrato nasceu (10/12/2026), quando nasceu de um. */
    public function import(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SignatureContractImport::class, 'signature_contract_id')->latestOfMany();
    }

    /** A versão que está (ou esteve por último) com a Gerência. */
    public function latestVersion(): ?SignatureContractVersion
    {
        return $this->versions()->first();
    }

    /**
     * Contratos que este usuário enxerga: os dos setores dele; a Gerência
     * (que valida todos) enxerga tudo.
     *
     * @param  array<int, int>  $sectorIds
     */
    public function scopeVisibleTo(Builder $query, array $sectorIds, bool $isManagement): Builder
    {
        return $isManagement
            ? $query
            : $query->whereIn('sector_id', $sectorIds === [] ? [0] : $sectorIds);
    }

    /**
     * Em assinatura (05/11/2026): aprovado, com o documento em rascunho ou
     * colhendo assinaturas. A aba "Em assinatura" da lista de Contratos.
     */
    public function scopeInSigning(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED)
            ->whereHas('document', fn(Builder $d) => $d->whereIn('status', [
                SignatureDocument::STATUS_DRAFT,
                SignatureDocument::STATUS_AWAITING_SIGNATURE,
                SignatureDocument::STATUS_SIGNED,
            ]));
    }

    /**
     * O andamento da assinatura para a lista e a tela do contrato: quantos
     * assinaram, de quantos, e quem falta. Null sem documento.
     *
     * @return array{status: string, label: string, signed: int, total: int, pending: array<int, string>, refused: ?string}|null
     */
    public function signingProgress(): ?array
    {
        $documento = $this->document;

        if (!$documento) {
            return null;
        }

        $signatarios = $documento->signers->where('role', SignatureSigner::ROLE_SIGNER);
        $ativos = $signatarios->reject(fn(SignatureSigner $s) => $s->status === SignatureSigner::STATUS_CANCELED);
        $recusou = $signatarios->firstWhere('status', SignatureSigner::STATUS_REFUSED);

        return [
            'status' => $documento->status,
            'label' => $documento->statusLabel(),
            'signed' => $ativos->where('status', SignatureSigner::STATUS_SIGNED)->count(),
            'total' => $ativos->count(),
            'pending' => $ativos->where('status', SignatureSigner::STATUS_PENDING)->sortBy('position')
                ->map(fn(SignatureSigner $s) => $s->name . ($s->party_label ? ' (' . $s->party_label . ')' : ''))->values()->all(),
            'refused' => $recusou?->name,
        ];
    }

    /**
     * Assinado: o documento de assinatura terminou (assinado ou finalizado).
     * Só contrato assinado recebe aditivo (decisão do usuário, 05/11/2026).
     */
    public function isSigned(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->document
            && in_array($this->document->status, [SignatureDocument::STATUS_SIGNED, SignatureDocument::STATUS_FINALIZED], true);
    }

    /** Contratos principais assinados — os que podem receber aditivo. */
    public function scopeSignedMain(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_CONTRACT)
            ->where('status', self::STATUS_APPROVED)
            ->whereHas('document', fn(Builder $d) => $d->whereIn('status', [
                SignatureDocument::STATUS_SIGNED,
                SignatureDocument::STATUS_FINALIZED,
            ]));
    }

    /**
     * Dá para marcar/desmarcar como aditivo (05/11/2026): só antes da
     * aprovação — aprovado, o contrato já tem número próprio.
     */
    public function canChangeKind(): bool
    {
        return $this->number === null
            && in_array($this->status, [self::STATUS_DRAFT, self::STATUS_RETURNED, self::STATUS_IN_REVIEW], true);
    }

    /**
     * Cancelável (05/11/2026, decisão do usuário): até a assinatura terminar.
     * Aprovado, só enquanto o documento está em rascunho ou colhendo
     * assinaturas — cancelar o contrato cancela o documento junto. Assinado
     * não se cancela (vira aditivo/rescisão).
     */
    public function canBeCanceled(): bool
    {
        if ($this->status === self::STATUS_CANCELED) {
            return false;
        }

        if ($this->status !== self::STATUS_APPROVED) {
            return true;
        }

        return !$this->document || in_array($this->document->status, [
            SignatureDocument::STATUS_DRAFT,
            SignatureDocument::STATUS_AWAITING_SIGNATURE,
            SignatureDocument::STATUS_REFUSED,
            SignatureDocument::STATUS_CANCELED,
        ], true);
    }

    /** Arquivado (05/11/2026): fora das abas do dia a dia, na aba "Arquivados". Nada mais muda. */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeArchived(Builder $query, bool $archived = true): Builder
    {
        return $archived ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');
    }

    /**
     * Término calculado a partir de uma data de assinatura (05/11/2026): a
     * data fixa, se houver; senão a assinatura + o prazo em meses. Null =
     * contrato sem vigência informada.
     */
    public function expiryFrom(\DateTimeInterface $signedAt): ?\Illuminate\Support\Carbon
    {
        $vigencia = \App\Services\Signature\Contracts\ContractContent::validity($this->content['validity'] ?? null);

        if ($vigencia['until']) {
            return \Illuminate\Support\Carbon::parse($vigencia['until'])->startOfDay();
        }

        return $vigencia['months']
            ? \Illuminate\Support\Carbon::instance($signedAt)->startOfDay()->addMonthsNoOverflow($vigencia['months'])
            : null;
    }

    /** "12 meses a partir da assinatura", "até 31/12/2027" ou null. */
    public function validityLabel(): ?string
    {
        $vigencia = \App\Services\Signature\Contracts\ContractContent::validity($this->content['validity'] ?? null);

        if ($vigencia['until']) {
            return 'até ' . \Illuminate\Support\Carbon::parse($vigencia['until'])->format('d/m/Y');
        }

        return $vigencia['months']
            ? $vigencia['months'] . ' ' . ($vigencia['months'] === 1 ? 'mês' : 'meses') . ' a partir da assinatura'
            : null;
    }

    /** Dias até o término (negativo = vencido); null sem término. */
    public function daysToExpiry(): ?int
    {
        return $this->expires_on
            ? (int) now()->startOfDay()->diffInDays($this->expires_on->copy()->startOfDay(), false)
            : null;
    }

    /** Situação da vigência para a lista e a tela: null, `ok`, `expiring` (até 60 dias) ou `expired`. */
    public function expiryState(): ?string
    {
        $dias = $this->daysToExpiry();

        return match (true) {
            $dias === null || $this->status === self::STATUS_CANCELED => null,
            $dias < 0 => 'expired',
            $dias <= max(self::EXPIRY_ALERT_DAYS) => 'expiring',
            default => 'ok',
        };
    }

    /**
     * Vencendo (aba da lista, 05/11/2026): assinados com término em até 60
     * dias ou já vencidos, sem os cancelados.
     */
    public function scopeExpiring(Builder $query): Builder
    {
        return $query->whereNotNull('expires_on')
            ->where('status', '!=', self::STATUS_CANCELED)
            ->whereDate('expires_on', '<=', now()->addDays(max(self::EXPIRY_ALERT_DAYS))->toDateString());
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isAddendum(): bool
    {
        return $this->kind === self::KIND_ADDENDUM;
    }

    /** A cópia de trabalho pode ser editada pelo setor? */
    public function isEditableBySector(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_RETURNED], true);
    }

    /** O número, ou o que mostrar enquanto ele não existe (é dado na aprovação). */
    public function displayNumber(): string
    {
        return $this->number ?: 'Sem número (sai na aprovação)';
    }

    /** O clube é o CONTRATADO neste contrato (18/12/2026)? A outra parte é aí a contratante. */
    public function clubIsContracted(): bool
    {
        return ($this->content['club_role'] ?? null) === 'contratada';
    }

    /** O nome da outra parte principal (a primeira contratada — ou contratante, com o clube contratado), para listas e títulos. */
    public function counterpartyName(): ?string
    {
        foreach ($this->content['parties'] ?? [] as $parte) {
            if (($parte['role'] ?? null) === 'contratada' && filled($parte['name'] ?? null)) {
                return (string) $parte['name'];
            }
        }

        return null;
    }
}
