<?php

namespace App\Models\Ticket;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mesa "vendida por fora" (04/12/2026): o lugar ficou com alguém antes de o
 * evento estar no Lara (ou por outro canal), e só se sabe o nome e se é
 * sócio. Não é ingresso: não tem código, não entra no check-in nem no
 * financeiro. Só ocupa o lugar no dia — o site, o balcão e a emissão o veem
 * vendido — e diz de quem é (ocupação e "De quem é esta mesa?").
 *
 * `day_key` como em `TicketSeatClaim`: o dia da diária, 0 no evento sem dias.
 * Índice único (lugar, dia). Quem grava é o `TicketSeatHoldService`.
 */
class TicketSeatHold extends Model
{
    protected $fillable = [
        'ticket_event_id',
        'ticket_seat_id',
        'day_key',
        'holder_name',
        'member',
        'note',
        'created_by',
        'created_by_name',
    ];

    protected $casts = [
        'ticket_event_id' => 'integer',
        'ticket_seat_id' => 'integer',
        'day_key' => 'integer',
        'member' => 'boolean',
        'created_by' => 'integer',
    ];

    public function seat(): BelongsTo
    {
        return $this->belongsTo(TicketSeat::class, 'ticket_seat_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(TicketEvent::class, 'ticket_event_id');
    }

    /** "Maria Silva (sócio)". */
    public function ownerLabel(): string
    {
        return $this->holder_name . ($this->member ? ' (sócio)' : ' (não sócio)');
    }
}
