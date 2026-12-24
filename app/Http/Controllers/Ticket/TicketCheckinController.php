<?php

namespace App\Http\Controllers\Ticket;

use App\Exceptions\TicketException;
use App\Http\Controllers\Controller;
use App\Models\Ticket\Ticket;
use App\Models\Access\AccessArea;
use App\Services\Access\AccessAreas;
use App\Models\Ticket\TicketEvent;
use App\Services\Ticket\TicketCheckinService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Check-in na entrada do evento (permissão `ingressos.checkin`). Escolhe-se
 * o evento; o campo aceita o código do ingresso (leitor de QR ou digitado) ou
 * o CPF do titular. Enter registra a entrada; "Só consultar" não grava.
 * Fora da janela de entrada, o Lara pede confirmação. No evento de vários
 * dias, o passaporte entra uma vez por dia e a diária só no dia dela.
 */
class TicketCheckinController extends Controller
{
    public function __construct(private TicketCheckinService $checkin)
    {
    }

    public function index(Request $request): View
    {
        $events = TicketEvent::checkinWindow()->orderBy('starts_at')->get();
        $event = $request->filled('event')
            ? TicketEvent::whereIn('status', [TicketEvent::STATUS_PUBLISHED, TicketEvent::STATUS_FINISHED])->find($request->integer('event'))
            : $events->first();

        $day = $event ? $this->checkin->dayForCounts($event) : null;

        return view('tickets.checkin', [
            'events' => $events,
            'event' => $event,
            // No evento de vários dias, o contador é do dia (aberto agora, ou o próximo).
            'counts' => $event ? $this->checkin->counts($event, $day) : null,
            // Locais de acesso (24/12/2026): entradas no Parque (entra e sai) e o local escolhido.
            'areaCounts' => $event ? $this->checkin->areaCounts($event, $day) : [],
            'accessAreas' => app(AccessAreas::class)->options(),
            'area' => $this->area($request),
            'upcoming' => TicketEvent::where('status', TicketEvent::STATUS_PUBLISHED)->where('ends_at', '>=', now())->orderBy('starts_at')->limit(20)->get(),
        ]);
    }

    public function store(Request $request, TicketEvent $event): RedirectResponse
    {
        $data = $request->validate(['target' => 'required|string|max:40']);
        $onlyCheck = $request->boolean('only_check');
        $area = $this->area($request);
        $back = redirect()->route('tickets.checkin.index', ['event' => $event->id, 'local' => $area]);

        // O código inteiro acha o ingresso de qualquer evento (para avisar "é de
        // outro evento"); só os 5 números e o CPF procuram no evento escolhido.
        $wholeCode = TicketCheckinService::looksLikeCode($data['target']) && ! Ticket::isCodeNumber($data['target']);
        $tickets = $this->checkin->find($data['target'], $wholeCode ? null : $event, $area);

        if ($tickets->isEmpty()) {
            return $back->with('checkin', ['allowed' => false, 'title' => 'Ingresso não encontrado', 'message' => 'Nenhum ingresso pago com este código ou CPF neste evento.', 'target' => $data['target']]);
        }

        $ticket = $tickets->first();
        if ($ticket->ticket_event_id !== $event->id) {
            return $back->with('checkin', $this->result($ticket, false, 'Este ingresso é de outro evento: ' . $ticket->event->title . '.'));
        }

        if ($onlyCheck) {
            $state = $this->checkin->evaluate($ticket, null, $area);

            return $back->with('checkin', $this->result($ticket, $state['allowed'], $state['message'], consult: true));
        }

        try {
            $ticket = $this->checkin->checkIn($ticket, $request->user(), Ticket::CHECKIN_LARA, $request->boolean('force'), $area);
        } catch (TicketException $e) {
            return $back->with('checkin', $this->result($ticket->fresh(['event', 'type', 'lot', 'checker']), false, $e->getMessage()));
        }

        $where = $area === AccessArea::CLUBE ? '' : ' no ' . app(AccessAreas::class)->name($area);

        return $back->with('checkin', $this->result($ticket, true, 'Entrada registrada' . $where . ' às ' . now()->format('H:i') . '.'));
    }

    /** O local da tela (`local`): o escolhido, se existir e estiver ativo; senão o Clube. */
    private function area(Request $request): string
    {
        return app(AccessAreas::class)->resolve($request->input('local'))?->code ?? AccessArea::CLUBE;
    }

    private function result(Ticket $ticket, bool $allowed, string $message, bool $consult = false): array
    {
        return [
            'allowed' => $allowed,
            'consult' => $consult,
            'title' => $ticket->holder_name,
            'message' => $message,
            'ticket' => [
                'code' => $ticket->code,
                'cpf' => \App\Support\Cpf::mask($ticket->holder_cpf),
                'type' => $ticket->typeLabel(),
                'lot' => $ticket->lot?->name,
                'status' => Ticket::STATUS_LABELS[$ticket->status] ?? $ticket->status,
                'order_id' => $ticket->ticket_order_id,
                'checked_in_by' => $ticket->checker?->name,
            ],
        ];
    }
}
