<?php

namespace App\Services\Ticket;

use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketEventDay;
use App\Models\Ticket\TicketLot;
use App\Models\Ticket\TicketOrder;
use App\Models\Ticket\TicketType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dashboard do evento no painel do Lara (Ingressos › evento › Dashboard,
 * permissão `ingressos.dashboard`, 23/11/2026). Os números do dashboard de
 * Ingressos do site (TicketDashboardService), na mesma régua do financeiro
 * (TicketFinanceService) — mas com **pagos e cortesias sempre separados**: o
 * "Ingressos vendidos" do site soma as cortesias, e no primeiro evento isso
 * confundiu a leitura.
 *
 *  - pago = ingresso válido ou usado de pedido que não é cortesia (inclui o
 *    lote grátis e o cupom de 100%: foram vendidos pelo site, valor zero);
 *  - cortesia = ingresso válido ou usado de pedido `courtesy` (balcão);
 *  - entrou = `used` (o passaporte conta uma vez, mesmo entrando em vários dias);
 *  - ingresso de lugar marcado (mesa) conta nos pagos e nas cortesias, mas não
 *    nas entradas nem nas sessões (não é entrada).
 *
 * Só agregados e nomes de tipo/lote: nada de nome ou CPF de comprador.
 */
class TicketEventDashboard
{
    /** Teto da série diária (mesma régua do dashboard do site). */
    private const MAX_DAYS = 400;

    public function __construct(private TicketFinanceService $finance, private TicketInventory $inventory)
    {
    }

    /** @return array<string, mixed> */
    public function build(TicketEvent $event): array
    {
        $event->loadMissing('days', 'types.day', 'types.lots');

        $sold = Ticket::with(['order', 'type.day', 'lot', 'checkins'])
            ->where('ticket_event_id', $event->id)
            ->whereIn('status', Ticket::SOLD)
            ->get();

        [$courtesy, $paid] = $sold->partition(fn (Ticket $t) => (bool) $t->order->courtesy);
        $totals = $this->finance->totals($event);

        return [
            'paid' => $this->paidBlock($paid, $totals),
            'courtesy' => $this->courtesyBlock($courtesy, $sold->count()),
            'entries' => $this->entriesBlock($paid, $courtesy),
            'cancelled' => ['count' => $totals['cancelled'], 'refunded' => $totals['refunded']],
            'capacity' => $this->capacityBlock($event, $sold),
            'sessions' => $this->sessions($event, $paid, $courtesy),
            'area_entries' => $this->areaEntries($event),
            'series' => $this->series($paid, $courtesy),
            'types' => $this->types($event, $paid, $courtesy),
            'methods' => $this->finance->byMethod($event)->map(fn (array $row) => $row + [
                'received' => round($row['paid'] - $row['refunded'], 2),
            ])->values()->all(),
            'generated_at' => now(),
        ];
    }

    private function paidBlock(Collection $paid, array $totals): array
    {
        $net = round((float) $paid->sum('amount'), 2);
        $channel = fn (Ticket $t) => $t->order->origin === TicketOrder::ORIGIN_COUNTER ? 'counter' : 'site';

        return [
            'count' => $paid->count(),
            'face' => round((float) $paid->sum('list_price'), 2),
            'discount' => round((float) $paid->sum('discount_amount'), 2),
            'net' => $net,
            'received' => $totals['received'],
            'average' => $paid->isEmpty() ? 0.0 : round($net / $paid->count(), 2),
            'member' => $paid->where('price_kind', TicketLot::PRICE_MEMBER)->count(),
            'non_member' => $paid->where('price_kind', TicketLot::PRICE_NON_MEMBER)->count(),
            'site' => $paid->filter(fn (Ticket $t) => $channel($t) === 'site')->count(),
            'counter' => $paid->filter(fn (Ticket $t) => $channel($t) === 'counter')->count(),
        ];
    }

    private function courtesyBlock(Collection $courtesy, int $soldTotal): array
    {
        return [
            'count' => $courtesy->count(),
            // O que as cortesias valeriam pelo preço do lote em que entraram.
            'face' => round((float) $courtesy->sum('list_price'), 2),
            'share' => $soldTotal > 0 ? round($courtesy->count() / $soldTotal * 100, 1) : 0.0,
            'without_cpf' => $courtesy->whereNull('holder_cpf')->count(),
            'orders' => $courtesy->pluck('ticket_order_id')->unique()->count(),
        ];
    }

    private function entriesBlock(Collection $paid, Collection $courtesy): array
    {
        $people = fn (Collection $c) => $c->reject(fn (Ticket $t) => $t->isSeat());
        $used = fn (Collection $c) => $people($c)->where('status', Ticket::STATUS_USED)->count();

        return [
            'paid' => ['used' => $used($paid), 'total' => $people($paid)->count()],
            'courtesy' => ['used' => $used($courtesy), 'total' => $people($courtesy)->count()],
        ];
    }

    private function capacityBlock(TicketEvent $event, Collection $sold): ?array
    {
        if (! $event->capacity) {
            return null;
        }

        $people = $sold->reject(fn (Ticket $t) => $t->isSeat())->count();

        return [
            'capacity' => (int) $event->capacity,
            'occupancy' => round($people / $event->capacity * 100, 1),
            'per_day' => $event->hasDays(),
        ];
    }

    /**
     * Entradas nos locais de entrada múltipla (Parque Aquático), desde
     * 24/12/2026: por dia (ou o evento todo), pessoas diferentes e entradas.
     *
     * @return list<array{label: string, areas: array<string, array{name: string, entries: int, tickets: int}>}>
     */
    private function areaEntries(TicketEvent $event): array
    {
        $checkin = app(\App\Services\Ticket\TicketCheckinService::class);
        $rows = $event->hasDays()
            ? $event->days->map(fn (TicketEventDay $d) => ['label' => $d->label(), 'areas' => $checkin->areaCounts($event, $d)])->all()
            : [['label' => 'Evento', 'areas' => $checkin->areaCounts($event)]];

        return array_values(array_filter($rows, fn (array $r) => collect($r['areas'])->sum('entries') > 0));
    }

    /**
     * Uma linha por dia ou sessão (agrupadas por data), com o passaporte
     * contado em cada uma; no evento sem dias, uma linha só ("Evento").
     *
     * @return list<array{date: ?string, label: string, rows: list<array<string, mixed>>}>
     */
    private function sessions(TicketEvent $event, Collection $paid, Collection $courtesy): array
    {
        $entry = fn (Collection $c) => $c->reject(fn (Ticket $t) => $t->isSeat());
        $paid = $entry($paid);
        $courtesy = $entry($courtesy);
        $left = $this->inventory->capacityLeftByDay($event);

        $row = function (?TicketEventDay $day, string $label) use ($paid, $courtesy, $left) {
            $in = fn (Ticket $t) => $day === null || TicketType::daysOverlap($t->type?->ticket_event_day_id, $day->id);
            $p = $paid->filter($in);
            $c = $courtesy->filter($in);
            $entered = fn (Collection $g) => $day === null
                ? $g->where('status', Ticket::STATUS_USED)->count()
                : $g->filter(fn (Ticket $t) => $t->checkins->contains('day_key', $day->id))->count();

            return [
                'label' => $label,
                'hours' => $day?->timeLabel(),
                'closed' => $day ? now()->greaterThanOrEqualTo($day->ends_at) : false,
                'paid' => $p->count(),
                'courtesy' => $c->count(),
                'paid_used' => $entered($p),
                'courtesy_used' => $entered($c),
                'net' => round((float) $p->sum('amount'), 2),
                'left' => $left === null ? null : ($left[$day?->id ?? 0] ?? null),
            ];
        };

        if (! $event->hasDays()) {
            return [['date' => null, 'label' => 'Evento', 'rows' => [$row(null, $event->datesLabel())]]];
        }

        return $event->days->groupBy(fn (TicketEventDay $d) => $d->dateKey())
            ->map(fn (Collection $days, string $date) => [
                'date' => $date,
                'label' => $days->first()->weekdayDate() . ($days->count() > 1 ? " · {$days->count()} sessões" : ''),
                'rows' => $days->map(fn (TicketEventDay $d) => $row($d, $days->count() > 1 ? ($d->name ?: $d->timeLabel()) : $d->label()))->values()->all(),
            ])->values()->all();
    }

    /**
     * Vendas por dia: pagos pelo pagamento do pedido, cortesias pela emissão.
     * Os dias sem nada entre o primeiro e o último vêm com zero.
     *
     * @return list<array{date: string, paid: int, courtesy: int, amount: float}>
     */
    private function series(Collection $paid, Collection $courtesy): array
    {
        $when = fn (Ticket $t) => ($t->order->paid_at ?? $t->order->created_at ?? $t->created_at)->toDateString();
        $p = $paid->groupBy($when);
        $c = $courtesy->groupBy($when);
        $keys = $p->keys()->merge($c->keys());

        if ($keys->isEmpty()) {
            return [];
        }

        $day = Carbon::parse($keys->min());
        $last = Carbon::parse($keys->max());
        if ($day->diffInDays($last) > self::MAX_DAYS) {
            $day = $last->copy()->subDays(self::MAX_DAYS);
        }

        $series = [];
        for (; $day->lte($last); $day->addDay()) {
            $key = $day->toDateString();
            $series[] = [
                'date' => $key,
                'paid' => $p->get($key, collect())->count(),
                'courtesy' => $c->get($key, collect())->count(),
                'amount' => round((float) $p->get($key, collect())->sum('amount'), 2),
            ];
        }

        return $series;
    }

    /**
     * Por tipo (e lote): pagos de sócio, de não sócio, cortesias e o líquido.
     * Lote sem venda também aparece, para ver o que encalhou.
     *
     * @return list<array<string, mixed>>
     */
    private function types(TicketEvent $event, Collection $paid, Collection $courtesy): array
    {
        $rows = [];
        foreach ($event->types as $type) {
            foreach ($type->lots as $lot) {
                $p = $paid->where('ticket_lot_id', $lot->id);
                $rows[] = [
                    'type' => $type->fullName(),
                    'lot' => $lot->name,
                    'quantity' => $lot->quantity,
                    'member' => $p->where('price_kind', TicketLot::PRICE_MEMBER)->count(),
                    'non_member' => $p->where('price_kind', TicketLot::PRICE_NON_MEMBER)->count(),
                    'courtesy' => $courtesy->where('ticket_lot_id', $lot->id)->count(),
                    'net' => round((float) $p->sum('amount'), 2),
                ];
            }
        }

        return $rows;
    }
}
