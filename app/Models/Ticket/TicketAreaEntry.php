<?php

namespace App\Models\Ticket;

use App\Models\Access\AccessArea;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma entrada do ingresso num local de entrada múltipla (Parque Aquático),
 * desde 24/12/2026. O check-in do Clube (entrada única) é o `TicketCheckin`.
 * Ver docs/funcionalidades/locais-de-acesso.md.
 */
class TicketAreaEntry extends Model
{
    protected $fillable = ['ticket_id', 'access_area_id', 'ticket_event_day_id', 'day_key', 'entered_at', 'entered_by', 'source'];

    protected $casts = [
        'entered_at' => 'datetime',
        'day_key' => 'integer',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AccessArea::class, 'access_area_id');
    }
}
