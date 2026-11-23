<?php

namespace App\Models\Ticket;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Um dia de um evento de vários dias, com o horário próprio (pode passar da
 * meia-noite). A diária é um tipo de ingresso preso a um dia; o tipo sem dia,
 * num evento com dias, é o passaporte.
 *
 * A entrada do dia abre `tickets.checkin_hours_before` antes do início e fecha
 * no fim dele.
 *
 * **Sessão** (23/11/2026): dois ou mais "dias" que começam na mesma data são
 * sessões (horários) daquela data — a Clínica de Tênis teve quatro no sábado.
 * O modelo é o mesmo (cada sessão tem as diárias, a lotação, o "um por CPF" e
 * a entrada dela); o que muda é o rótulo, que passa a levar o horário
 * (`label()`), e o agrupamento por data nas telas e no site (`dateKey()`).
 * A diária vende até o fim da sessão dela (`TicketType::salesEndsAt()`).
 */
class TicketEventDay extends Model
{
    private const WEEKDAYS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    protected $fillable = [
        'ticket_event_id',
        'name',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'ticket_event_id' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(TicketEvent::class, 'ticket_event_id');
    }

    public function types(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    /**
     * "Sábado (13/02)" ou "Sáb 13/02"; na sessão, com o horário:
     * "Sáb 21/11 · 09:00–10:30" ou "Clínica manhã (21/11 · 09:00–10:30)".
     */
    public function label(): string
    {
        $date = $this->starts_at->format('d/m');

        if ($this->isSession()) {
            $date .= ' · ' . $this->timeLabel();
        }

        return filled($this->name)
            ? "{$this->name} ({$date})"
            : $this->weekdayDate() . ($this->isSession() ? ' · ' . $this->timeLabel() : '');
    }

    /** "Sáb 21/11": a data, para agrupar as sessões. */
    public function weekdayDate(): string
    {
        return self::WEEKDAYS[$this->starts_at->dayOfWeek] . ' ' . $this->starts_at->format('d/m');
    }

    /** "09:00–10:30" (o fim leva a data se passar da meia-noite). */
    public function timeLabel(): string
    {
        return $this->starts_at->format('H:i') . '–' . $this->ends_at->format($this->starts_at->isSameDay($this->ends_at) ? 'H:i' : 'd/m H:i');
    }

    /** A data do início (Y-m-d): as sessões da mesma data se agrupam por ela. */
    public function dateKey(): string
    {
        return $this->starts_at->toDateString();
    }

    /**
     * Há outro "dia" do evento começando na mesma data? Então este é uma
     * sessão. Usa os dias já carregados no evento; senão, consulta uma vez.
     */
    public function isSession(): bool
    {
        if ($this->sessionFlag !== null) {
            return $this->sessionFlag;
        }

        if ($this->relationLoaded('event') && $this->event?->relationLoaded('days')) {
            $siblings = $this->event->days->filter(fn (self $d) => $d->starts_at->isSameDay($this->starts_at))->count();
        } else {
            $siblings = self::where('ticket_event_id', $this->ticket_event_id)
                ->whereBetween('starts_at', [$this->starts_at->copy()->startOfDay(), $this->starts_at->copy()->endOfDay()])
                ->count();
        }

        return $this->sessionFlag = $siblings > 1;
    }

    private ?bool $sessionFlag = null;

    /** "13/02 18:00 às 02:00". */
    public function hoursLabel(): string
    {
        return $this->starts_at->format('d/m H:i') . ' às ' . $this->ends_at->format($this->starts_at->isSameDay($this->ends_at) ? 'H:i' : 'd/m H:i');
    }

    public function checkinOpensAt(): Carbon
    {
        return $this->starts_at->copy()->subHours(max(0, (int) config('tickets.checkin_hours_before', 3)));
    }

    public function checkinOpen(?Carbon $at = null): bool
    {
        return ($at ?? now())->betweenIncluded($this->checkinOpensAt(), $this->ends_at);
    }
}
