<?php

namespace App\Models\Ticket;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Um lugar do mapa: mesa, bistrô, camarote. Vendido como um ingresso do tipo
 * que aponta para o mapa (e para a categoria do lugar, se o tipo tiver uma),
 * no nome de quem é o responsável. Não é entrada: cada pessoa compra a dela.
 *
 * Um lugar por dia: a garantia é o índice único de `ticket_seat_claims`
 * (lugar, dia). `x`/`y` são o centro; `w`/`h` o tamanho, nas unidades do
 * mapa. `places` (quantas pessoas cabem) é só informação.
 *
 * Mesa cativa (`captive_title`): só quem é daquela matrícula compra o lugar,
 * até o evento liberar as cativas (`TicketEvent::captivesReleased`); depois,
 * é um lugar comum. Ver `captiveHeld()` e `captiveBelongsTo()`. Desde
 * 04/12/2026 também de não sócio: só o nome (`captive_name`, sem matrícula);
 * o site não a vende e o balcão vende pedindo confirmação. No site ela se
 * chama "mesa reservada" — o termo "cativa" não aparece lá.
 *
 * Lugar que já teve ingresso não é apagado nem muda de rótulo ou categoria
 * (o rótulo está nos ingressos impressos): é desativado.
 *
 * Bloqueio (`block_mode`, 04/12/2026): `total` — ninguém vende; `online` — o
 * site não vende (O Lara vende); `local` — O Lara não vende (o site vende).
 * Com `block_from`/`block_until`, só vale nesse período (cada ponta
 * opcional); sem eles, até alguém tirar. Ver `blockedFor()`. Quem já comprou
 * continua com o lugar. Vendida por fora: `TicketSeatHold`.
 */
class TicketSeat extends Model
{
    public const BLOCK_TOTAL = 'total';
    public const BLOCK_ONLINE = 'online';
    public const BLOCK_LOCAL = 'local';

    /** @var array<string, string> */
    public const BLOCKS = [
        self::BLOCK_TOTAL => 'Bloqueado (ninguém vende)',
        self::BLOCK_ONLINE => 'Bloqueado no site (só O Lara vende)',
        self::BLOCK_LOCAL => 'Bloqueado no Lara (só o site vende)',
    ];

    public const SHAPE_CIRCLE = 'circle';
    public const SHAPE_SQUARE = 'square';
    public const SHAPE_RECT = 'rect';

    /** @var array<string, string> */
    public const SHAPES = [
        self::SHAPE_CIRCLE => 'Redonda',
        self::SHAPE_SQUARE => 'Quadrada',
        self::SHAPE_RECT => 'Retangular',
    ];

    protected $fillable = [
        'ticket_map_id',
        'label',
        'category',
        'shape',
        'x',
        'y',
        'w',
        'h',
        'places',
        'active',
        'block_mode',
        'block_from',
        'block_until',
        'captive_title',
        'captive_name',
    ];

    protected $casts = [
        'ticket_map_id' => 'integer',
        'x' => 'integer',
        'y' => 'integer',
        'w' => 'integer',
        'h' => 'integer',
        'places' => 'integer',
        'active' => 'boolean',
        'block_from' => 'datetime',
        'block_until' => 'datetime',
    ];

    protected $attributes = [
        'shape' => self::SHAPE_CIRCLE,
        'w' => 40,
        'h' => 40,
        'active' => true,
    ];

    public function map(): BelongsTo
    {
        return $this->belongsTo(TicketMap::class, 'ticket_map_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(TicketSeatClaim::class);
    }

    public function holds(): HasMany
    {
        return $this->hasMany(TicketSeatHold::class);
    }

    /** O tipo vende este lugar? Mesmo mapa e, se o tipo tem categoria, a mesma. */
    public function soldBy(TicketType $type): bool
    {
        return $type->ticket_map_id === $this->ticket_map_id
            && ($type->seat_category === null || $type->seat_category === $this->category);
    }

    /** O lugar está bloqueado para o canal agora? `$site`: true = site, false = O Lara. */
    public function blockedFor(bool $site, ?Carbon $at = null): bool
    {
        if (! $this->blockActive($at)) {
            return false;
        }

        return match ($this->block_mode) {
            self::BLOCK_TOTAL => true,
            self::BLOCK_ONLINE => $site,
            self::BLOCK_LOCAL => ! $site,
            default => false,
        };
    }

    /** Há bloqueio valendo agora (dentro do período, se houver)? */
    public function blockActive(?Carbon $at = null): bool
    {
        if (! array_key_exists((string) $this->block_mode, self::BLOCKS)) {
            return false;
        }
        $at ??= Carbon::now();

        return ($this->block_from === null || $at->greaterThanOrEqualTo($this->block_from))
            && ($this->block_until === null || $at->lessThan($this->block_until));
    }

    /** "Bloqueado no site até 20/12 18:00" (null = sem bloqueio cadastrado). */
    public function blockLabel(): ?string
    {
        if (! array_key_exists((string) $this->block_mode, self::BLOCKS)) {
            return null;
        }

        return self::BLOCKS[$this->block_mode]
            . ($this->block_from ? ' de ' . $this->block_from->format('d/m/Y H:i') : '')
            . ($this->block_until ? ' até ' . $this->block_until->format('d/m/Y H:i') : '');
    }

    /** A matrícula para quem o lugar está guardado agora (null = livre para todos). */
    public function captiveFor(TicketEvent $event, ?\Illuminate\Support\Carbon $at = null): ?string
    {
        return $this->captive_title !== null && ! $event->captivesReleased($at) ? $this->captive_title : null;
    }

    /**
     * Tem cativa cadastrada: de sócio (matrícula em `captive_title`) ou, desde
     * 04/12/2026, de não sócio (só o nome em `captive_name`, sem matrícula).
     */
    public function isCaptive(): bool
    {
        return $this->captive_title !== null || filled($this->captive_name);
    }

    /** Cativa de não sócio: só o nome, sem matrícula. Vende só no balcão, com confirmação. */
    public function isGuestCaptive(): bool
    {
        return $this->captive_title === null && filled($this->captive_name);
    }

    /** A cativa ainda guarda o lugar (cadastrada e o evento não liberou). */
    public function captiveHeld(TicketEvent $event, ?\Illuminate\Support\Carbon $at = null): bool
    {
        return $this->isCaptive() && ! $event->captivesReleased($at);
    }

    /**
     * A cativa é desta matrícula. A de não sócio nunca "é" de ninguém
     * automaticamente: sem documento, quem confirma é a equipe no balcão.
     */
    public function captiveBelongsTo(?string $title): bool
    {
        return $this->captive_title !== null && self::sameTitle($title, $this->captive_title);
    }

    /** "matrícula 1001 (Ana Souza)" ou "não sócio José Lima" — só no Lara. */
    public function captiveOwnerLabel(): ?string
    {
        if ($this->captive_title !== null) {
            return "matrícula {$this->captive_title}" . ($this->captive_name ? " ({$this->captive_name})" : '');
        }

        return filled($this->captive_name) ? "não sócio {$this->captive_name}" : null;
    }

    /** Lugares com cativa (de sócio ou de não sócio). */
    public function scopeCaptive($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('captive_title')->orWhereNotNull('captive_name'));
    }

    /** A mesma matrícula, sem zeros à esquerda nem espaços ("0123" = "123"). */
    public static function sameTitle(?string $a, ?string $b): bool
    {
        $norm = fn (?string $t) => ltrim(trim((string) $t), '0');

        return filled($a) && filled($b) && $norm($a) === $norm($b);
    }

    /**
     * Ordem das mesas fora do desenho (04/12/2026): M1, M2, M3… M10, sem
     * diferença de maiúscula. Lista, tabela, menu, busca e mensagem usam esta
     * ordem; só o mapa segue o desenho. O `orderBy('label')` do banco dá M1,
     * M10, M2: não use.
     */
    public static function compareLabels(?string $a, ?string $b): int
    {
        return strnatcasecmp((string) $a, (string) $b);
    }

    /**
     * Ordena por rótulo do lugar (compareLabels). `$label` tira o rótulo do
     * item; sem ele, o item é o próprio TicketSeat ou o rótulo.
     *
     * @template T
     *
     * @param  \Illuminate\Support\Collection<array-key, T>  $items
     * @param  (callable(T): ?string)|null  $label
     * @return \Illuminate\Support\Collection<int, T>
     */
    public static function sortByLabel(\Illuminate\Support\Collection $items, ?callable $label = null): \Illuminate\Support\Collection
    {
        $label ??= fn ($item) => $item instanceof self ? $item->label : (string) $item;

        return $items->sort(fn ($a, $b) => self::compareLabels($label($a), $label($b)))->values();
    }

    /** "Mesa 12 (4 lugares)". */
    public function fullLabel(): string
    {
        return $this->label . ($this->places ? " ({$this->places} lugar" . ($this->places > 1 ? 'es' : '') . ')' : '');
    }
}
