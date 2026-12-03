<?php

namespace App\Http\Controllers\Ticket;

use App\Http\Controllers\Controller;
use App\Models\Ticket\TicketEvent;
use App\Services\Ticket\TicketFinanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ingressos › Financeiro (permissão `ingressos.financeiro`): lista, evento, resumo em PDF e CSV. */
class TicketFinanceController extends Controller
{
    public function __construct(private TicketFinanceService $finance)
    {
    }

    public function index(Request $request): View
    {
        $year = $request->integer('ano') ?: (int) now()->year;

        $events = TicketEvent::whereIn('status', [TicketEvent::STATUS_PUBLISHED, TicketEvent::STATUS_FINISHED, TicketEvent::STATUS_CANCELLED])
            ->whereYear('starts_at', $year)
            ->orderByDesc('starts_at')
            ->get();

        return view('tickets.finance.index', [
            'year' => $year,
            'rows' => $events->map(fn (TicketEvent $e) => ['event' => $e] + $this->finance->totals($e)),
        ]);
    }

    public function show(TicketEvent $event): View
    {
        return view('tickets.finance.show', ['event' => $event] + $this->summary($event));
    }

    /**
     * Resumo financeiro do evento em PDF (03/12/2026): o que o financeiro
     * arquiva no fechamento — totais, site × balcão, por forma, por quem
     * recebeu, por dia, por tipo e lote, cupons, cortesias e pendentes.
     */
    public function pdf(Request $request, TicketEvent $event)
    {
        return Pdf::loadView('tickets.finance.pdf', ['event' => $event, 'by' => $request->user()] + $this->summary($event))
            ->setPaper('a4')
            ->download("resumo-financeiro-evento-{$event->id}.pdf");
    }

    /** Os blocos da tela e do PDF. */
    private function summary(TicketEvent $event): array
    {
        return [
            'totals' => $this->finance->totals($event),
            'channels' => $this->finance->channels($event),
            'extras' => $this->finance->extras($event),
            'byLot' => $this->finance->byLot($event),
            'byMethod' => $this->finance->byMethod($event),
            'bySeller' => $this->finance->bySeller($event),
            'byDay' => $this->finance->byDay($event),
            'byCoupon' => $this->finance->byCoupon($event),
        ];
    }

    public function csv(TicketEvent $event): StreamedResponse
    {
        $rows = $this->finance->csvRows($event);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            // BOM: o Excel abre com acento certo.
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, "ingressos-evento-{$event->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
