<?php

namespace App\Models\Social;

use App\Models\Member;
use App\Models\Place;
use App\Models\Schedule;
use App\Models\SignatureDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Reserva de espaço social (churrasqueira, salão, área de festa).
 *
 * O fluxo é diferente do da quadra: o sócio faz a pré-reserva do dia, a equipe
 * faz o contrato — gerado pelo modelo de Assinaturas do espaço/grupo e assinado
 * no Lara (o assinado marca "contrato ok" sozinho), ou feito fora e marcado à
 * mão —, marca "contrato ok" e aprova (com desconto,
 * se for o caso); só então o pagamento é liberado no app, com prazo. Pago,
 * está confirmado. As regras moram em SocialBookingService.
 *
 * A ocupação do dia é o `schedule` ligado (00:00 às 23:59:59). O status dele
 * acompanha o estágio — ver SCHEDULE_STATUS — para que agenda, colisão,
 * pagamento e estorno continuem funcionando pelo caminho de sempre.
 */
class SocialBooking extends Model
{
    /** Pré-reserva enviada; a data fica presa enquanto a equipe analisa. */
    public const STAGE_REQUESTED = 'requested';

    /** Aprovada: valor final e prazo definidos, pagamento liberado no app. */
    public const STAGE_AWAITING_PAYMENT = 'awaiting_payment';

    public const STAGE_CONFIRMED = 'confirmed';
    public const STAGE_REFUSED = 'refused';
    public const STAGE_CANCELLED = 'cancelled';

    /** O prazo de pagamento venceu; a data voltou a ficar livre. */
    public const STAGE_EXPIRED = 'expired';

    /** Estágios que ocupam a data. */
    public const ACTIVE_STAGES = [
        self::STAGE_REQUESTED,
        self::STAGE_AWAITING_PAYMENT,
        self::STAGE_CONFIRMED,
    ];

    /** @var array<string, string> */
    public const STAGE_LABELS = [
        self::STAGE_REQUESTED => 'Em análise',
        self::STAGE_AWAITING_PAYMENT => 'Aguardando pagamento',
        self::STAGE_CONFIRMED => 'Confirmada',
        self::STAGE_REFUSED => 'Recusada',
        self::STAGE_CANCELLED => 'Cancelada',
        self::STAGE_EXPIRED => 'Expirada',
    ];

    /**
     * status_id do schedule em cada estágio: 3 (pendente) enquanto não paga,
     * 1 pago, 0 recusado/cancelado, 4 expirado — o mesmo vocabulário das
     * quadras, para quem só olha o schedule.
     */
    public const SCHEDULE_STATUS = [
        self::STAGE_REQUESTED => 3,
        self::STAGE_AWAITING_PAYMENT => 3,
        self::STAGE_CONFIRMED => 1,
        self::STAGE_REFUSED => 0,
        self::STAGE_CANCELLED => 0,
        self::STAGE_EXPIRED => 4,
    ];

    protected $fillable = [
        'schedule_id',
        'place_id',
        'member_id',
        'event_date',
        'start_time',
        'end_time',
        'duration_hours',
        'stage',
        'contact_due_at',
        'contacted_at',
        'contacted_by',
        'contact_notes',
        'contact_overdue_notified_at',
        'event_type',
        'expected_guests',
        'base_tables',
        'base_chairs',
        'notes',
        'base_price',
        'extra_guests',
        'extra_guest_price',
        'extras_total',
        'items_total',
        'discount',
        'discount_reason',
        'total',
        'contract_ok_at',
        'contract_ok_by',
        'contract_file',
        'signature_document_id',
        'approved_at',
        'approved_by',
        'payment_due_at',
        'refused_at',
        'refused_by',
        'refusal_reason',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'created_by_user',
    ];

    protected $casts = [
        'event_date' => 'date',
        'expected_guests' => 'integer',
        'base_tables' => 'integer',
        'base_chairs' => 'integer',
        'duration_hours' => 'integer',
        'contact_due_at' => 'datetime',
        'contacted_at' => 'datetime',
        'contact_overdue_notified_at' => 'datetime',
        'base_price' => 'decimal:2',
        'extra_guests' => 'integer',
        'extra_guest_price' => 'decimal:2',
        'extras_total' => 'decimal:2',
        'items_total' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'contract_ok_at' => 'datetime',
        'approved_at' => 'datetime',
        'payment_due_at' => 'datetime',
        'refused_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function schedule()
    {
        // Sem o scope "not_expired": a reserva expirada continua tendo ocupação.
        return $this->belongsTo(Schedule::class)->withoutGlobalScopes();
    }

    public function place()
    {
        return $this->belongsTo(Place::class);
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function items()
    {
        return $this->hasMany(SocialBookingItem::class);
    }

    public function guests()
    {
        return $this->hasMany(SocialBookingGuest::class)->orderBy('name');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function contractChecker()
    {
        return $this->belongsTo(User::class, 'contract_ok_by');
    }

    /**
     * O documento de assinatura do contrato, gerado pelo modelo do espaço ou
     * do grupo (01/12/2026). É o último gerado: um cancelado dá lugar a outro.
     * Ver SocialContractService.
     */
    public function contractDocument()
    {
        return $this->belongsTo(SignatureDocument::class, 'signature_document_id');
    }

    public function refuser()
    {
        return $this->belongsTo(User::class, 'refused_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function contactedBy()
    {
        return $this->belongsTo(User::class, 'contacted_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('stage', self::ACTIVE_STAGES);
    }

    public function stageLabel(): string
    {
        return self::STAGE_LABELS[$this->stage] ?? $this->stage;
    }

    /** Selo do estágio no painel (`x-pill`). */
    public function stageKind(): string
    {
        return match ($this->stage) {
            self::STAGE_CONFIRMED => 'ok',
            self::STAGE_REQUESTED => 'info',
            self::STAGE_AWAITING_PAYMENT => 'warn',
            self::STAGE_REFUSED, self::STAGE_CANCELLED => 'danger',
            default => 'off',
        };
    }

    public function isActive(): bool
    {
        return in_array($this->stage, self::ACTIVE_STAGES, true);
    }

    /** Ainda não houve pagamento: o sócio pode desistir e a equipe pode editar. */
    public function isUnpaid(): bool
    {
        return in_array($this->stage, [self::STAGE_REQUESTED, self::STAGE_AWAITING_PAYMENT], true);
    }

    /** Pré-reserva esperando o primeiro contato da equipe. */
    public function awaitingContact(): bool
    {
        return $this->stage === self::STAGE_REQUESTED && $this->contacted_at === null;
    }

    /** Passou do prazo (N dias úteis) sem contato registrado. */
    public function contactOverdue(?Carbon $now = null): bool
    {
        return $this->awaitingContact()
            && $this->contact_due_at !== null
            && ($now ?? Carbon::now())->gt($this->contact_due_at);
    }

    public function scopePendingContact(Builder $query): Builder
    {
        return $query->where('stage', self::STAGE_REQUESTED)->whereNull('contacted_at');
    }

    /** Mesas do evento: a base do espaço (copiada na pré-reserva) + o mobiliário contratado. */
    public function tablesTotal(): int
    {
        return (int) $this->base_tables + (int) $this->items->sum(fn ($item) => $item->quantity * $item->tables_per_unit);
    }

    public function chairsTotal(): int
    {
        return (int) $this->base_chairs + (int) $this->items->sum(fn ($item) => $item->quantity * $item->chairs_per_unit);
    }

    /**
     * Requisição da exportação da agenda (26/11/2026, regra do usuário): a
     * reserva com alguma bebida do catálogo, em qualquer quantidade, é
     * "abastecimento"; sem bebida, "consumo no bar". Mobiliário não conta.
     */
    public function hasBeverages(): bool
    {
        return $this->items->contains(fn (SocialBookingItem $item) => ! $item->isFurniture() && (int) $item->quantity > 0);
    }

    /** "13h00 às 19h00", "20h00 às 02h00 (dia seguinte)" ou "Dia inteiro" — a coluna Horário da exportação. */
    public function scheduleLabel(): string
    {
        $label = $this->timeLabel();

        return $label === null ? 'Dia inteiro' : preg_replace('/(\d{2}):(\d{2})/', '$1h$2', $label);
    }

    /** "18:00 às 00:00" / "20:00 às 02:00 (dia seguinte)"; null sem horário. */
    public function timeLabel(): ?string
    {
        if (! $this->start_time) {
            return null;
        }

        $start = substr($this->start_time, 0, 5);
        $end = $this->end_time ? substr($this->end_time, 0, 5) : null;

        return $start . ($end ? ' às ' . $end : '') . ($this->endsNextDay() ? ' (dia seguinte)' : '');
    }

    /** O fim cai depois da meia-noite (início + duração passa de 24h). */
    public function endsNextDay(): bool
    {
        return $this->start_time && $this->end_time && $this->end_time <= $this->start_time;
    }

    /** Quantos não sócios podem estar na lista: os incluídos no preço + os extras contratados. */
    public function guestLimit(): int
    {
        return (int) ($this->place?->max_guests ?? 0) + (int) $this->extra_guests;
    }

    /** Valor antes do desconto: espaço + convidados extras + bebidas. */
    public function grossTotal(): float
    {
        return round((float) $this->base_price + (float) $this->extras_total + (float) $this->items_total, 2);
    }

    /**
     * Pré-reserva ainda editável (tudo menos data e espaço), pela equipe ou
     * pelo sócio: em análise e antes do "contrato ok". O contrato fecha o que
     * foi combinado — depois dele não há mais trocas.
     */
    public function isEditable(): bool
    {
        return $this->stage === self::STAGE_REQUESTED
            && $this->contract_ok_at === null
            && ! $this->hasLiveContractDocument();
    }

    public function contractOk(): bool
    {
        return $this->contract_ok_at !== null;
    }

    /**
     * Há documento de contrato vivo (rascunho, em assinatura ou assinado)?
     * Enquanto houver, a pré-reserva não muda: o documento foi preenchido com
     * os dados dela. Cancelado, recusado ou vencido não conta — pode-se gerar
     * outro.
     */
    public function hasLiveContractDocument(): bool
    {
        if ($this->signature_document_id === null) {
            return false;
        }

        $document = $this->contractDocument;

        return $document !== null && ! in_array($document->status, [
            SignatureDocument::STATUS_CANCELED,
            SignatureDocument::STATUS_REFUSED,
            SignatureDocument::STATUS_EXPIRED,
        ], true);
    }

    /** O documento de contrato foi assinado por todos (assinado ou finalizado). */
    public function contractDocumentSigned(): bool
    {
        return in_array($this->contractDocument?->status, [
            SignatureDocument::STATUS_SIGNED,
            SignatureDocument::STATUS_FINALIZED,
        ], true);
    }

    /**
     * Até quando o sócio mexe na lista de convidados pelo app: até o fim da
     * véspera. No dia, a portaria já está com a lista; mudança é pela equipe.
     */
    public function guestsEditableUntil(): Carbon
    {
        return Carbon::parse($this->event_date)->subDay()->endOfDay();
    }

    public function canMemberEditGuests(?Carbon $now = null): bool
    {
        return $this->isActive() && ($now ?? Carbon::now())->lte($this->guestsEditableUntil());
    }

    public function canPay(?Carbon $now = null): bool
    {
        return $this->stage === self::STAGE_AWAITING_PAYMENT
            && ($this->payment_due_at === null || ($now ?? Carbon::now())->lte($this->payment_due_at));
    }
}
