<?php

namespace Tests\Feature\Tickets;

use App\Exceptions\ConfirmationRequired;
use App\Exceptions\TicketException;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketEventDay;
use App\Models\Ticket\TicketType;
use App\Models\User;
use App\Services\Ticket\TicketBuyer;
use App\Services\Ticket\TicketEventDashboard;
use App\Services\Ticket\TicketInventory;
use App\Services\Ticket\TicketOrderService;
use App\Services\Ticket\TicketPresenter;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsTickets;
use Tests\Concerns\CreatesTicketSchema;
use Tests\TestCase;

/**
 * Correções depois do primeiro evento (Clínica de Tênis, 20–21/11/2026):
 * sessões no mesmo dia, a diária que vende até o fim da sessão, o código
 * `YY-NNNNN` e o dashboard do evento com pagos e cortesias separados.
 */
class TicketSessionsTest extends TestCase
{
    use CreatesTicketSchema;
    use BuildsTickets;

    private TicketEvent $event;
    private TicketEventDay $friday;
    private TicketEventDay $morning;
    private TicketEventDay $afternoon;
    private TicketType $fridayType;
    private TicketType $morningType;
    private TicketType $afternoonType;
    private User $staff;
    private TicketOrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['tickets.checkin_hours_before' => 3, 'services.api.token' => 'token-de-teste']);

        $this->createTicketSchema();
        $this->fakeIntegrations();

        $first = now()->addDays(10)->setTime(18, 0);
        $saturday = $first->copy()->addDay();
        $this->event = $this->ticketEvent([
            'title' => 'Clínica de Tênis 2026',
            'starts_at' => $first,
            'ends_at' => $saturday->copy()->setTime(17, 0),
            'sales_ends_at' => $saturday->copy()->setTime(17, 0),
        ]);
        $this->friday = $this->event->days()->create(['starts_at' => $first, 'ends_at' => $first->copy()->setTime(20, 0)]);
        $this->morning = $this->event->days()->create(['starts_at' => $saturday->copy()->setTime(9, 0), 'ends_at' => $saturday->copy()->setTime(10, 30)]);
        $this->afternoon = $this->event->days()->create(['starts_at' => $saturday->copy()->setTime(10, 30), 'ends_at' => $saturday->copy()->setTime(12, 0)]);

        $this->fridayType = $this->ticketType($this->event, 'Clínica', ['ticket_event_day_id' => $this->friday->id]);
        $this->morningType = $this->ticketType($this->event, 'Clínica', ['ticket_event_day_id' => $this->morning->id]);
        $this->afternoonType = $this->ticketType($this->event, 'Clínica', ['ticket_event_day_id' => $this->afternoon->id]);
        foreach ([$this->fridayType, $this->morningType, $this->afternoonType] as $type) {
            $this->ticketLot($type);
        }

        $this->staff = $this->makeUser('Social');
        $this->joinSector($this->staff, 'TI');
        $this->orders = app(TicketOrderService::class);
    }

    private function buy(TicketType $type, int $index = 0)
    {
        return $this->orders->create($this->event->fresh(), TicketBuyer::guest(self::GUEST_CPFS[$index], 'Comprador', 'c@teste.local', null), [$this->holder($type->id, $index)]);
    }

    private function reasonOf(callable $call): string
    {
        try {
            $call();
        } catch (TicketException $e) {
            return $e->reason;
        }
        $this->fail('Esperava TicketException.');
    }

    public function test_varios_dias_na_mesma_data_sao_sessoes_com_horario_no_rotulo(): void
    {
        $friday = $this->friday->fresh();
        $morning = $this->morning->fresh();

        $this->assertFalse($friday->isSession());
        $this->assertTrue($morning->isSession());
        $this->assertStringNotContainsString('18:00', $friday->label());
        $this->assertStringEndsWith('· 09:00–10:30', $morning->label());
        $this->assertSame($morning->dateKey(), $this->afternoon->fresh()->dateKey());

        $json = app(TicketPresenter::class)->event($this->event->fresh());
        $this->assertCount(2, $json['dates']);
        $this->assertSame([$this->morning->id, $this->afternoon->id], $json['dates'][1]['days']);
        $this->assertTrue($json['days'][1]['is_session']);
        $this->assertSame('09:00–10:30', $json['days'][1]['time_label']);

        // Sessões grudadas (fim de uma = início da outra) não cruzam; a mesma
        // pessoa compra duas sessões do mesmo dia.
        $order = $this->orders->create($this->event->fresh(), TicketBuyer::guest(self::GUEST_CPFS[0], 'Comprador', 'c@teste.local', null), [
            $this->holder($this->morningType->id, 0), $this->holder($this->afternoonType->id, 0),
        ]);
        $this->assertCount(2, $order->tickets);

        $this->actingAs($this->staff)->get(route('tickets.show', $this->event))
            ->assertOk()->assertSee('Dias e sessões')->assertSee('2 sessões');
    }

    /** O caso real: ingresso da sessão de sexta comprado no sábado de madrugada. */
    public function test_diaria_vende_ate_o_fim_da_sessao(): void
    {
        // Durante a sessão ainda vende (decisão: até o fim, não até o início).
        $this->travelTo($this->friday->starts_at->copy()->addMinutes(30));
        $this->assertCount(1, $this->buy($this->fridayType, 0)->tickets);

        $this->travelTo($this->friday->ends_at->copy()->addHours(4));
        $this->assertSame(TicketException::SESSION_CLOSED, $this->reasonOf(fn () => $this->buy($this->fridayType, 1)));
        // As sessões de sábado continuam à venda.
        $this->assertCount(1, $this->buy($this->morningType, 1)->tickets);

        $rows = collect(app(TicketInventory::class)->summary($this->event->fresh()))->keyBy(fn ($r) => $r['type']->id);
        $this->assertTrue($rows[$this->fridayType->id]['session_closed']);
        $this->assertNull($rows[$this->fridayType->id]['lot']);
        $this->assertFalse($rows[$this->morningType->id]['session_closed']);

        $api = $this->withHeaders(['Authorization' => 'Bearer token-de-teste', 'Accept' => 'application/json'])->getJson("/api/tickets/events/{$this->event->id}")->assertOk();
        $friday = collect($api->json('types'))->firstWhere('id', $this->fridayType->id);
        $this->assertTrue($friday['session_closed']);
        $this->assertFalse($friday['available']);

        // No balcão é aviso (a cortesia atrasada costuma ser engano).
        try {
            $this->orders->issueAtCounter($this->event->fresh(), TicketBuyer::guest(self::GUEST_CPFS[2], 'Comprador', null, null), [$this->holder($this->fridayType->id, 2)], $this->staff, TicketOrderService::ISSUE_COURTESY);
            $this->fail('Esperava aviso de sessão encerrada.');
        } catch (ConfirmationRequired $e) {
            $this->assertStringContainsString('a sessão já terminou', implode(' ', $e->warnings));
        }
    }

    public function test_pagamento_tardio_depois_do_fim_da_sessao_e_recusado(): void
    {
        $this->travelTo($this->friday->ends_at->copy()->subMinutes(5));
        $order = $this->buy($this->fridayType, 0);

        $this->travelTo($this->friday->ends_at->copy()->addHour());
        try {
            $this->orders->pay($order->fresh(), ['payment_method' => 'credit', 'paid_amount' => (float) $order->total, 'payment_integration_id' => 'tid-1']);
            $this->fail('Esperava hold_expired.');
        } catch (TicketException $e) {
            $this->assertSame(TicketException::HOLD_EXPIRED, $e->reason);
        }
    }

    public function test_codigo_tem_as_iniciais_do_evento_e_cinco_numeros(): void
    {
        $this->assertSame('CT', Ticket::codePrefix('Clínica de Tênis 2026'));
        $this->assertSame('FP', Ticket::codePrefix('Festa dos Pais'));
        $this->assertSame('BC', Ticket::codePrefix('Baile de Carnaval'));
        $this->assertSame('RE', Ticket::codePrefix('Réveillon'));
        $this->assertSame('NJ', Ticket::codePrefix('Noite e Jazz da Piscina'));
        $this->assertSame('XX', Ticket::codePrefix('2026'));

        $ticket = $this->buy($this->morningType)->tickets->sole();
        $this->assertMatchesRegularExpression('/^CT-[0-9]{5}$/', $ticket->code);

        $this->assertSame('CT-48291', Ticket::normalizeCode(' ct 48291 '));
        $this->assertSame('CT-48291', Ticket::normalizeCode('CT48291'));
        $this->assertTrue(Ticket::isCodeNumber('48291'));
        $this->assertFalse(Ticket::isCodeNumber('4829'));
        // O formato antigo continua.
        $this->assertSame('ING-AB23CD45', Ticket::normalizeCode('ing-ab23cd45'));
    }

    public function test_dashboard_separa_pagos_e_cortesias(): void
    {
        $this->buy($this->morningType, 0);
        $this->orders->issueAtCounter($this->event->fresh(), TicketBuyer::guest(self::GUEST_CPFS[1], 'Comprador', null, null),
            [$this->holder($this->afternoonType->id, 1), $this->holder($this->afternoonType->id, 2)], $this->staff, TicketOrderService::ISSUE_COURTESY);

        $data = app(TicketEventDashboard::class)->build($this->event->fresh());
        $this->assertSame(0, $data['paid']['count']); // pedido do site ainda pendente

        $order = Ticket::where('ticket_type_id', $this->morningType->id)->first()->order;
        $this->orders->pay($order, ['payment_method' => 'credit', 'paid_amount' => (float) $order->total, 'payment_integration_id' => 'tid-2']);

        $data = app(TicketEventDashboard::class)->build($this->event->fresh());
        $this->assertSame(1, $data['paid']['count']);
        $this->assertSame(2, $data['courtesy']['count']);
        $this->assertEqualsWithDelta(66.7, $data['courtesy']['share'], 0.1);
        $this->assertSame(['used' => 0, 'total' => 2], $data['entries']['courtesy']);
        $saturday = $data['sessions'][1];
        $this->assertSame([1, 0], [$saturday['rows'][0]['paid'], $saturday['rows'][0]['courtesy']]);
        $this->assertSame([0, 2], [$saturday['rows'][1]['paid'], $saturday['rows'][1]['courtesy']]);

        $this->actingAs($this->staff)->get(route('tickets.dashboard', $this->event))
            ->assertOk()->assertSee('Ingressos pagos')->assertSee('Cortesias')->assertSee('Por dia e sessão');

        $outsider = $this->makeUser('Sem acesso');
        $this->actingAs($outsider)->get(route('tickets.dashboard', $this->event))->assertForbidden();
    }
}
