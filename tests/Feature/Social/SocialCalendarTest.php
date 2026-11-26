<?php

namespace Tests\Feature\Social;

use App\Http\Controllers\Social\SocialBookingController;
use App\Models\Place;
use App\Models\PlaceGroup;
use App\Providers\Services\JwtService;
use App\Models\Social\SocialBeverage;
use App\Models\Social\SocialBooking;
use App\Services\Social\SocialAgendaExport;
use App\Services\Social\SocialAvailabilityService as A;
use App\Services\Social\SocialBookingService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesSocialBookingSchema;
use Tests\TestCase;

/**
 * Espaços Sociais › Agenda (o mês com as reservas e os espaços de cada dia) e
 * o caminho "Calendário › Local" do site: `/api/social/calendar` (livres por
 * dia) e `/api/social/availability/day` (os espaços de um dia). Desde
 * 26/11/2026.
 */
class SocialCalendarTest extends TestCase
{
    use CreatesSocialBookingSchema;

    private string $token = 'token-de-teste';

    private const CPF_ANA = '39053344705';
    private const EVENT = '2026-11-14';

    private PlaceGroup $saloes;
    private PlaceGroup $churrasqueiras;
    private Place $estrela;
    private Place $lua;
    private Place $churrasqueira;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['services.api.token' => $this->token, 'services.jwt.secret' => 'segredo-de-teste']);
        Carbon::setTestNow('2026-10-14 10:00:00');
        $this->createSocialBookingSchema();

        $this->saloes = PlaceGroup::create(['name' => 'Salões', 'category' => PlaceGroup::CATEGORY_SOCIAL, 'minimum_antecedence' => 2, 'maximum_antecedence' => 0]);
        $this->saloes->weekdays()->attach(range(1, 7));
        $this->churrasqueiras = PlaceGroup::create(['name' => 'Churrasqueiras', 'category' => PlaceGroup::CATEGORY_SOCIAL, 'minimum_antecedence' => 0, 'maximum_antecedence' => 0]);
        $this->churrasqueiras->weekdays()->attach(range(1, 7));
        $tenis = PlaceGroup::create(['name' => 'Tênis', 'category' => PlaceGroup::CATEGORY_SPORT]);

        $this->estrela = Place::create(['name' => 'Salão Estrela', 'place_group_id' => $this->saloes->id, 'status_id' => 1, 'price' => 390, 'max_guests' => 30]);
        $this->lua = Place::create(['name' => 'Salão Lua', 'place_group_id' => $this->saloes->id, 'status_id' => 1, 'price' => 300, 'max_guests' => 20]);
        $this->churrasqueira = Place::create(['name' => 'Churrasqueira 21', 'place_group_id' => $this->churrasqueiras->id, 'status_id' => 1, 'price' => 150, 'max_guests' => 10]);
        // Inativo e quadra: nunca entram.
        Place::create(['name' => 'Salão Antigo', 'place_group_id' => $this->saloes->id, 'status_id' => 2, 'price' => 100]);
        Place::create(['name' => 'Quadra 1', 'place_group_id' => $tenis->id, 'status_id' => 1, 'price' => 50]);

        DB::table('members')->insert(['id' => 1, 'cpf' => self::CPF_ANA, 'name' => 'Ana', 'email' => 'ana@teste.local', 'title' => '1001']);
        DB::table('users')->insert(['id' => 9, 'name' => 'Secretaria']);

        app(SocialBookingService::class)->request($this->estrela->load('group.weekdays'), 1, [
            'date' => self::EVENT, 'event_type' => 'Aniversário', 'expected_guests' => 20,
        ], 9);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function agenda(array $query): array
    {
        $view = app(SocialBookingController::class)->calendar(Request::create('/social-bookings/agenda', 'GET', $query));

        return $view->getData();
    }

    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept' => 'application/json',
            'Session' => (new JwtService())->generateToken(['username' => self::CPF_ANA, 'exp' => time() + 3600]),
        ];
    }

    public function test_agenda_mostra_as_reservas_do_mes_e_os_espacos_do_dia(): void
    {
        $data = $this->agenda(['mes' => '2026-11', 'dia' => self::EVENT]);

        $this->assertSame('2026-11', $data['month']->format('Y-m'));
        $this->assertSame(self::EVENT, $data['day']);
        // Só os espaços sociais ativos, por grupo e nome.
        $this->assertSame(['Churrasqueira 21', 'Salão Estrela', 'Salão Lua'], $data['places']->pluck('name')->all());
        $this->assertCount(1, $data['byDate'][self::EVENT]);
        $this->assertSame(1, $data['monthCounts']['requested']);

        $rows = $data['dayRows']->keyBy(fn ($row) => $row['place']->name);
        $this->assertSame(A::RESERVED, $rows['Salão Estrela']['status']);
        $this->assertSame('Aniversário', $rows['Salão Estrela']['booking']->event_type);
        $this->assertSame(A::AVAILABLE, $rows['Salão Lua']['status']);
        $this->assertNull($rows['Salão Lua']['booking']);
    }

    public function test_agenda_filtra_por_grupo_e_abre_em_hoje(): void
    {
        $data = $this->agenda(['grupo' => $this->churrasqueiras->id]);

        $this->assertSame('2026-10', $data['month']->format('Y-m'));
        $this->assertSame('2026-10-14', $data['day']);
        $this->assertSame(['Churrasqueira 21'], $data['places']->pluck('name')->all());
        $this->assertSame(A::AVAILABLE, $data['dayRows']->first()['status']);
    }

    public function test_reserva_recusada_nao_aparece_na_agenda(): void
    {
        DB::table('social_bookings')->update(['stage' => 'refused']);

        $data = $this->agenda(['mes' => '2026-11', 'dia' => self::EVENT]);

        $this->assertArrayNotHasKey(self::EVENT, $data['byDate']->all());
        $this->assertNull($data['dayRows']->first(fn ($row) => $row['place']->is($this->estrela))['booking']);
    }

    public function test_locais_e_grupos_de_cada_modulo_so_mostram_a_sua_categoria(): void
    {
        $controller = app(\App\Http\Controllers\PlaceGroupController::class);

        $this->assertSame(['Tênis'], $controller->index()->getData()['groups']->pluck('name')->values()->all());
        $this->assertSame(['Churrasqueiras', 'Salões'], $controller->indexSocial()->getData()['groups']->pluck('name')->values()->all());
        $this->assertSame(route('social-booking.groups'), \App\Http\Controllers\PlaceGroupController::listRoute(PlaceGroup::CATEGORY_SOCIAL));
        $this->assertSame(route('place-group.index'), \App\Http\Controllers\PlaceGroupController::listRoute(PlaceGroup::CATEGORY_SPORT));
    }

    public function test_api_calendario_conta_os_livres_de_cada_dia(): void
    {
        $response = $this->withHeaders($this->headers())->getJson('/api/social/calendar?month=2026-11')
            ->assertOk()
            ->assertJsonPath('month', '2026-11')
            ->assertJsonCount(30, 'days');

        $days = collect($response->json('days'))->keyBy('date');
        $this->assertSame(['date' => self::EVENT, 'available' => 2, 'total' => 3], $days[self::EVENT]);
        $this->assertSame(3, $days['2026-11-15']['available']);

        // Só um grupo: os salões.
        $days = collect($this->withHeaders($this->headers())->getJson("/api/social/calendar?month=2026-11&place_group_id={$this->saloes->id}")->json('days'))->keyBy('date');
        $this->assertSame(['date' => self::EVENT, 'available' => 1, 'total' => 2], $days[self::EVENT]);

        // Hoje com antecedência mínima de 2 dias: só a churrasqueira (sem antecedência) está livre.
        $days = collect($this->withHeaders($this->headers())->getJson('/api/social/calendar?month=2026-10')->json('days'))->keyBy('date');
        $this->assertSame(1, $days['2026-10-14']['available']);
        $this->assertSame(0, $days['2026-10-13']['available']);
    }

    public function test_api_dia_traz_os_espacos_com_a_situacao_livres_primeiro(): void
    {
        $places = $this->withHeaders($this->headers())->getJson('/api/social/availability/day?date=' . self::EVENT)
            ->assertOk()
            ->assertJsonPath('date', self::EVENT)
            ->assertJsonCount(3, 'places')
            ->json('places');

        $this->assertSame(['Churrasqueira 21', 'Salão Lua', 'Salão Estrela'], array_column($places, 'name'));
        $this->assertSame([A::AVAILABLE, A::AVAILABLE, A::RESERVED], array_column($places, 'status'));
        $this->assertSame(['id' => $this->saloes->id, 'name' => 'Salões'], $places[2]['group']);
        $this->assertSame(390.0, (float) $places[2]['price']);
        $this->assertSame([], $places[2]['photos']);
    }

    public function test_api_recusa_grupo_que_nao_e_social_e_parametro_errado(): void
    {
        $quadras = PlaceGroup::where('category', PlaceGroup::CATEGORY_SPORT)->value('id');

        $this->withHeaders($this->headers())->getJson("/api/social/availability/day?date=2026-11-14&place_group_id={$quadras}")
            ->assertNotFound()
            ->assertJsonPath('reason', 'place_not_social');
        $this->withHeaders($this->headers())->getJson('/api/social/calendar?month=11-2026')->assertStatus(422);
        $this->withHeaders($this->headers())->getJson('/api/social/availability/day')->assertStatus(422);
    }

    public function test_quadro_da_agenda_sem_o_layout_para_trocar_sem_recarregar(): void
    {
        $request = Request::create('/social-bookings/agenda', 'GET', ['mes' => '2026-11', 'dia' => self::EVENT]);
        $request->headers->set('X-Agenda-Board', '1');

        $response = app(SocialBookingController::class)->calendar($request);

        $this->assertInstanceOf(\Illuminate\Http\Response::class, $response);
        $this->assertSame('X-Agenda-Board', $response->headers->get('Vary'));
        $html = $response->getContent();
        $this->assertStringNotContainsString('<html', $html);
        $this->assertStringContainsString('data-month="2026-11"', $html);
        // Os vizinhos para buscar de antemão e o local + responsável no dia ocupado.
        $this->assertStringContainsString(e(route('social-booking.calendar', ['mes' => '2026-12'])), $html);
        $this->assertStringContainsString('Salão Estrela, Ana', $html);
    }

    public function test_mes_em_lote_igual_ao_de_um_espaco_por_vez(): void
    {
        // Lua ligada à Churrasqueira; regra de exclusão na Lua de 20 a 22/11.
        DB::table('place_conflicts')->insert(['place_id' => $this->lua->id, 'conflicting_place_id' => $this->churrasqueira->id]);
        $ruleId = DB::table('schedule_rules')->insertGetId(['name' => 'Manutenção', 'type' => 'exclude', 'start_date' => '2026-11-20', 'end_date' => '2026-11-22']);
        DB::table('place_schedule_rule')->insert(['place_id' => $this->lua->id, 'schedule_rule_id' => $ruleId]);
        app(SocialBookingService::class)->request($this->churrasqueira->load('group.weekdays'), 1, ['date' => '2026-11-28', 'event_type' => 'Festa'], 9);

        $service = app(A::class);
        $places = Place::with('group.weekdays')->whereIn('id', [$this->estrela->id, $this->lua->id, $this->churrasqueira->id])->get();
        $batch = $service->monthForPlaces($places, '2026-11');

        foreach ($places as $place) {
            $one = collect($service->month($place, '2026-11'))->pluck('status', 'date')->all();
            $this->assertSame($one, $batch[$place->id], $place->name);
        }
        $this->assertSame(A::RESERVED, $batch[$this->lua->id]['2026-11-28']);
        $this->assertSame(A::BLOCKED, $batch[$this->lua->id]['2026-11-21']);
        $this->assertSame(A::RESERVED, $batch[$this->estrela->id][self::EVENT]);
    }

    private function exportar(array $query)
    {
        return app(SocialBookingController::class)->export(
            Request::create('/social-bookings/agenda/exportar', 'GET', $query),
            app(SocialAgendaExport::class)
        );
    }

    public function test_exportacao_marca_abastecimento_quando_ha_bebida_e_bar_quando_nao(): void
    {
        $agua = SocialBeverage::create(['name' => 'Água', 'price' => 30, 'mv_code' => 'MV-9', 'active' => true, 'category' => 'bebida']);
        $mesa = SocialBeverage::create(['name' => 'Jogo de mesa', 'price' => 20, 'mv_code' => 'MV-1', 'active' => true, 'category' => 'mobiliario', 'tables_per_unit' => 1, 'chairs_per_unit' => 4]);
        $service = app(SocialBookingService::class);
        $service->request($this->lua->load('group.weekdays'), 1, ['date' => '2026-11-20', 'event_type' => 'Aniversário', 'items' => [['beverage_id' => $agua->id, 'quantity' => 1]]], 9);
        $service->request($this->churrasqueira->load('group.weekdays'), 1, ['date' => '2026-11-21', 'event_type' => 'Festa Particular', 'items' => [['beverage_id' => $mesa->id, 'quantity' => 2]]], 9);

        $export = app(SocialAgendaExport::class);
        $rows = $export->rows($export->bookings(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')));

        $this->assertSame(['14/nov', '20/nov', '21/nov'], array_column($rows, 'date'));
        // Sem item: consumo no bar. Com bebida: abastecimento. Só mobiliário: bar.
        $this->assertSame([true, false, true], array_column($rows, 'bar'));
        $this->assertSame([false, true, false], array_column($rows, 'supply'));
        $this->assertSame('Dia inteiro', $rows[0]['time']);
        $this->assertSame('ANA', $rows[1]['member']);
        $this->assertSame('2 mesas e 8 cadeiras', $rows[2]['info']);

        // Só confirmadas: nada (todas em análise). Por grupo: só os salões.
        $this->assertCount(0, $export->bookings(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), null, true));
        $this->assertCount(2, $export->bookings(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), $this->saloes->id));
    }

    public function test_horario_no_formato_da_planilha(): void
    {
        $booking = new SocialBooking(['start_time' => '13:00:00', 'end_time' => '19:00:00']);
        $this->assertSame('13h00 às 19h00', $booking->scheduleLabel());

        $booking = new SocialBooking(['start_time' => '20:00:00', 'end_time' => '02:00:00']);
        $this->assertSame('20h00 às 02h00 (dia seguinte)', $booking->scheduleLabel());
    }

    public function test_exportacao_em_excel_pdf_tabela_e_pdf_calendario(): void
    {
        $xlsx = $this->exportar(['de' => '2026-11-01', 'ate' => '2026-11-30', 'formato' => 'tabela', 'arquivo' => 'xlsx']);
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $xlsx);
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($xlsx->getFile()->getPathname())->getActiveSheet();
        $this->assertStringContainsString('01/11/2026 a 30/11/2026', $sheet->getCell('A1')->getValue());
        $this->assertSame('Requisição', $sheet->getCell('F2')->getValue());
        $this->assertSame('Consumo no bar', $sheet->getCell('F3')->getValue());
        $this->assertSame('Abastecimento', $sheet->getCell('G3')->getValue());
        $this->assertSame('Salão Estrela', $sheet->getCell('C4')->getValue());
        $this->assertSame('X', $sheet->getCell('F4')->getValue());
        $this->assertSame('Em análise', $sheet->getCell('I4')->getValue());
        @unlink($xlsx->getFile()->getPathname());

        $pdf = $this->exportar(['de' => '2026-11-01', 'ate' => '2026-11-30', 'formato' => 'tabela', 'arquivo' => 'pdf']);
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $cal = $this->exportar(['de' => '2026-10-20', 'ate' => '2026-11-30', 'formato' => 'calendario']);
        $this->assertStringContainsString('calendario.pdf', $cal->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $cal->getContent());

        $months = app(SocialAgendaExport::class)->months(Carbon::parse('2026-10-20'), Carbon::parse('2026-11-30'), collect());
        $this->assertCount(2, $months);
        $this->assertFalse($months[0]['weeks'][0][4]['in_range']); // 1º de outubro (quinta), fora do período
        $this->assertTrue($months[1]['weeks'][0][0]['in_range']); // 1º de novembro (domingo)
    }

    public function test_exportacao_recusa_periodo_invertido(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->exportar(['de' => '2026-11-30', 'ate' => '2026-11-01', 'formato' => 'tabela']);
    }
}
