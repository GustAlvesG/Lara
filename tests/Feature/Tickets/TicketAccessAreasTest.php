<?php

namespace Tests\Feature\Tickets;

use App\Exceptions\ConfirmationRequired;
use App\Exceptions\TicketException;
use App\Models\Company\CompanyAccessLog;
use App\Models\Access\AccessArea;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketAreaEntry;
use App\Services\Ticket\TicketPresenter;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketType;
use App\Models\User;
use App\Services\CompanyService;
use App\Services\Ticket\TicketBuyer;
use App\Services\Ticket\TicketCheckinService;
use App\Services\Ticket\TicketOrderService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsTickets;
use Tests\Concerns\CreatesFreelancerPixSchema;
use Tests\Concerns\CreatesTicketSchema;
use Tests\TestCase;

/**
 * Ingressos × locais de acesso (24/12/2026): no Clube o ingresso entra uma
 * vez por dia (o check-in de sempre); no Parque Aquático, se o evento ou o
 * tipo liberar, entra, sai e volta — sem mexer no status. O tipo sobrepõe o
 * evento; sem local gravado, só o Clube. Ver docs/funcionalidades/locais-de-acesso.md.
 */
class TicketAccessAreasTest extends TestCase
{
    use CreatesTicketSchema;
    use CreatesFreelancerPixSchema;
    use BuildsTickets;

    private TicketEvent $event;
    private TicketType $pista;
    private User $staff;
    private TicketCheckinService $checkin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['tickets.checkin_hours_before' => 3]);

        $this->createTicketSchema();
        $this->fakeIntegrations();

        // O CPF no monitor também consulta freelancer e liberação pontual.
        $this->createFreelancerPixSchema();
        Schema::withoutForeignKeyConstraints(function () {
            foreach ([
                '2026_07_20_150000_create_uber_access_requests_tables.php',
                '2026_01_14_151220_create_companies_table.php',
                '2026_01_14_151348_create_company_workers_table.php',
                '2026_01_14_151811_create_company_access_rules_table.php',
                '2026_06_02_100000_create_company_access_logs_table.php',
                '2026_06_10_000000_create_app_drivers_table.php',
                '2026_06_10_000100_add_app_driver_to_company_access_logs.php',
                '2026_07_21_000000_add_uber_fields_to_company_access_logs.php',
                '2026_08_03_130000_add_freelancer_to_company_access_logs.php',
                '2026_09_11_140000_create_one_off_accesses_table.php',
                '2026_09_11_140100_add_one_off_access_to_company_access_logs.php',
                '2026_10_27_110000_add_ticket_id_to_company_access_logs.php',
                '2026_12_24_100000_create_access_areas_tables.php',
                '2026_12_24_100100_create_ticket_area_entries_table.php',
            ] as $migration) {
                (require base_path('database/migrations/' . $migration))->up();
            }
        });

        // A entrada abre 3 h antes: o evento começa daqui a 1 h.
        $this->event = $this->ticketEvent(['starts_at' => now()->addHour(), 'ends_at' => now()->addHours(6), 'sales_ends_at' => now()->addMinutes(50)]);
        $this->pista = $this->ticketType($this->event);
        $this->ticketLot($this->pista);
        $this->staff = $this->makeUser('Portaria Evento');
        $this->joinSector($this->staff, 'TI');
        $this->checkin = app(TicketCheckinService::class);
    }

    private function paidTicket(int $index = 0): Ticket
    {
        $order = app(TicketOrderService::class)->issueAtCounter($this->event, TicketBuyer::guest(self::GUEST_CPFS[$index], 'Comprador', null, null),
            [$this->holder($this->pista->id, $index)], $this->staff, TicketOrderService::ISSUE_COURTESY);

        return $order->tickets->sole();
    }

    public function test_sem_local_o_ingresso_e_so_do_clube(): void
    {
        $ticket = $this->paidTicket();

        $parque = $this->checkin->evaluate($ticket, null, 'parque_aquatico');
        $this->assertFalse($parque['allowed']);
        $this->assertSame(TicketCheckinService::REASON_AREA, $parque['reason']);

        $this->assertTrue($this->checkin->evaluate($ticket)['allowed']);
        $this->assertSame([['code' => 'clube', 'name' => 'Clube', 'single_entry' => true]], app(TicketPresenter::class)->areas($ticket->type, $ticket->event));
    }

    public function test_evento_com_parque_clube_uma_vez_e_parque_varias(): void
    {
        $this->event->syncAccessAreas(['parque_aquatico']);
        $ticket = $this->paidTicket();

        // Parque antes do Clube: entra (não depende do registro na portaria principal).
        $this->checkin->checkIn($ticket, null, Ticket::CHECKIN_MONITOR, false, 'parque_aquatico');
        $this->assertSame(Ticket::STATUS_VALID, $ticket->fresh()->status);

        $this->checkin->checkIn($ticket, null, Ticket::CHECKIN_MONITOR, false, 'clube');
        $this->assertSame(Ticket::STATUS_USED, $ticket->fresh()->status);

        // Já usado no Clube, continua entrando e saindo do Parque.
        $this->checkin->checkIn($ticket->fresh(), null, Ticket::CHECKIN_MONITOR, false, 'parque_aquatico');
        $this->checkin->checkIn($ticket->fresh(), null, Ticket::CHECKIN_MONITOR, false, 'parque_aquatico');
        $this->assertSame(3, TicketAreaEntry::where('ticket_id', $ticket->id)->count());

        // No Clube, a segunda entrada continua negada.
        $this->assertSame(TicketCheckinService::REASON_USED, $this->checkin->evaluate($ticket->fresh())['reason']);

        $counts = $this->checkin->areaCounts($this->event);
        $this->assertSame(['name' => 'Parque Aquático', 'entries' => 3, 'tickets' => 1], $counts['parque_aquatico']);
    }

    public function test_tipo_sobrepoe_o_evento(): void
    {
        $this->event->syncAccessAreas(['parque_aquatico']);
        $this->pista->syncAccessAreas(['clube'], emptyInherits: true);
        $ticket = $this->paidTicket();

        $this->assertSame(['clube'], $this->checkin->areasFor($ticket->fresh()));
        $this->assertSame(TicketCheckinService::REASON_AREA, $this->checkin->evaluate($ticket->fresh(), null, 'parque_aquatico')['reason']);

        // Tipo sem local volta a herdar do evento.
        $this->pista->syncAccessAreas([], emptyInherits: true);
        $this->assertSame(['clube', 'parque_aquatico'], $this->checkin->areasFor($ticket->fresh()));
    }

    public function test_fora_da_janela_nem_o_parque_entra(): void
    {
        $this->event->syncAccessAreas(['parque_aquatico']);
        $this->event->update(['starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(5)]);
        $ticket = $this->paidTicket();

        $this->assertSame(TicketCheckinService::REASON_OUTSIDE_WINDOW, $this->checkin->evaluate($ticket->fresh(), null, 'parque_aquatico')['reason']);
    }

    public function test_local_novo_de_entrada_unica_nao_queima_o_clube(): void
    {
        // Local cadastrado na tela Locais de Acesso, entrada única, incluindo o Clube.
        $teatro = app(\App\Services\Access\AccessAreaWriter::class)
            ->create(['name' => 'Teatro', 'single_entry' => true, 'includes' => ['clube']]);
        $this->app->forgetScopedInstances();
        $this->event->syncAccessAreas([$teatro->code]);
        $ticket = $this->paidTicket();

        $this->checkin->checkIn($ticket, null, Ticket::CHECKIN_MONITOR, false, $teatro->code);
        $this->assertSame(Ticket::STATUS_VALID, $ticket->fresh()->status);
        $this->assertSame(TicketCheckinService::REASON_USED, $this->checkin->evaluate($ticket->fresh(), null, $teatro->code)['reason']);

        try {
            $this->checkin->checkIn($ticket->fresh(), null, Ticket::CHECKIN_MONITOR, false, $teatro->code);
            $this->fail('A segunda entrada no Teatro deveria ser negada.');
        } catch (TicketException $e) {
            $this->assertSame(TicketException::ALREADY_USED, $e->reason);
        }

        // O Clube continua com a entrada dele.
        $this->assertTrue($this->checkin->evaluate($ticket->fresh())['allowed']);
        $this->assertSame(1, $this->checkin->areaCounts($this->event)['teatro']['entries']);
    }

    public function test_monitor_no_parque_registra_varias_e_grava_o_local(): void
    {
        $this->event->syncAccessAreas(['parque_aquatico']);
        $ticket = $this->paidTicket();

        foreach (range(1, 2) as $i) {
            $result = app(CompanyService::class)->atArea('parque_aquatico')->registerAccess(['target' => $ticket->holder_cpf]);
            $this->assertTrue($result['workers'][0]['allowed']);
            $this->assertSame(['clube', 'parque_aquatico'], $result['workers'][0]['areas']);
        }

        $parqueId = AccessArea::where('code', 'parque_aquatico')->value('id');
        $this->assertSame(2, CompanyAccessLog::where('ticket_id', $ticket->id)->where('access_area_id', $parqueId)->where('allowed', true)->count());
        $this->assertSame(Ticket::STATUS_VALID, $ticket->fresh()->status);

        // E o ingresso só do Clube, na guarita do Parque, aparece negado com o motivo.
        $other = $this->paidTicket(1);
        $this->pista->syncAccessAreas(['clube'], emptyInherits: true);
        $denied = app(CompanyService::class)->atArea('parque_aquatico')->registerAccess(['target' => $other->holder_cpf]);
        $this->assertFalse($denied['workers'][0]['allowed']);
        $this->assertSame(TicketCheckinService::REASON_AREA, $denied['workers'][0]['reason']);
    }
}
