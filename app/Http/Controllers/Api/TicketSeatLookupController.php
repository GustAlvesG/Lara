<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TicketException;
use App\Http\Controllers\Controller;
use App\Models\Ticket\TicketEventDay;
use App\Models\Ticket\TicketType;
use App\Services\Ticket\TicketSeatLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * "De quem é esta mesa?" para o site (03/12/2026), sem login: o QR
 * permanente do salão abre a tela do site, que pergunta ao Lara. Ver
 * TicketSeatLookup e docs/funcionalidades/ingressos.md ("QR das mesas").
 *
 *   GET /api/tickets/seat-lookup                → eventos de hoje, dias e tipos de lugar
 *   GET /api/tickets/seat-lookup/{eventId}?type_id=&seat=  → a situação do lugar
 */
class TicketSeatLookupController extends Controller
{
    public function __construct(private TicketSeatLookup $lookup)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'events' => $this->lookup->today()->map(fn (array $row) => [
                'id' => $row['event']->id,
                'title' => $row['event']->title,
                'venue' => $row['event']->venue,
                'starts_at' => $row['event']->starts_at->toIso8601String(),
                'ends_at' => $row['event']->ends_at->toIso8601String(),
                'days' => array_map(fn (?TicketEventDay $d) => $d ? ['id' => $d->id, 'label' => $d->label()] : null, array_values(array_filter($row['days']))),
                'types' => $row['types']->map(fn (TicketType $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'map_name' => $t->map?->name,
                    'seat_category' => $t->seat_category,
                    'day_id' => $t->ticket_event_day_id,
                    'day_label' => $t->day?->label(),
                ])->values(),
            ])->values(),
        ]);
    }

    public function show(Request $request, int $eventId): JsonResponse
    {
        $data = Validator::make($request->query(), [
            'type_id' => 'required|integer',
            'seat' => 'required|string|max:20',
        ], [], ['type_id' => 'tipo', 'seat' => 'número do lugar'])->validate();

        try {
            return response()->json($this->lookup->find($eventId, (int) $data['type_id'], $data['seat']));
        } catch (TicketException $e) {
            return response()->json($e->toArray(), $e->status);
        }
    }
}
