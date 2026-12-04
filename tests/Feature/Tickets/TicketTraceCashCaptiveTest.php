<?php

namespace Tests\Feature\Tickets;

use App\Authorization\Permissions as P;
use App\Exceptions\TicketException;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketMap;
use App\Models\Ticket\TicketOrder;
use App\Models\Ticket\TicketOrderLog;
use App\Models\Ticket\TicketSeat;
use App\Models\Ticket\TicketSeatHold;
use App\Models\Ticket\TicketType;
use App\Models\User;
use App\Providers\Services\JwtService;
use App\Services\Ticket\TicketBuyer;
use App\Services\Ticket\TicketCaptiveService;
use App\Services\Finance\CashReport;
use App\Services\Ticket\TicketOrderService;
use App\Services\Ticket\TicketSeatService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsTickets;
use Tests\Concerns\CreatesFinanceSchema;
use Tests\Concerns\CreatesTicketSchema;
use Tests\TestCase;

/**
 * Rastreio, caixa, impressão térmica, cortesia sem CPF e mesa cativa (F14–F17):
 * toda ação do pedido vai para o histórico com quem fez; o caixa soma por
 * pessoa, dia e forma de pagamento (cada um vê o próprio, o financeiro vê
 * todos); a impressão conta a via; a cortesia de não sócio sai sem CPF, até
 * em quantidade; a mesa cativa só vende para a matrícula até a liberação.
 */
class TicketTraceCashCaptiveTest extends TestCase
{
    use CreatesTicketSchema;
    use BuildsTickets;
    use CreatesFinanceSchema;

    private const CPF_ANA = '39053344705';
    private const CPF_BIA = '16899535009';

    private string $token = 'token-de-teste';
    private User $staff;
    private TicketEvent $event;
    private TicketType $pista;
    private TicketType $mesa;
    private TicketMap $map;
    /** @var array<string, TicketSeat> */
    private array $seats = [];
    private TicketOrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.api.token' => $this->token, 'services.jwt.secret' => 'segredo-de-teste']);

        $this->createTicketSchema();
        // O Caixa junta as três origens (FinanceLedger).
        $this->createFinanceSchema();
        $this->fakeIntegrations();

        $this->staff = $this->makeUser('Secretaria');
        $this->joinSector($this->staff, 'TI');

        $this->event = $this->ticketEvent(['capacity' => 100]);
        $this->pista = $this->ticketType($this->event, 'Pista');
        $this->ticketLot($this->pista);

        $this->map = $this->event->maps()->create(['name' => 'Mesas']);
        foreach (['M1', 'M2', 'M3'] as $i => $label) {
            $this->seats[$label] = $this->map->seats()->create(['label' => $label, 'x' => 100 + $i * 60, 'y' => 200, 'places' => 4]);
        }
        $this->mesa = $this->ticketType($this->event, 'Mesa', ['ticket_map_id' => $this->map->id]);
        $this->ticketLot($this->mesa, ['price_member' => 200, 'price_non_member' => 300]);

        $this->orders = app(TicketOrderService::class);
    }

    private function userWith(array $permissions, string $name): User
    {
        $user = $this->makeUser($name);
        foreach ($permissions as $permission) {
            DB::table('model_has_permissions')->insert([
                'permission_id' => DB::table('permissions')->where('name', $permission)->value('id'),
                'model_type' => 'App\\Models\\User',
                'model_id' => $user->id,
            ]);
        }
        $user->forgetAccess();

        return $user;
    }

    private function guest(int $index = 0): TicketBuyer
    {
        return TicketBuyer::guest(self::GUEST_CPFS[$index], 'Comprador ' . $index, "c{$index}@x.local", null);
    }

    private function sell(User $user, string $method, int $holder = 0): TicketOrder
    {
        return $this->orders->issueAtCounter($this->event, $this->guest($holder), [$this->holder($this->pista->id, $holder)], $user, TicketOrderService::ISSUE_EXTERNAL, ['payment_method' => $method]);
    }

    private function memberHeaders(string $cpf): array
    {
        return ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json',
            'Session' => (new JwtService())->generateToken(['username' => $cpf, 'exp' => time() + 3600])];
    }

    /* ------------------------------------------------------------ rastreio */

    public function test_historico_grava_quem_fez_cada_acao(): void
    {
        $order = $this->sell($this->staff, 'manual_cash');
        $ticket = $order->tickets->sole();

        $this->orders->changeHolder($ticket, 'Outra Pessoa', self::GUEST_CPFS[2], $this->staff);
        $this->orders->cancelTicket($ticket->fresh(), $this->staff, 'desistiu');

        $actions = TicketOrderLog::where('ticket_order_id', $order->id)->orderBy('id')->pluck('action')->all();
        $this->assertSame([TicketOrderLog::CREATED, TicketOrderLog::PAID_MANUAL, TicketOrderLog::HOLDER_CHANGED, TicketOrderLog::CANCELLED], $actions);
        $this->assertTrue(TicketOrderLog::where('ticket_order_id', $order->id)->get()->every(fn ($log) => $log->user_id === $this->staff->id));

        $paid = TicketOrderLog::where('action', TicketOrderLog::PAID_MANUAL)->sole();
        $this->assertSame('Dinheiro', $paid->details['method_label']);
        $this->assertStringContainsString('Outra Pessoa', TicketOrderLog::where('action', TicketOrderLog::HOLDER_CHANGED)->sole()->summary());

        // Pedido do site: sem usuário ("Site"); troca de lugar também vai para o histórico.
        $site = $this->orders->create($this->event, $this->guest(1), [$this->holder($this->mesa->id, 1) + ['seat_id' => $this->seats['M1']->id]]);
        $this->assertNull(TicketOrderLog::where('ticket_order_id', $site->id)->sole()->user_id);
        app(TicketSeatService::class)->changeSeat($site->tickets->sole(), $this->seats['M2'], $this->staff);
        $this->assertSame(['from' => 'M1', 'to' => 'M2'], TicketOrderLog::where('action', TicketOrderLog::SEAT_CHANGED)->sole()->details);

        $this->actingAs($this->staff)->get(route('tickets.orders.show', $order))->assertOk()
            ->assertSee('Histórico')->assertSee('Pagamento recebido (baixa manual)')->assertSee('Titular trocado');
    }

    public function test_lista_de_pedidos_filtra_por_quem_vendeu(): void
    {
        $other = $this->userWith([P::INGRESSOS_VENDAS, P::INGRESSOS_PAGAMENTOS_BAIXA_MANUAL], 'Caixa Dois');
        $mine = $this->sell($this->staff, 'manual_cash', 0);
        $theirs = $this->sell($other, 'manual_pix', 1);

        $this->actingAs($this->staff)->get(route('tickets.orders.index', [$this->event, 'vendedor' => $other->id]))->assertOk()
            ->assertSee('#' . $theirs->id)->assertDontSee('#' . $mine->id . '<', false);
        $this->actingAs($this->staff)->get(route('tickets.orders.index', [$this->event, 'vendedor' => 'site']))->assertOk()
            ->assertDontSee('#' . $theirs->id . '<', false);
    }

    /* --------------------------------------------------------------- caixa */

    public function test_caixa_soma_por_pessoa_dia_e_forma(): void
    {
        $other = $this->userWith([P::INGRESSOS_VENDAS, P::INGRESSOS_PAGAMENTOS_BAIXA_MANUAL], 'Caixa Dois');
        $this->sell($this->staff, 'manual_cash', 0);
        $this->sell($this->staff, 'manual_pix', 1);
        $cancelled = $this->sell($other, 'manual_cash', 2);
        $this->orders->cancelTicket($cancelled->tickets->sole(), $other, 'erro');
        $this->orders->issueAtCounter($this->event, $this->guest(3), [$this->holder($this->pista->id, 3)], $this->staff, TicketOrderService::ISSUE_COURTESY);

        $report = app(CashReport::class)->report(Carbon::today(), Carbon::today());
        $mine = $report['sellers'][$this->staff->id];
        $this->assertSame(160.0, $mine['total']);
        $this->assertSame(80.0, $mine['methods']['manual_cash']);
        $this->assertSame(80.0, $mine['methods']['manual_pix']);
        $this->assertSame(1, $mine['courtesies']);
        $theirs = $report['sellers'][$other->id];
        $this->assertSame(80.0, $theirs['total']);
        $this->assertSame(1, $theirs['cancelled']);
        $this->assertSame(240.0, $report['totals']['total']);
        $this->assertNotNull($report['site']);

        // Ontem: nada.
        $this->assertSame([], app(CashReport::class)->report(Carbon::yesterday(), Carbon::yesterday())['days']);

        // Quem só vende vê o próprio caixa, mesmo pedindo o de outra pessoa; o financeiro vê todos.
        $this->actingAs($other)->get(route('finance.cash.index', ['pessoa' => $this->staff->id]))->assertOk()
            ->assertSee('Caixa Dois')->assertDontSee('Secretaria</td>', false)->assertDontSee('Site (eRede)');
        $finance = $this->userWith([P::INGRESSOS_CAIXA_TODOS], 'Financeiro');
        $this->actingAs($finance)->get(route('finance.cash.index'))->assertOk()->assertSee('Secretaria')->assertSee('Caixa Dois')->assertSee('Site (eRede)');
        $this->actingAs($finance)->get(route('finance.cash.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $csv = $this->actingAs($finance)->get(route('finance.cash.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Dinheiro', $csv);
        $this->assertStringContainsString('Cancelamento', $csv);

        $nobody = $this->userWith([P::INGRESSOS_CHECKIN], 'Portaria');
        $this->actingAs($nobody)->get(route('finance.cash.index'))->assertForbidden();
    }

    /* ----------------------------------------------------------- impressão */

    public function test_impressao_termica_conta_a_via(): void
    {
        $order = $this->sell($this->staff, 'manual_cash');

        $this->actingAs($this->staff)->post(route('tickets.orders.print', $order))->assertOk()
            ->assertSee($order->tickets->sole()->code)->assertSee('72mm', false)->assertDontSee('2ª VIA');
        $this->actingAs($this->staff)->post(route('tickets.orders.print', $order))->assertOk()->assertSee('2ª VIA');

        $this->assertSame(2, $order->tickets->sole()->fresh()->print_count);
        $this->assertSame(2, TicketOrderLog::where('action', TicketOrderLog::PRINTED)->count());

        // Pendente não imprime.
        $pending = $this->orders->create($this->event, $this->guest(1), [$this->holder($this->pista->id, 1)]);
        $this->actingAs($this->staff)->post(route('tickets.orders.print', $pending))->assertSessionHasErrors('order');
    }

    /* ------------------------------------------------- cortesia sem CPF */

    public function test_cortesias_em_quantidade_sem_cpf(): void
    {
        // 30 de uma vez, sem CPF de ninguém: o limite por pedido (4) não vale para a cortesia em quantidade.
        $this->actingAs($this->staff)->post(route('tickets.issue.store', $this->event), [
            'mode' => TicketOrderService::ISSUE_COURTESY,
            'buyer_kind' => 'guest',
            'buyer_name' => 'Patrocinador X',
            'courtesy_format' => 'batch',
            'batch_type_id' => $this->pista->id,
            'batch_quantity' => 30,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = TicketOrder::where('buyer_name', 'Patrocinador X')->sole();

        $this->assertNull($order->buyer_cpf);
        $this->assertTrue($order->courtesy);
        $this->assertSame(30, $order->tickets()->count());
        $this->assertSame(30, $order->tickets()->whereNull('holder_cpf')->where('holder_name', 'Cortesia')->where('status', Ticket::STATUS_VALID)->count());

        // PDF para baixar e impressão térmica, sem a linha do CPF.
        $this->actingAs($this->staff)->get(route('tickets.orders.pdf', $order))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->staff)->post(route('tickets.orders.print', $order))->assertOk()->assertDontSee('CPF</div>', false);

        // Entra pelo código, uma vez.
        $code = $order->tickets()->first()->code;
        $this->assertCount(1, app(\App\Services\Ticket\TicketCheckinService::class)->find($code));

        // Mesa não sai em quantidade; não sócio pago continua exigindo CPF.
        $this->expectException(TicketException::class);
        $this->orders->batchItems($this->event, $this->mesa->id, 2);
    }

    public function test_cortesia_nominal_de_nao_socio_aceita_sem_cpf_e_venda_nao(): void
    {
        $order = $this->orders->issueAtCounter($this->event, TicketBuyer::guest(null, 'Imprensa', null, null), [
            ['type_id' => $this->pista->id, 'holder_name' => 'Repórter Um', 'holder_cpf' => ''],
            ['type_id' => $this->pista->id, 'holder_name' => '', 'holder_cpf' => ''],
            $this->holder($this->pista->id, 0),
        ], $this->staff, TicketOrderService::ISSUE_COURTESY);

        $this->assertSame(['Repórter Um', 'Cortesia', 'Convidado 1'], $order->tickets->pluck('holder_name')->all());
        $this->assertSame([null, null, self::GUEST_CPFS[0]], $order->tickets->pluck('holder_cpf')->all());

        try {
            $this->orders->issueAtCounter($this->event, TicketBuyer::guest(null, 'Sem CPF', null, null), [$this->holder($this->pista->id, 1)], $this->staff, TicketOrderService::ISSUE_EXTERNAL, ['payment_method' => 'manual_cash']);
            $this->fail('Venda sem CPF de quem compra devia recusar.');
        } catch (TicketException $e) {
            $this->assertSame(TicketException::INVALID_HOLDER, $e->reason);
        }

        $this->expectException(TicketException::class);
        $this->orders->issueAtCounter($this->event, $this->guest(1), [['type_id' => $this->pista->id, 'holder_name' => 'Fulano', 'holder_cpf' => '']], $this->staff, TicketOrderService::ISSUE_EXTERNAL, ['payment_method' => 'manual_cash']);
    }

    /* --------------------------------------------------------- mesa cativa */

    public function test_mesa_cativa_so_vende_para_a_matricula_ate_liberar(): void
    {
        $this->member(self::CPF_ANA, 'Ana Souza', '1001');
        $this->member(self::CPF_BIA, 'Bia Lima', '2002');
        $this->event->update(['captive_release_days' => 5]);

        // Cadastro pela tela: a matrícula vem com o nome do titular do MultiClubes.
        $this->actingAs($this->staff)->post(route('tickets.maps.captives.store', [$this->event, $this->map]), ['seat_id' => $this->seats['M1']->id, 'captive_title' => '9999'])
            ->assertSessionHasErrors('captive_title');
        $this->actingAs($this->staff)->post(route('tickets.maps.captives.store', [$this->event, $this->map]), ['seat_id' => $this->seats['M1']->id, 'captive_title' => '1001'])
            ->assertRedirect();
        $seat = $this->seats['M1']->fresh();
        $this->assertSame('1001', $seat->captive_title);
        $this->assertSame('Ana Souza', $seat->captive_name);

        // No mapa: cativa para os outros, livre para a matrícula.
        $public = $this->getJson("/api/tickets/events/{$this->event->id}/maps/{$this->map->id}", ['Authorization' => 'Bearer ' . $this->token])->assertOk();
        $this->assertSame('captive', collect($public->json('seats'))->firstWhere('label', 'M1')['status']);
        $mine = $this->withHeaders($this->memberHeaders(self::CPF_ANA))->getJson("/api/tickets/events/{$this->event->id}/maps/{$this->map->id}/member")->assertOk();
        $m1 = collect($mine->json('seats'))->firstWhere('label', 'M1');
        $this->assertSame('free', $m1['status']);
        $this->assertTrue($m1['captive_mine']);

        // Outra matrícula no site: recusa. No balcão: aviso que pede confirmação.
        $this->withHeaders($this->memberHeaders(self::CPF_BIA))->postJson("/api/tickets/events/{$this->event->id}/orders", ['tickets' => [['type_id' => $this->mesa->id, 'seat_id' => $seat->id]]])
            ->assertStatus(422)->assertJsonPath('reason', TicketException::SEAT_CAPTIVE);
        try {
            $this->orders->issueAtCounter($this->event, $this->guest(0), [$this->holder($this->mesa->id, 0) + ['seat_id' => $seat->id]], $this->staff, TicketOrderService::ISSUE_COURTESY);
            $this->fail('Esperava a confirmação no balcão.');
        } catch (\App\Exceptions\ConfirmationRequired $e) {
            $this->assertStringContainsString('matrícula 1001', implode(' ', $e->warnings));
        }

        // A matrícula compra.
        $this->withHeaders($this->memberHeaders(self::CPF_ANA))->postJson("/api/tickets/events/{$this->event->id}/orders", ['tickets' => [['type_id' => $this->mesa->id, 'seat_id' => $seat->id]]])
            ->assertCreated()->assertJsonPath('tickets.0.seat.label', 'M1');

        $this->actingAs($this->staff)->get(route('tickets.maps.captives.index', [$this->event, $this->map]))->assertOk()
            ->assertSee('Ana Souza')->assertSee('Comprada pelo dono');
    }

    public function test_cativa_de_nao_socio_so_nome_vende_so_no_balcao_com_confirmacao(): void
    {
        $api = ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'];

        // Cadastro pela tela: não sócio só com o nome (sem nome recusa).
        $store = fn (array $data) => $this->actingAs($this->staff)->post(route('tickets.maps.captives.store', [$this->event, $this->map]), ['seat_id' => $this->seats['M1']->id, 'kind' => 'guest'] + $data);
        $store([])->assertSessionHasErrors('captive_name');
        $store(['captive_name' => '  José   Lima '])->assertRedirect()->assertSessionHas('success');
        $seat = $this->seats['M1']->fresh();
        $this->assertNull($seat->captive_title);
        $this->assertSame('José Lima', $seat->captive_name);
        $this->assertTrue($seat->isGuestCaptive());

        // Site: "mesa reservada" para todos, sem o nome; o pedido recusa sem a palavra "cativa".
        $public = $this->withHeaders($api)->getJson("/api/tickets/events/{$this->event->id}/maps/{$this->map->id}")->assertOk();
        $this->assertSame('captive', collect($public->json('seats'))->firstWhere('label', 'M1')['status']);
        $this->assertStringNotContainsString('José', $public->getContent());
        $refused = $this->withHeaders($api)->postJson("/api/tickets/events/{$this->event->id}/guest-orders", [
            'buyer' => ['cpf' => self::GUEST_CPFS[0], 'name' => 'José Lima', 'email' => 'jose@x.local'],
            'tickets' => [$this->holder($this->mesa->id, 0) + ['seat_id' => $seat->id]],
        ])->assertStatus(422)->assertJsonPath('reason', TicketException::SEAT_CAPTIVE);
        $this->assertStringContainsString('mesa reservada', $refused->json('message'));
        $this->assertStringNotContainsStringIgnoringCase('cativa', $refused->json('message'));

        // Balcão: aviso que pede confirmação (diz de quem é); confirmado, vende.
        $sell = fn (bool $force) => $this->orders->issueAtCounter($this->event, $this->guest(0), [$this->holder($this->mesa->id, 0) + ['seat_id' => $seat->id]], $this->staff, TicketOrderService::ISSUE_EXTERNAL, ['payment_method' => 'manual_cash'], force: $force);
        try {
            $sell(false);
            $this->fail('Esperava a confirmação no balcão.');
        } catch (\App\Exceptions\ConfirmationRequired $e) {
            $this->assertStringContainsString('não sócio José Lima', implode(' ', $e->warnings));
        }
        $order = $sell(true);
        $this->assertSame($seat->id, $order->tickets->sole()->ticket_seat_id);

        $this->actingAs($this->staff)->get(route('tickets.maps.captives.index', [$this->event, $this->map]))->assertOk()
            ->assertSee('José Lima')->assertSee('não sócio (só no balcão)')->assertSee('Comprada pelo dono');
    }

    public function test_cativa_de_socio_vende_no_balcao_com_confirmacao_e_site_nao_diz_cativa(): void
    {
        $this->seats['M1']->update(['captive_title' => '1001', 'captive_name' => 'Ana Souza']);
        $this->assertFalse($this->seats['M1']->fresh()->isGuestCaptive());

        $refused = $this->withHeaders(['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'])->postJson("/api/tickets/events/{$this->event->id}/guest-orders", [
            'buyer' => ['cpf' => self::GUEST_CPFS[0], 'name' => 'Quem Compra', 'email' => 'q@x.local'],
            'tickets' => [$this->holder($this->mesa->id, 0) + ['seat_id' => $this->seats['M1']->id]],
        ])->assertStatus(422)->assertJsonPath('reason', TicketException::SEAT_CAPTIVE);
        $this->assertStringNotContainsStringIgnoringCase('cativa', $refused->json('message'));
        $this->assertStringNotContainsString('Ana', $refused->json('message'));

        // No balcão (04/12/2026): aviso com o dono; confirmado, vende a outra pessoa.
        $sell = fn (bool $force) => $this->orders->issueAtCounter($this->event, $this->guest(0), [$this->holder($this->mesa->id, 0) + ['seat_id' => $this->seats['M1']->id]], $this->staff, TicketOrderService::ISSUE_COURTESY, force: $force);
        try {
            $sell(false);
            $this->fail('Esperava a confirmação no balcão.');
        } catch (\App\Exceptions\ConfirmationRequired $e) {
            $this->assertStringContainsString('matrícula 1001 (Ana Souza)', implode(' ', $e->warnings));
            $this->assertStringContainsString('confirme a venda para outra pessoa', implode(' ', $e->warnings));
        }
        $this->assertSame($this->seats['M1']->id, $sell(true)->tickets->sole()->ticket_seat_id);

        $this->actingAs($this->staff)->get(route('tickets.maps.captives.index', [$this->event, $this->map]))->assertOk()
            ->assertSee('Vendida a outra pessoa');
    }

    public function test_mesas_fora_do_desenho_saem_em_ordem_natural(): void
    {
        $this->assertSame(['M1', 'm2', 'M3', 'M10', 'M12'], \App\Models\Ticket\TicketSeat::sortByLabel(collect(['M12', 'M10', 'M3', 'm2', 'M1']))->all());

        foreach (['M10', 'M2', 'M11'] as $label) {
            $this->seats[$label] ??= $this->map->seats()->create(['label' => $label, 'x' => 400, 'y' => 300, 'places' => 4]);
        }
        foreach (['M10', 'M2', 'M11', 'M1'] as $label) {
            $this->seats[$label]->update(['captive_name' => 'Pessoa ' . $label]);
        }

        $html = $this->actingAs($this->staff)->get(route('tickets.maps.captives.index', [$this->event, $this->map]))->assertOk()->getContent();
        $this->assertTrue(strpos($html, 'Pessoa M1<') < strpos($html, 'Pessoa M2<') && strpos($html, 'Pessoa M2<') < strpos($html, 'Pessoa M10<') && strpos($html, 'Pessoa M10<') < strpos($html, 'Pessoa M11<'), 'Cativas fora da ordem M1, M2, M10, M11.');

        $labels = collect($this->getJson("/api/tickets/events/{$this->event->id}/maps/{$this->map->id}", ['Authorization' => 'Bearer ' . $this->token])->assertOk()->json('seats'))->pluck('label')->all();
        $this->assertSame(\App\Models\Ticket\TicketSeat::sortByLabel(collect($labels))->all(), $labels);
    }

    public function test_venda_local_mostra_de_quem_e_a_cativa_e_as_cativas_de_quem_compra(): void
    {
        $this->seats['M1']->update(['captive_title' => '1001', 'captive_name' => 'Ana Souza']);
        $this->seats['M3']->update(['captive_name' => 'José Lima']);

        // Mapa do Lara (Vender): o dono vem para o aviso no clique. O do site, não.
        $counter = collect($this->actingAs($this->staff)->getJson(route('tickets.counter.map', [$this->event, $this->map]))->assertOk()->json('seats'))->keyBy('label');
        $this->assertSame('matrícula 1001 (Ana Souza)', $counter['M1']['captive_owner']);
        $this->assertSame('1001', $counter['M1']['captive_title']);
        $this->assertSame('não sócio José Lima', $counter['M3']['captive_owner']);
        $site = collect($this->getJson("/api/tickets/events/{$this->event->id}/maps/{$this->map->id}", ['Authorization' => 'Bearer ' . $this->token])->assertOk()->json('seats'))->keyBy('label');
        $this->assertArrayNotHasKey('captive_owner', $site['M1']);
        $this->assertArrayNotHasKey('captive_name', $site['M3']);

        // As cativas à venda, com o tipo que vende cada uma; vendida, deixa de estar disponível.
        $forSale = collect(app(TicketCaptiveService::class)->forSale($this->event))->keyBy('label');
        $this->assertSame(['M1', 'M3'], $forSale->keys()->all());
        $this->assertSame([['type_id' => $this->mesa->id, 'type' => 'Mesa', 'available' => true]], $forSale['M1']['options']);
        $this->assertTrue($forSale['M3']['guest']);
        $this->orders->issueAtCounter($this->event, $this->guest(0), [$this->holder($this->mesa->id, 0) + ['seat_id' => $this->seats['M3']->id]], $this->staff, TicketOrderService::ISSUE_COURTESY, force: true);
        $this->assertFalse(collect(app(TicketCaptiveService::class)->forSale($this->event))->firstWhere('label', 'M3')['options'][0]['available']);

        // Vender e Emitir levam a lista para a tela.
        $this->actingAs($this->staff)->get(route('tickets.counter.show', $this->event))->assertOk()->assertSee('data-captive-box', false)->assertSee('Ana Souza');
        $this->actingAs($this->staff)->get(route('tickets.issue.create', $this->event))->assertOk()->assertSee('issue-captives', false)->assertSee('Ana Souza');

        // Liberadas: a lista some.
        $this->event->update(['captive_release_days' => 400]);
        $this->assertSame([], app(TicketCaptiveService::class)->forSale($this->event->fresh()));
    }

    public function test_vendida_por_fora_de_mesa_cativa_pede_confirmacao(): void
    {
        $this->seats['M1']->update(['captive_title' => '1001', 'captive_name' => 'Ana Souza']);
        $store = fn (array $extra = []) => $this->actingAs($this->staff)->post(route('tickets.maps.holds.store', [$this->event, $this->map]), ['seats' => 'M1, M2', 'holder_name' => 'Ana Souza', 'member' => '1'] + $extra);

        $this->actingAs($this->staff)->get(route('tickets.maps.holds.index', [$this->event, $this->map]))->assertOk()
            ->assertSee('cativa de matrícula 1001 (Ana Souza)')->assertSee('hold-owner-captives', false);

        $store()->assertSessionHasErrors('confirm_captive');
        $this->assertSame(0, TicketSeatHold::count());
        $this->assertStringContainsString('M1 é mesa cativa de matrícula 1001 (Ana Souza)', session('errors')->first('confirm_captive'));

        $store(['confirm_captive' => '1'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(2, TicketSeatHold::count());
    }

    public function test_vendida_por_fora_lista_so_mesas_livres(): void
    {
        $holds = app(\App\Services\Ticket\TicketSeatHoldService::class);
        foreach (['M4', 'M5'] as $i => $label) {
            $this->seats[$label] = $this->map->seats()->create(['label' => $label, 'x' => 400 + $i * 60, 'y' => 200, 'places' => 4]);
        }
        $this->assertSame([0 => ['M1', 'M2', 'M3', 'M4', 'M5']], $holds->availableLabels($this->event, $this->map));

        // Vendida no Lara, vendida por fora, bloqueada (total ou só local) e desativada saem da lista.
        $this->orders->issueAtCounter($this->event, $this->guest(0), [$this->holder($this->mesa->id, 0) + ['seat_id' => $this->seats['M1']->id]], $this->staff, TicketOrderService::ISSUE_COURTESY);
        $this->actingAs($this->staff)->post(route('tickets.maps.holds.store', [$this->event, $this->map]), ['seats' => 'M2', 'holder_name' => 'Fulano', 'member' => '0'])->assertSessionHasNoErrors();
        $this->seats['M3']->update(['block_mode' => TicketSeat::BLOCK_TOTAL]);
        $this->seats['M4']->update(['active' => false]);
        $this->assertSame([0 => ['M5']], $holds->availableLabels($this->event, $this->map));

        // Bloqueada só no site continua (o Lara vende); a de só local, não.
        $this->seats['M3']->update(['block_mode' => TicketSeat::BLOCK_ONLINE]);
        $this->seats['M5']->update(['block_mode' => TicketSeat::BLOCK_LOCAL]);
        $this->assertSame([0 => ['M3']], $holds->availableLabels($this->event, $this->map));

        // Digitada mesmo assim, o servidor recusa a bloqueada e a desativada.
        $post = fn (string $seat) => $this->actingAs($this->staff)->post(route('tickets.maps.holds.store', [$this->event, $this->map]), ['seats' => $seat, 'holder_name' => 'Fulano', 'member' => '0']);
        $post('M5')->assertSessionHasErrors('seats');
        $this->assertStringContainsString('bloqueada', session('errors')->first('seats'));
        $post('M4')->assertSessionHasErrors('seats');

        $this->actingAs($this->staff)->get(route('tickets.maps.holds.index', [$this->event, $this->map]))->assertOk()
            ->assertSee('<option value="M3">', false)->assertDontSee('<option value="M1">', false)->assertDontSee('<option value="M5">', false);
    }

    public function test_cativa_libera_n_dias_antes_e_pode_ser_tirada(): void
    {
        $this->seats['M2']->update(['captive_title' => '1001', 'captive_name' => 'Ana Souza']);
        $this->seats['M3']->update(['captive_title' => '1001', 'captive_name' => 'Ana Souza']);

        // Sem prazo: segue cativa.
        $this->assertSame('1001', $this->seats['M2']->captiveFor($this->event));

        // Prazo de 30 dias antes de um evento daqui a 20: já liberou.
        $this->actingAs($this->staff)->put(route('tickets.maps.captives.release', [$this->event, $this->map]), ['captive_release_days' => 30])->assertRedirect();
        $this->event->refresh();
        $this->assertTrue($this->event->captivesReleased());
        $order = $this->orders->create($this->event, $this->guest(0), [$this->holder($this->mesa->id, 0) + ['seat_id' => $this->seats['M2']->id]]);
        $this->assertSame($this->seats['M2']->id, $order->tickets->sole()->ticket_seat_id);

        // Tirar a cativa (uma e todas).
        $this->event->update(['captive_release_days' => 1]);
        $this->actingAs($this->staff)->delete(route('tickets.maps.captives.destroy', [$this->event, $this->map, $this->seats['M3']]))->assertRedirect();
        $this->assertNull($this->seats['M3']->fresh()->captive_title);
        $this->seats['M1']->update(['captive_title' => '5']);
        $this->actingAs($this->staff)->delete(route('tickets.maps.captives.clear', [$this->event, $this->map]))->assertRedirect();
        $this->assertSame(0, TicketSeat::whereNotNull('captive_title')->count());
    }

    public function test_copiar_o_mapa_leva_as_cativas_com_aviso(): void
    {
        $this->seats['M1']->update(['captive_title' => '1001', 'captive_name' => 'Ana Souza']);
        $this->seats['M2']->update(['captive_name' => 'José Lima']);
        $other = $this->ticketEvent(['title' => 'Réveillon 2027']);

        $this->actingAs($this->staff)->post(route('tickets.maps.store', $other), ['name' => 'Mesas', 'copy_from' => $this->map->id])
            ->assertRedirect()->assertSessionHas('warning');

        $copy = TicketMap::where('ticket_event_id', $other->id)->sole();
        $this->assertSame('1001', $copy->seats()->where('label', 'M1')->value('captive_title'));
        $this->assertSame('José Lima', $copy->seats()->where('label', 'M2')->value('captive_name'));
        $this->assertTrue($copy->seats()->where('label', 'M2')->sole()->isGuestCaptive());
    }
}
