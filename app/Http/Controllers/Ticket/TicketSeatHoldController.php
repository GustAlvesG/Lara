<?php

namespace App\Http\Controllers\Ticket;

use App\Http\Controllers\Controller;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketMap;
use App\Models\Ticket\TicketSeat;
use App\Models\Ticket\TicketSeatHold;
use App\Services\Ticket\TicketSeatHoldService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Mesas vendidas por fora de um mapa (`ingressos.vendas`, 04/12/2026): guardar
 * lugares com o nome de quem ficou com eles e se é sócio, e tirar a reserva.
 * Ver TicketSeatHoldService.
 */
class TicketSeatHoldController extends Controller
{
    public function __construct(private TicketSeatHoldService $holds)
    {
    }

    public function index(TicketEvent $event, TicketMap $map): View
    {
        $event->load('days');

        return view('tickets.maps.holds', [
            'event' => $event,
            'map' => $map,
            'holds' => $this->holds->forMap($map),
            'labels' => TicketSeat::sortByLabel($map->seats()->pluck('label')),
            // A lista de sugestões: só os lugares que ainda podem ser guardados, por dia.
            'available' => $this->holds->availableLabels($event, $map),
            // Cativas ainda guardadas: aviso ao digitar o lugar e busca pelo dono (04/12/2026).
            'captives' => TicketSeat::sortByLabel($map->seats()->captive()->get())
                ->filter(fn (TicketSeat $s) => $s->captiveHeld($event))
                ->map(fn (TicketSeat $s) => ['label' => $s->label, 'owner' => $s->captiveOwnerLabel(), 'title' => $s->captive_title, 'name' => $s->captive_name])
                ->values(),
        ]);
    }

    public function store(Request $request, TicketEvent $event, TicketMap $map): RedirectResponse
    {
        $data = $request->validate([
            'seats' => 'required|string|max:2000',
            'day' => 'nullable|string|max:20',
            'holder_name' => 'required|string|max:120',
            'member' => 'required|boolean',
            'note' => 'nullable|string|max:255',
            'confirm_captive' => 'nullable|boolean',
        ], [], ['seats' => 'lugares', 'day' => 'dia', 'holder_name' => 'nome', 'member' => 'sócio', 'note' => 'observação']);

        $created = $this->holds->hold($event, $map, $data['seats'], $data['day'] ?? null, $data['holder_name'], (bool) $data['member'], $data['note'] ?? null, $request->user(), (bool) ($data['confirm_captive'] ?? false));

        $labels = TicketSeat::sortByLabel($created->map(fn (TicketSeatHold $h) => $h->seat->label)->unique())->implode(', ');

        return redirect()->route('tickets.maps.holds.index', [$event, $map])
            ->with('success', "Vendida(s) por fora para {$created->first()->ownerLabel()}: {$labels}. Saiu da venda no site e no balcão.");
    }

    public function destroy(TicketEvent $event, TicketMap $map, TicketSeatHold $hold): RedirectResponse
    {
        abort_unless($hold->ticket_event_id === $event->id && $hold->seat?->ticket_map_id === $map->id, 404);

        $label = $hold->seat->label;
        $this->holds->release($hold);

        return redirect()->route('tickets.maps.holds.index', [$event, $map])->with('success', "{$label} voltou à venda.");
    }
}
