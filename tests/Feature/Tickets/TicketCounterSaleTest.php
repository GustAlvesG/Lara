<?php

namespace Tests\Feature\Tickets;

use App\Authorization\Permissions as P;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketMap;
use App\Models\Ticket\TicketOrder;
use App\Models\Ticket\TicketPayment;
use App\Models\Ticket\TicketSeat;
use App\Models\Ticket\TicketType;
use App\Models\User;
use App\Providers\Services\JwtService;
use App\Services\Finance\CashReport;
use App\Services\Ticket\TicketBuyer;
use App\Services\Ticket\TicketFinanceService;
use App\Services\Ticket\TicketOrderService;
use App\Services\Ticket\TicketSeatLookup;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsTickets;
use Tests\Concerns\CreatesFinanceSchema;
use Tests\Concerns\CreatesTicketSchema;
use Tests\TestCase;

/**
 * Incrementos de 03/12/2026: a permissão "só vender" (`ingressos.vender`) e a
 * tela Vender (quote ao vivo, venda, reimpressão das próprias vendas), o
 * fechamento do dia na térmica, o QR permanente "de quem é esta mesa?", o
 * resumo financeiro do evento e o cálculo do total para o site.
 */
class TicketCounterSaleTest extends TestCase
{
    use CreatesTicketSchema;
    use BuildsTickets;
    use CreatesFinanceSchema;

    private const CPF_ANA = '39053344705';
    private const CPF_BIA = '16899535009';

    private string $token = 'token-de-teste';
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
        config(['services.api.token' => $this->token, 'services.jwt.secret' => 'segredo-de-teste', 'tickets.site_url' => 'https://site.teste']);

        $this->createTicketSchema();
        $this->createFinanceSchema();
        $this->fakeIntegrations();

        // Acontecendo agora: entra no "de quem é esta mesa?" de hoje.
        $this->event = $this->ticketEvent([
            'title' => 'Baile do Hoje',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(5),
            'sales_ends_at' => now()->addHours(4),
            'capacity' => 100,
        ]);
        $this->pista = $this->ticketType($this->event, 'Pista');
        $this->ticketLot($this->pista);

        $this->map = $this->event->maps()->create(['name' => 'Mesas']);
        foreach (['M1', 'M2', 'M12'] as $i => $label) {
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

    private function api(): array
    {
        return ['Authorization' => 'Bearer ' . $this->token, 'Accept' => 'application/json'];
    }

    private function guestSale(array $overrides = []): array
    {
        return array_merge([
            'buyer_kind' => TicketOrder::BUYER_GUEST,
            'buyer_cpf' => self::GUEST_CPFS[0],
            'buyer_name' => 'Carla Compradora',
            'items' => [
                ['type_id' => $this->pista->id, 'holder_name' => 'Carla Compradora', 'holder_cpf' => self::GUEST_CPFS[0]],
                ['type_id' => $this->pista->id, 'holder_name' => 'Davi Convidado', 'holder_cpf' => self::GUEST_CPFS[1]],
            ],
            'payment_method' => 'manual_cash',
            'received' => 200,
            'print' => 1,
        ], $overrides);
    }

    /* ------------------------------------------------------- só vender */

    public function test_atendente_so_vende_e_mexe_so_nas_proprias_vendas(): void
    {
        $clerk = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Um');

        $this->actingAs($clerk)->get(route('tickets.counter.pick'))->assertRedirect(route('tickets.counter.show', $this->event));
        $this->actingAs($clerk)->get(route('tickets.counter.show', $this->event))->assertOk()->assertSee('Vender — Baile do Hoje')->assertSee('Fechamento do dia');

        // Nada da gestão dos pedidos.
        $this->actingAs($clerk)->get(route('tickets.orders.index', $this->event))->assertForbidden();
        $this->actingAs($clerk)->get(route('tickets.issue.create', $this->event))->assertForbidden();

        $this->actingAs($clerk)->post(route('tickets.counter.store', $this->event), $this->guestSale())
            ->assertRedirect(route('tickets.counter.show', $this->event))
            ->assertSessionHas('counter_print');

        $order = TicketOrder::sole();
        $this->assertSame(TicketOrder::STATUS_PAID, $order->status);
        $this->assertSame(160.0, (float) $order->total);
        $this->assertSame($clerk->id, (int) $order->created_by);
        $payment = TicketPayment::sole();
        $this->assertSame($clerk->id, (int) $payment->recorded_by);
        $this->assertStringContainsString('Recebido em dinheiro: R$ 200,00', (string) $payment->manual_notes);

        $this->actingAs($clerk)->post(route('tickets.orders.cancel', $order), ['reason' => 'x'])->assertForbidden();
        $this->actingAs($clerk)->get(route('tickets.orders.show', $order))->assertForbidden();

        // Reimprime a própria venda; a de outra pessoa, não.
        $this->actingAs($clerk)->post(route('tickets.counter.print', $order))->assertOk()->assertSee($order->tickets->first()->code);
        $other = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Dois');
        $this->actingAs($other)->post(route('tickets.counter.print', $order))->assertForbidden();
        $this->actingAs($other)->get(route('tickets.counter.pdf', $order))->assertForbidden();

        // O caixa: só o próprio.
        $this->actingAs($clerk)->get(route('finance.cash.index'))->assertOk()->assertSee('Você vê só o seu caixa');
    }

    public function test_sem_permissao_nao_abre_a_tela_de_vender(): void
    {
        $door = $this->userWith([P::INGRESSOS_CHECKIN], 'Portaria');
        $this->actingAs($door)->get(route('tickets.counter.show', $this->event))->assertForbidden();

        // Quem já recebia por fora (baixa manual) também vende.
        $cashier = $this->userWith([P::INGRESSOS_VENDAS, P::INGRESSOS_PAGAMENTOS_BAIXA_MANUAL], 'Secretaria');
        $this->actingAs($cashier)->get(route('tickets.counter.show', $this->event))->assertOk();
    }

    /* ------------------------------------------------------------ quote */

    public function test_calcular_mostra_o_total_e_nao_grava_nada(): void
    {
        $clerk = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Um');

        $payload = $this->guestSale(['items' => [
            ['type_id' => $this->pista->id, 'holder_name' => 'Carla Compradora', 'holder_cpf' => self::GUEST_CPFS[0]],
            // Ainda pela metade: não recusa no cálculo.
            ['type_id' => $this->pista->id, 'holder_name' => 'Da', 'holder_cpf' => '123'],
            ['type_id' => $this->mesa->id, 'seat_id' => $this->seats['M12']->id, 'holder_name' => 'Carla Compradora', 'holder_cpf' => self::GUEST_CPFS[0]],
        ]]);
        unset($payload['payment_method']);

        $this->actingAs($clerk)->postJson(route('tickets.counter.quote', $this->event), $payload)
            ->assertOk()
            ->assertJsonPath('total', 460)
            ->assertJsonPath('items.2.seat', 'M12')
            ->assertJsonPath('warnings', []);

        $this->assertSame(0, TicketOrder::count());
        $this->assertSame(0, Ticket::count());
        $this->assertSame(0, DB::table('ticket_seat_claims')->count());

        // Avisos do balcão voltam em `warnings` (acima do limite por pedido).
        $many = array_map(fn ($i) => ['type_id' => $this->pista->id, 'holder_name' => 'Pessoa ' . $i, 'holder_cpf' => ''], range(1, 5));
        $this->actingAs($clerk)->postJson(route('tickets.counter.quote', $this->event), ['items' => $many] + $payload)
            ->assertOk()->assertJsonCount(1, 'warnings');

        // Lugar ocupado recusa.
        $this->orders->issueAtCounter($this->event, TicketBuyer::guest(self::GUEST_CPFS[2], 'Outra', null, null), [
            ['type_id' => $this->mesa->id, 'seat_id' => $this->seats['M12']->id, 'holder_name' => 'Outra Pessoa', 'holder_cpf' => self::GUEST_CPFS[2]],
        ], $clerk, TicketOrderService::ISSUE_EXTERNAL, ['payment_method' => 'manual_pix']);
        $this->actingAs($clerk)->postJson(route('tickets.counter.quote', $this->event), $payload)->assertStatus(422);
    }

    public function test_socio_pelo_cpf_com_as_pessoas_do_titulo(): void
    {
        $clerk = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Um');
        $this->member(self::CPF_ANA, 'Ana Sócia', '2002');
        $this->dependent(self::CPF_BIA, 'Bia Dependente', '2002');

        $found = $this->actingAs($clerk)->getJson(route('tickets.counter.buyer', [$this->event, 'cpf' => self::CPF_ANA]))
            ->assertOk()->assertJsonPath('kind', TicketOrder::BUYER_MEMBER)->assertJsonPath('title', '2002')->json();
        $this->assertCount(2, $found['people']);
        $this->assertStringNotContainsString(self::CPF_BIA, json_encode($found));

        $this->actingAs($clerk)->getJson(route('tickets.counter.buyer', [$this->event, 'cpf' => self::GUEST_CPFS[3]]))
            ->assertOk()->assertJsonPath('kind', TicketOrder::BUYER_GUEST);

        $refs = collect($found['people'])->pluck('ref')->all();
        $this->actingAs($clerk)->post(route('tickets.counter.store', $this->event), [
            'buyer_kind' => TicketOrder::BUYER_MEMBER,
            'buyer_cpf' => self::CPF_ANA,
            'items' => [['type_id' => $this->pista->id, 'holder_ref' => $refs[0]], ['type_id' => $this->pista->id, 'holder_ref' => $refs[1]]],
            'payment_method' => 'manual_card',
        ])->assertRedirect();

        $order = TicketOrder::with('tickets')->sole();
        $this->assertSame(TicketOrder::BUYER_MEMBER, $order->buyer_kind);
        $this->assertSame(100.0, (float) $order->total);
        $this->assertEqualsCanonicalizing(['Ana Sócia', 'Bia Dependente'], $order->tickets->pluck('holder_name')->all());

        // Ref adulterada recusa.
        $this->actingAs($clerk)->post(route('tickets.counter.store', $this->event), [
            'buyer_kind' => TicketOrder::BUYER_MEMBER, 'buyer_cpf' => self::CPF_ANA,
            'items' => [['type_id' => $this->pista->id, 'holder_ref' => 'lixo']], 'payment_method' => 'manual_card',
        ])->assertSessionHasErrors('items');
    }

    /* ---------------------------------------------- fechamento do dia */

    public function test_fechamento_do_dia_na_termica_por_tipo_e_forma(): void
    {
        $clerk = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Um');
        $this->actingAs($clerk)->post(route('tickets.counter.store', $this->event), $this->guestSale());
        $this->actingAs($clerk)->post(route('tickets.counter.store', $this->event), $this->guestSale([
            'buyer_cpf' => self::GUEST_CPFS[2], 'buyer_name' => 'Eva Mesa',
            'items' => [['type_id' => $this->mesa->id, 'seat_id' => $this->seats['M1']->id, 'holder_name' => 'Eva Mesa', 'holder_cpf' => self::GUEST_CPFS[2]]],
            'payment_method' => 'manual_pix',
        ]));
        $this->assertSame(2, TicketOrder::count());

        $events = app(CashReport::class)->ticketBreakdown(Carbon::today(), Carbon::today(), $clerk->id);
        $this->assertCount(1, $events);
        $this->assertSame(3, $events[0]['count']);
        $this->assertSame(460.0, $events[0]['amount']);
        $this->assertSame(['Mesa' => 1, 'Pista' => 2], collect($events[0]['rows'])->pluck('count', 'type')->sortKeys()->all());

        $this->actingAs($clerk)->get(route('finance.cash.thermal'))->assertOk()
            ->assertSee('Fechamento de caixa')
            ->assertSee('Atendente Um')
            ->assertSee('2× Pista')
            ->assertSee('1× Mesa')
            ->assertSee('R$ 460,00')
            ->assertSee('Dinheiro na gaveta');

        // Outra atendente: o fechamento dela está vazio.
        $other = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Dois');
        $this->actingAs($other)->get(route('finance.cash.thermal'))->assertOk()->assertDontSee('2× Pista');
    }

    /* ------------------------------------------- de quem é esta mesa? */

    public function test_qr_das_mesas_diz_de_quem_e_o_lugar(): void
    {
        $clerk = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Um');
        $this->orders->issueAtCounter($this->event, TicketBuyer::guest(self::GUEST_CPFS[2], 'Maria Aparecida da Silva', null, null), [
            ['type_id' => $this->mesa->id, 'seat_id' => $this->seats['M12']->id, 'holder_name' => 'Maria Aparecida da Silva', 'holder_cpf' => self::GUEST_CPFS[2]],
        ], $clerk, TicketOrderService::ISSUE_EXTERNAL, ['payment_method' => 'manual_pix']);
        $code = Ticket::sole()->code;

        // Outro evento, daqui a 20 dias: não aparece.
        $later = $this->ticketEvent(['title' => 'Baile do Mês']);
        $laterMap = $later->maps()->create(['name' => 'Mesas']);
        $this->ticketType($later, 'Mesa', ['ticket_map_id' => $laterMap->id]);

        $index = $this->getJson('/api/tickets/seat-lookup', $this->api())->assertOk()->json('events');
        $this->assertSame(['Baile do Hoje'], array_column($index, 'title'));
        $this->assertSame(['Mesa'], array_column($index[0]['types'], 'name'));

        $sold = $this->getJson("/api/tickets/seat-lookup/{$this->event->id}?type_id={$this->mesa->id}&seat=12", $this->api())->assertOk();
        $sold->assertJsonPath('status', 'sold')
            ->assertJsonPath('seat.label', 'M12')
            ->assertJsonPath('owner.name', 'Maria S.')
            ->assertJsonPath('owner.code_hint', substr($code, 0, strrpos($code, '-') + 1) . '•••' . substr($code, -2));
        $this->assertStringNotContainsString(self::GUEST_CPFS[2], $sold->getContent());
        $this->assertStringNotContainsString('Aparecida', $sold->getContent());

        $this->getJson("/api/tickets/seat-lookup/{$this->event->id}?type_id={$this->mesa->id}&seat=m 2", $this->api())
            ->assertOk()->assertJsonPath('status', 'free')->assertJsonPath('owner', null);
        $this->getJson("/api/tickets/seat-lookup/{$this->event->id}?type_id={$this->mesa->id}&seat=99", $this->api())
            ->assertNotFound()->assertJsonPath('reason', 'seat_not_found');
        $this->getJson("/api/tickets/seat-lookup/{$later->id}?type_id={$this->mesa->id}&seat=12", $this->api())
            ->assertNotFound()->assertJsonPath('reason', 'event_not_found');
        // Vendida por fora (04/12/2026): o nome abreviado, sem código.
        app(\App\Services\Ticket\TicketSeatHoldService::class)->hold($this->event, $this->seats['M2']->map, 'M2', null, 'José Carlos Pereira', true, null, $clerk);
        $this->getJson("/api/tickets/seat-lookup/{$this->event->id}?type_id={$this->mesa->id}&seat=m 2", $this->api())
            ->assertOk()->assertJsonPath('status', 'sold')->assertJsonPath('owner.name', 'José P.')->assertJsonPath('owner.code_hint', null)
            ->assertJsonPath('message', 'M2 · Mesa: vendido para José P.');

        // Sem o token do site, não.
        $this->getJson('/api/tickets/seat-lookup', ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_nome_e_codigo_abreviados(): void
    {
        $this->assertSame('Maria S.', TicketSeatLookup::shortName('  Maria   Aparecida da silva '));
        $this->assertSame('Cortesia', TicketSeatLookup::shortName('Cortesia'));
        $this->assertSame('CT-•••91', TicketSeatLookup::codeHint('CT-48291'));
        $this->assertSame('ING-•••45', TicketSeatLookup::codeHint('ING-ABCD2345'));
    }

    public function test_pagina_do_qr_das_mesas_e_permanente(): void
    {
        $manager = $this->userWith([P::INGRESSOS_GERENCIAR], 'Eventos');
        $this->actingAs($manager)->get(route('tickets.seat-lookup.qr'))->assertOk()
            ->assertSee('https://site.teste/mesas')->assertSee('De quem é esta mesa?');

        $clerk = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Um');
        $this->actingAs($clerk)->get(route('tickets.seat-lookup.qr'))->assertForbidden();
    }

    /* ---------------------------------------------- resumo financeiro */

    public function test_resumo_financeiro_separa_site_balcao_e_quem_recebeu(): void
    {
        $clerk = $this->userWith([P::INGRESSOS_VENDER], 'Atendente Um');
        $this->actingAs($clerk)->post(route('tickets.counter.store', $this->event), $this->guestSale());
        // Uma cortesia (valor de face 80) e um pedido pendente do site.
        $this->orders->issueAtCounter($this->event, TicketBuyer::guest(null, 'Patrocinador', null, null), $this->orders->batchItems($this->event, $this->pista->id, 1), $clerk, TicketOrderService::ISSUE_COURTESY);
        $this->orders->create($this->event, TicketBuyer::guest(self::GUEST_CPFS[3], 'Site Pendente', 's@x.local', null), [$this->holder($this->pista->id, 3)]);

        $finance = app(TicketFinanceService::class);
        $channels = $finance->channels($this->event);
        $this->assertSame(2, $channels[TicketOrder::ORIGIN_COUNTER]['tickets']);
        $this->assertSame(160.0, $channels[TicketOrder::ORIGIN_COUNTER]['received']);
        $this->assertSame(0, $channels[TicketOrder::ORIGIN_SITE]['tickets']);
        $sellers = $finance->bySeller($this->event);
        $this->assertSame('Atendente Um', $sellers->first()['name']);
        $this->assertSame(['Dinheiro' => 160.0], $sellers->first()['methods']);
        $extras = $finance->extras($this->event);
        $this->assertSame(1, $extras['courtesies']);
        $this->assertSame(80.0, $extras['courtesy_face']);
        $this->assertSame(1, $extras['pending_orders']);
        $this->assertSame(160.0, $finance->byDay($this->event)->sole()['paid']);

        $user = $this->userWith([P::INGRESSOS_FINANCEIRO], 'Financeiro');
        $this->actingAs($user)->get(route('tickets.finance.show', $this->event))->assertOk()
            ->assertSee('Site × balcão')->assertSee('Quem recebeu no balcão')->assertSee('Atendente Um');
        $this->actingAs($user)->get(route('tickets.finance.pdf', $this->event))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($clerk)->get(route('tickets.finance.pdf', $this->event))->assertForbidden();
    }

    /* ------------------------------------------------ total para o site */

    public function test_site_calcula_o_total_antes_de_pagar(): void
    {
        $body = [
            'buyer' => ['cpf' => self::GUEST_CPFS[0], 'name' => 'Carla Compradora', 'email' => 'c@x.local'],
            'tickets' => [$this->holder($this->pista->id, 0), $this->holder($this->pista->id, 1)],
        ];

        $this->postJson("/api/tickets/events/{$this->event->id}/guest-quote", $body, $this->api())
            ->assertOk()->assertJsonPath('total', 160)->assertJsonMissingPath('warnings')->assertJsonMissingPath('items.0.holder_name');
        $this->assertSame(0, TicketOrder::count());

        // As recusas são as do pedido (aqui, acima do limite por pedido).
        $body['tickets'] = array_map(fn ($i) => $this->holder($this->pista->id, $i), range(0, 3));
        $body['tickets'][] = ['type_id' => $this->pista->id, 'holder_name' => 'Quinta Pessoa', 'holder_cpf' => '86288366757'];
        $this->postJson("/api/tickets/events/{$this->event->id}/guest-quote", $body, $this->api())
            ->assertStatus(422)->assertJsonPath('reason', 'limit_per_order');

        // Sócio, com o JWT.
        $this->member(self::CPF_ANA, 'Ana Sócia', '2002');
        $headers = $this->api() + ['Session' => (new JwtService())->generateToken(['username' => self::CPF_ANA, 'exp' => time() + 3600])];
        $this->postJson("/api/tickets/events/{$this->event->id}/quote", ['tickets' => [['type_id' => $this->pista->id]]], $headers)
            ->assertOk()->assertJsonPath('total', 50);
        $this->assertSame(0, TicketOrder::count());
    }
}
