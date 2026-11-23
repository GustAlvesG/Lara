<?php

namespace App\Models\Ticket;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Um ingresso: uma pessoa (nome e CPF) num evento, com tipo, lote e preço
 * congelados no pedido.
 *
 *   `pending` (pedido aguardando pagamento) → `valid` (pago) → `used` (entrou)
 *   saídas: `expired` (pedido expirou ou houve desistência), `cancelled`
 *   (a equipe cancelou, com ou sem estorno)
 *
 * Uma pessoa tem no máximo um ingresso ativo (pendente dentro do prazo,
 * válido ou usado) por dia do evento: no evento sem dias, um no evento; no de
 * vários dias, uma diária por dia ou o passaporte. `code` é o que vai no QR e
 * o que a portaria digita. Desde 23/11/2026 o formato é `YY-NNNNN` (as
 * iniciais do evento + 5 números, `newCode()`): o `ING-XXXXXXXX` misturava
 * letras e números e os porteiros não conseguiam digitar. Os `ING-` já
 * emitidos continuam valendo (QR, busca, portaria).
 *
 * `used` = já entrou ao menos uma vez; `checked_in_at` é a última entrada. As
 * entradas ficam em `checkins` (o passaporte tem uma por dia).
 *
 * Ingresso de lugar marcado (`ticket_seat_id`, tipo com mapa): a mesa, o
 * bistrô ou o camarote, no nome do responsável. Não é entrada — fica fora do
 * "um por CPF", da lotação e da portaria (`scopePeople` separa as entradas).
 */
class Ticket extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_VALID = 'valid';
    public const STATUS_USED = 'used';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_PENDING => 'Aguardando pagamento',
        self::STATUS_VALID => 'Válido',
        self::STATUS_USED => 'Utilizado',
        self::STATUS_EXPIRED => 'Expirado',
        self::STATUS_CANCELLED => 'Cancelado',
    ];

    /** Pagos: contam no estoque de vez. */
    public const SOLD = [self::STATUS_VALID, self::STATUS_USED];

    public const CHECKIN_LARA = 'lara';
    public const CHECKIN_MONITOR = 'monitor';

    /** Formato antigo (até 23/11/2026), ainda aceito na busca e na portaria. */
    public const CODE_PREFIX = 'ING-';
    public const LEGACY_CODE_PATTERN = '/^ING-[A-Z2-9]{8}$/';

    /** Formato atual: iniciais do evento + 5 números (`CT-48291`). */
    public const CODE_PATTERN = '/^[A-Z]{2}-[0-9]{5}$/';

    /** Palavras que não viram inicial do código. */
    private const CODE_STOPWORDS = ['A', 'O', 'AS', 'OS', 'E', 'DE', 'DA', 'DO', 'DAS', 'DOS', 'DI', 'DU', 'EM', 'NA', 'NO', 'NAS', 'NOS', 'COM', 'POR', 'PARA', 'PRA', 'AO', 'AOS', 'THE', 'OF', 'AND'];

    protected $fillable = [
        'ticket_order_id',
        'ticket_event_id',
        'ticket_type_id',
        'ticket_lot_id',
        'ticket_seat_id',
        'price_kind',
        'list_price',
        'discount_amount',
        'amount',
        'holder_name',
        'holder_cpf',
        'code',
        'status',
        'refunded_amount',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'ticket_order_id' => 'integer',
        'ticket_event_id' => 'integer',
        'ticket_type_id' => 'integer',
        'ticket_lot_id' => 'integer',
        'ticket_seat_id' => 'integer',
        'list_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'checked_in_at' => 'datetime',
        'print_count' => 'integer',
        'printed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'refunded_amount' => 0,
        'discount_amount' => 0,
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(TicketOrder::class, 'ticket_order_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TicketEvent::class, 'ticket_event_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(TicketType::class, 'ticket_type_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(TicketLot::class, 'ticket_lot_id');
    }

    public function seat(): BelongsTo
    {
        return $this->belongsTo(TicketSeat::class, 'ticket_seat_id');
    }

    /** Ingresso de lugar marcado (mesa, bistrô, camarote), não de entrada? */
    public function isSeat(): bool
    {
        return $this->ticket_seat_id !== null;
    }

    /** O tipo com a validade e, se for de lugar, o lugar: "Mesa · Sáb 13/02 · M12". */
    public function typeLabel(): string
    {
        $name = (string) $this->type?->fullName();

        return $this->seat ? trim($name . ' · ' . $this->seat->label, ' ·') : $name;
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function checkins(): HasMany
    {
        return $this->hasMany(TicketCheckin::class)->orderBy('checked_in_at');
    }

    /**
     * Ocupam lugar: pagos, ou pendentes de pedido ainda dentro do prazo. O
     * pendente vencido não segura, mesmo antes de o comando de expiração
     * passar por ele.
     */
    public function scopeOccupying(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereIn('tickets.status', self::SOLD)
                ->orWhere(fn (Builder $p) => $p->where('tickets.status', self::STATUS_PENDING)
                    ->whereHas('order', fn (Builder $o) => $o->where('status', TicketOrder::STATUS_PENDING_PAYMENT)->where('hold_until', '>', now())));
        });
    }

    /** Só os ingressos de entrada (uma pessoa), sem os de lugar marcado. */
    public function scopePeople(Builder $query): Builder
    {
        return $query->whereNull('tickets.ticket_seat_id');
    }

    /**
     * As duas letras do código: as iniciais das duas primeiras palavras do
     * nome do evento, sem conjunções e artigos (de, da, dos, e…) e sem
     * números ("Clínica de Tênis 2026" → `CT`). Nome de uma palavra só: as
     * duas primeiras letras dela ("Réveillon" → `RE`).
     */
    public static function codePrefix(?string $title): string
    {
        $words = preg_split('/[^A-Z]+/', Str::upper(Str::ascii((string) $title)), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_filter($words, fn (string $w) => ! in_array($w, self::CODE_STOPWORDS, true)));

        $prefix = match (true) {
            count($words) >= 2 => $words[0][0] . $words[1][0],
            count($words) === 1 => substr($words[0], 0, 2),
            default => '',
        };

        return str_pad($prefix, 2, 'X');
    }

    /**
     * Código novo `YY-NNNNN`. Os 5 números não repetem entre os ingressos dos
     * eventos que ainda não acabaram: a portaria pode digitar só os números.
     */
    public static function newCode(TicketEvent|string|null $event = null): string
    {
        $prefix = self::codePrefix($event instanceof TicketEvent ? $event->title : $event);

        do {
            $number = (string) random_int(10000, 99999);
            $code = "{$prefix}-{$number}";
        } while (self::where('code', $code)
            ->orWhere(fn (Builder $q) => $q->where('code', 'like', "%-{$number}")
                ->whereHas('event', fn (Builder $e) => $e->where('ends_at', '>=', now()->subDay())))
            ->exists());

        return $code;
    }

    /**
     * O que a portaria digitou, no formato gravado: `ct 48291` / `CT48291` →
     * `CT-48291`; `ing-ab12cd34` / `AB12CD34` → `ING-AB12CD34` (formato antigo).
     */
    public static function normalizeCode(?string $typed): string
    {
        $clean = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', (string) $typed));

        if (preg_match('/^([A-Z]{2})([0-9]{5})$/', $clean, $m)) {
            return "{$m[1]}-{$m[2]}";
        }

        if (str_starts_with($clean, 'ING')) {
            $clean = substr($clean, 3);
        }

        return self::CODE_PREFIX . $clean;
    }

    /** Só os 5 números do código (`48291`), sem as letras? */
    public static function isCodeNumber(?string $typed): bool
    {
        return (bool) preg_match('/^\s*[0-9]{5}\s*$/', (string) $typed);
    }
}
