<?php

namespace App\Http\Controllers\Ticket;

use App\Http\Controllers\Controller;
use App\Models\Ticket\TicketEvent;
use App\Services\Ticket\TicketEventDashboard;
use Illuminate\View\View;

/**
 * Ingressos › evento › Dashboard (permissão `ingressos.dashboard`): pagos e
 * cortesias separados, entradas, vendas por dia, por sessão e por tipo.
 */
class TicketDashboardController extends Controller
{
    public function __construct(private TicketEventDashboard $dashboard)
    {
    }

    public function show(TicketEvent $event): View
    {
        return view('tickets.dashboard', [
            'event' => $event,
            'data' => $this->dashboard->build($event),
        ]);
    }
}
