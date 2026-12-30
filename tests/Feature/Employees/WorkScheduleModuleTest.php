<?php

namespace Tests\Feature\Employees;

use App\Authorization\Permissions as P;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSchedule\GrantedDayOff;
use App\Models\WorkSchedule\Holiday;
use App\Models\WorkSchedule\WorkSchedule;
use App\Models\WorkSchedule\WorkScheduleRule;
use App\Models\WorkSchedule\WorkShift;
use App\Services\WorkSchedule\PatternGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MigratesAccessSchema;
use Tests\Concerns\SharesSqliteWithUserConnection;
use Tests\TestCase;

/**
 * Funcionários › Escalas: o setor monta a escala do mês, o Lara confere as
 * travas (ScheduleValidator — as regras em si estão em
 * tests/Unit/WorkSchedule), publica uma versão congelada e avisa os
 * funcionários. A régua é o setor: cada um só a escala dos próprios setores.
 */
class WorkScheduleModuleTest extends TestCase
{
    use MigratesAccessSchema;
    use SharesSqliteWithUserConnection;

    private User $coordinator;
    private Employee $maria;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAccessSchema();
        Artisan::call('migrate', ['--path' => [
            'database/migrations/2026_01_05_141304_banco_de_horas.php',
            'database/migrations/2026_09_01_090200_add_sector_and_employment_to_employees.php',
            'database/migrations/2026_09_01_090300_create_employee_absences_table.php',
            'database/migrations/2026_10_20_100000_prepare_employees_for_registry.php',
            'database/migrations/2026_12_21_100000_add_work_model_and_sex_to_employees.php',
            'database/migrations/2026_12_21_100100_create_work_schedule_tables.php',
            'database/migrations/2026_12_21_100200_add_weekly_compensation_to_work_schedules.php',
            'database/migrations/2026_12_21_100300_add_compensation_to_work_schedule_entries.php',
            'database/migrations/2026_12_23_100000_add_break_minutes_to_sectors.php',
            'database/migrations/2026_12_23_100200_add_approval_to_work_schedules.php',
            'database/migrations/2026_12_28_130000_add_trust_position_to_employees.php',
            'database/migrations/2026_12_30_100000_add_weekly_compensation_to_employees.php',
            'database/migrations/2026_12_28_130100_add_hour_limits_to_sectors.php',
            'database/migrations/2026_12_28_130200_create_work_schedule_drafts_table.php',
            'database/migrations/2026_12_29_100000_create_granted_days_off_table.php',
            // O layout consulta notificações e avisos em toda tela.
            'database/migrations/2026_06_10_000001_create_notifications_table.php',
            'database/migrations/2026_06_10_000002_create_avisos_table.php',
            'database/migrations/2026_06_10_000003_avisos_privacy_and_lembretes.php',
            'database/migrations/2026_06_10_000004_create_aviso_views_table.php',
            'database/migrations/2026_06_10_000006_create_tags_tables.php',
            'database/migrations/2026_06_12_000002_create_aviso_user_table.php',
            'database/migrations/2026_07_31_120000_add_mandatory_reading_to_avisos.php',
        ]]);
        $this->shareSqliteWithUserConnection();

        $this->grant('Portaria', [P::FUNCIONARIOS_ESCALA_EDITAR, P::FUNCIONARIOS_ESCALA_PUBLICAR]);
        $this->coordinator = $this->makeUser('Coordenação Portaria');
        $this->joinSector($this->coordinator, 'Portaria', 'coordinator');

        $this->maria = Employee::create([
            'employee_code' => '12345',
            'name' => 'Maria da Silva',
            'cpf' => '52998224725',
            'sector_id' => $this->sectorId('Portaria'),
            'work_model' => Employee::MODEL_5X2,
            'sex' => Employee::SEX_FEMALE,
        ]);
    }

    private function grant(string $sector, array $permissions): void
    {
        foreach ($permissions as $permission) {
            DB::table('sector_permission')->insert([
                'sector_id' => $this->sectorId($sector),
                'permission_id' => DB::table('permissions')->where('name', $permission)->value('id'),
                'coordinators_only' => false,
            ]);
        }
    }

    private ?User $hr = null;

    /** Quem aprova: o RH (aprovar + todas). */
    private function hr(): User
    {
        if ($this->hr === null) {
            $this->grant('RH', [P::FUNCIONARIOS_ESCALA_APROVAR, P::FUNCIONARIOS_ESCALA_TODAS]);
            $this->hr = $this->makeUser('Analista do RH');
            $this->joinSector($this->hr, 'RH');
        }

        return $this->hr;
    }

    /** Desde 23/12/2026 o setor envia e o RH aprova: só então publica. */
    private function publishViaHr(WorkSchedule $schedule, array $data = []): void
    {
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule), $data)->assertSessionHas('success');
        $this->assertSame(WorkSchedule::STATUS_PENDING, $schedule->fresh()->status);
        $this->actingAs($this->hr())->post(route('work-schedules.approve', $schedule))->assertSessionHas('success');
    }

    private function openJanuary(): WorkSchedule
    {
        $this->actingAs($this->coordinator)
            ->post(route('work-schedules.open'), ['sector_id' => $this->sectorId('Portaria'), 'month' => '2027-01'])
            ->assertRedirect();

        return WorkSchedule::whereDate('month', '2027-01-01')->firstOrFail();
    }

    private function shift(string $code = 'M', string $start = '07:00', string $end = '16:24'): WorkShift
    {
        return WorkShift::create([
            'sector_id' => $this->sectorId('Portaria'), 'name' => "Turno {$code}", 'code' => $code,
            'start_time' => $start, 'end_time' => $end, 'active' => true,
        ]);
    }

    /**
     * Segunda a sexta de janeiro/2027 no turno dado (ou no horário digitado).
     * Folga dada num dia pede trabalho em outro ($plus): são sempre 2 na semana.
     */
    private function weekdays(WorkShift|string $shift, array $except = [], array $plus = []): array
    {
        $dates = array_diff(PatternGenerator::fiveByTwo(CarbonImmutable::parse('2027-01-01'), [6, 7]), $except);

        return [$this->maria->id => array_fill_keys([...$dates, ...$plus], is_string($shift) ? $shift : (string) $shift->id)];
    }

    // --- Acesso ------------------------------------------------------------------

    public function test_so_quem_tem_permissao_abre_e_so_o_proprio_setor(): void
    {
        $this->actingAs($this->makeUser('Sem Acesso'))->get(route('work-schedules.index'))->assertForbidden();
        $this->actingAs($this->coordinator)->get(route('work-schedules.index', ['mes' => '2027-01']))
            ->assertOk()->assertSee('Portaria')->assertSee('Ainda não montada');

        $schedule = $this->openJanuary();

        // Outro setor com a mesma permissão não alcança a escala da Portaria.
        $this->grant('Comercial', [P::FUNCIONARIOS_ESCALA_EDITAR, P::FUNCIONARIOS_ESCALA_PUBLICAR]);
        $outsider = $this->makeUser('Do Comercial');
        $this->joinSector($outsider, 'Comercial');

        $this->actingAs($outsider)->get(route('work-schedules.show', $schedule))->assertForbidden();
        $this->actingAs($outsider)->put(route('work-schedules.save', $schedule), ['cells' => []])->assertForbidden();
        $this->actingAs($outsider)->post(route('work-schedules.open'), ['sector_id' => $this->sectorId('Portaria'), 'month' => '2027-02'])->assertForbidden();

        // TI (acesso total) alcança todos os setores.
        $ti = $this->makeUser('TI');
        $this->joinSector($ti, 'TI');
        $this->actingAs($ti)->get(route('work-schedules.show', $schedule))->assertOk()->assertSee('Maria da Silva');
    }

    public function test_regras_sao_so_de_quem_tem_a_permissao(): void
    {
        $this->actingAs($this->coordinator)->get(route('work-schedules.rules.index'))->assertForbidden();

        $ti = $this->makeUser('TI');
        $this->joinSector($ti, 'TI');

        $this->actingAs($ti)->get(route('work-schedules.rules.index'))->assertOk()->assertSee('8h24');
        $this->actingAs($ti)->post(route('work-schedules.rules.store'), [
            'valid_from' => '2028-01-01', 'weekly_hours' => '36:00', 'daily_hours' => '08:00',
            'break_minutes' => 60, 'rest_days_per_week' => 2, 'compensation_extra_hours' => '01:30',
        ])->assertRedirect();
        $this->assertSame(36 * 60, WorkScheduleRule::whereDate('valid_from', '2028-01-01')->value('weekly_minutes'));
        $this->assertSame(90, WorkScheduleRule::whereDate('valid_from', '2028-01-01')->value('compensation_extra_minutes'));

        $this->actingAs($ti)->post(route('work-schedules.rules.holidays.store'), ['date' => '2027-01-01', 'name' => 'Confraternização'])->assertRedirect();
        $this->assertTrue(Holiday::whereDate('date', '2027-01-01')->exists());
    }

    // --- Montar, conferir, publicar ----------------------------------------------------

    public function test_monta_confere_salva_publica_e_avisa(): void
    {
        $user = $this->makeUser('Maria Usuária', ['matricula' => '12345']);
        $schedule = $this->openJanuary();
        $shift = $this->shift();

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))
            ->assertOk()->assertSee('Maria da Silva')->assertSee('Conferência')
            // Busca digitada por nome ou matrícula (só no navegador, pelo data-search da linha).
            ->assertSee('id="ws-f-text"', false)
            // Sem versão publicada ainda: nada de "Visualizar".
            ->assertDontSee('data-ws-view', false)
            ->assertSee('data-search="Maria da Silva ' . $this->maria->employee_code . '"', false);

        // Conferência enquanto monta: sábado a mais estoura a semana.
        $cells = $this->weekdays($shift);
        $cells[$this->maria->id]['2027-01-09'] = (string) $shift->id;
        $this->actingAs($this->coordinator)->postJson(route('work-schedules.validate', $schedule), ['cells' => $cells])
            ->assertOk()
            ->assertJsonPath('can_publish', false)
            ->assertJsonPath('cells.' . $this->maria->id . '.2027-01-09', 'block');

        // Nada foi gravado pela conferência.
        $this->assertSame(0, $schedule->entries()->count());

        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => $this->weekdays($shift)])
            ->assertRedirect(route('work-schedules.show', $schedule));
        $this->assertSame(21, $schedule->entries()->count());

        $this->publishViaHr($schedule);

        $schedule->refresh();
        $this->assertSame(WorkSchedule::STATUS_PUBLISHED, $schedule->status);
        $this->assertSame(1, $schedule->current_version);
        $this->assertCount(21, $schedule->latestVersion()->snapshot['entries']);
        // Notificação aos funcionários desligada "por enquanto" (21/12/2026).
        $this->assertFalse(DB::table('notifications')->where('notifiable_id', $user->id)->exists());

        // Minha escala: a funcionária vê os dias publicados.
        $this->actingAs($user)->get(route('work-schedules.mine', ['mes' => '2027-01']))
            ->assertOk()->assertSee('07:00 às 16:24')->assertSee('Folga');

        // Alterar depois de publicada: republicar pede motivo.
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => $this->weekdays($shift, ['2027-01-29'], ['2027-01-30'])]);
        $this->assertSame(WorkSchedule::STATUS_CHANGED, $schedule->fresh()->status);

        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'motivo da alteração'));

        $this->publishViaHr($schedule, ['change_reason' => 'Folga trocada com o RH.']);

        $version = $schedule->fresh()->latestVersion();
        $this->assertSame(2, $version->version);
        $this->assertSame('Folga trocada com o RH.', $version->change_reason);
        // A primeira versão ficou como estava.
        $this->assertCount(21, $schedule->versions()->where('version', 1)->first()->snapshot['entries']);

        $this->actingAs($this->coordinator)->get(route('work-schedules.versions.show', [$schedule, $version]))->assertOk()->assertSee('versão 2')
            // Entrada e saída no dia, não a sigla do turno.
            ->assertSee('07:00<br>16:24', false)->assertSee('07:00 a 16:24 (turno M)')
            // Por semana (padrão desde 28/12/2026): segunda a domingo, como o PDF.
            ->assertSee('data-ro-view="weeks"', false)->assertSee('Semana 04/01 a 10/01');

        // "Visualizar" (28/12/2026): a versão mais recente, numa nova guia — na lista e no alto e no fim da tela.
        $viewUrl = route('work-schedules.versions.show', [$schedule, $version]);
        $this->actingAs($this->coordinator)->get(route('work-schedules.index', ['mes' => '2027-01']))->assertOk()
            ->assertSee('href="' . $viewUrl . '" target="_blank"', false);
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('data-ws-view="top"', false)->assertSee('data-ws-view="bottom"', false)
            ->assertSee('id="ws-density"', false)
            // Semana recolhível pelo "Sem." e domingo numerado (28/12/2026). Jan/2027: 1º domingo = 03/01.
            ->assertSee('data-wk-toggle="2027-01-04"', false)
            ->assertSee('data-wk="2027-01-04"', false)
            ->assertSee('<span class="ws-nth">1º</span> Dom', false)
            ->assertSee('<span class="ws-nth">5º</span> Dom', false);
        $this->actingAs($this->coordinator)->get(route('work-schedules.versions.show', [$schedule, $version]))
            ->assertSee('2º Dom');
        $this->actingAs($this->coordinator)->get(route('work-schedules.versions.pdf', [$schedule, $version]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    /** Aprovação do RH (23/12/2026): o setor envia, a grade trava, o RH aprova ou devolve com motivo. */
    public function test_escala_so_publica_com_a_aprovacao_do_rh(): void
    {
        $schedule = $this->openJanuary();
        $shift = $this->shift();
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => $this->weekdays($shift)]);

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Enviar ao RH')->assertDontSee('Aprovar e publicar');

        // O setor não aprova a própria escala.
        $this->actingAs($this->coordinator)->post(route('work-schedules.approve', $schedule))->assertForbidden();

        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))->assertSessionHas('success');
        $schedule->refresh();
        $this->assertSame(WorkSchedule::STATUS_PENDING, $schedule->status);
        $this->assertSame(0, $schedule->versions()->count(), 'Enviada ainda não é publicada.');
        $this->assertSame($this->coordinator->id, $schedule->submitted_by);

        // Com o RH, a grade trava (salvar e padrão), e não reenvia.
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => []])
            ->assertStatus(422)->assertJson(['message' => 'A escala está com o RH para aprovação. Retire o envio para alterar.']);
        $this->assertSame(21, $schedule->entries()->count());
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'já está com o RH'));
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Com o RH para aprovação')->assertSee('Retirar o envio')->assertDontSee('id="ws-type-open"', false);

        // Retirar o envio destrava; reenviar volta a travar.
        $this->actingAs($this->coordinator)->post(route('work-schedules.recall', $schedule))->assertSessionHas('success');
        $this->assertSame(WorkSchedule::STATUS_DRAFT, $schedule->fresh()->status);
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))->assertSessionHas('success');

        // O RH vê a fila na lista e o cartão de aprovação na escala.
        $this->actingAs($this->hr())->get(route('work-schedules.index'))->assertOk()
            ->assertSee('Aguardando a aprovação do RH')->assertSee('Coordenação Portaria');
        $this->actingAs($this->hr())->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Aprovação do RH')->assertSee('Aprovar e publicar')->assertSee('Devolver ao setor');

        // Devolver pede motivo; devolvida, o setor lê o motivo e volta a mexer.
        $this->actingAs($this->hr())->post(route('work-schedules.return', $schedule), ['return_reason' => ''])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'motivo da devolução'));
        $this->actingAs($this->hr())->post(route('work-schedules.return', $schedule), ['return_reason' => 'A Maria precisa folgar no dia 15.'])
            ->assertSessionHas('success');
        $schedule->refresh();
        $this->assertSame(WorkSchedule::STATUS_DRAFT, $schedule->status);
        $this->assertTrue($schedule->isReturned());
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Devolvida pelo RH')->assertSee('A Maria precisa folgar no dia 15.');
        $this->actingAs($this->coordinator)->get(route('work-schedules.index', ['mes' => '2027-01']))->assertOk()->assertSee('Devolvida pelo RH');
        $this->actingAs($this->hr())->post(route('work-schedules.approve', $schedule))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'não está com o RH'));

        // Corrige, reenvia (a devolução some) e o RH aprova: aí publica.
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => $this->weekdays($shift, ['2027-01-15'], ['2027-01-16'])]);
        $this->publishViaHr($schedule);
        $schedule->refresh();
        $this->assertSame(WorkSchedule::STATUS_PUBLISHED, $schedule->status);
        $this->assertFalse($schedule->isReturned());
        $this->assertNull($schedule->return_reason);
        $version = $schedule->latestVersion();
        $this->assertSame([1, $this->coordinator->id, $this->hr()->id], [$version->version, $version->submitted_by, $version->published_by]);
        $this->assertCount(21, $version->snapshot['entries']);
        $this->assertNotContains('2027-01-15', array_column($version->snapshot['entries'], 'date'));
        $this->actingAs($this->coordinator)->get(route('work-schedules.versions.show', [$schedule, $version]))->assertOk()
            ->assertSee('enviada por Coordenação Portaria')->assertSee('aprovada pelo RH');
    }

    /**
     * Avisos da aprovação (28/12/2026): o RH recebe o pop-up a cada envio; quem
     * enviou recebe a resposta (aprovada ou devolvida, com quem respondeu).
     */
    public function test_envio_avisa_o_rh_e_a_resposta_volta_para_quem_enviou(): void
    {
        $hr = $this->hr();
        // Aprova, mas não alcança a Portaria (sem "todas"): não é avisado.
        $this->grant('Comercial', [P::FUNCIONARIOS_ESCALA_APROVAR]);
        $farHr = $this->makeUser('Aprovador do Comercial');
        $this->joinSector($farHr, 'Comercial');

        $schedule = $this->openJanuary();
        $shift = $this->shift();
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => $this->weekdays($shift)]);

        $unread = fn (User $u, string $type) => DB::table('notifications')
            ->where('notifiable_id', $u->id)->whereNull('read_at')->where('data', 'like', '%"type":"' . $type . '"%')->get();

        // Enviou: o RH recebe, com pop-up; o setor e quem não alcança, não.
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))->assertSessionHas('success');
        $this->assertCount(1, $unread($hr, 'work_schedule_submitted'));
        $this->assertCount(0, $unread($farHr, 'work_schedule_submitted'));
        $this->assertSame(0, DB::table('notifications')->where('notifiable_id', $this->coordinator->id)->count());

        $this->actingAs($hr)->getJson(route('notifications.unreadJson'))->assertOk()
            ->assertJsonPath('popups.0.title', 'Escala para aprovar')
            ->assertJsonPath('popups.0.action', 'Abrir a escala')
            ->assertJsonPath('popups.0.message', fn ($m) => str_contains($m, 'Coordenação Portaria enviou a escala de Portaria'));

        // Retirou: o aviso do RH sai do pop-up (fica lido).
        $this->actingAs($this->coordinator)->post(route('work-schedules.recall', $schedule))->assertSessionHas('success');
        $this->assertCount(0, $unread($hr, 'work_schedule_submitted'));
        $this->actingAs($hr)->getJson(route('notifications.unreadJson'))->assertJsonCount(0, 'popups');

        // Reenviou e o RH devolveu: quem enviou recebe o motivo e quem devolveu.
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))->assertSessionHas('success');
        $this->assertCount(1, $unread($hr, 'work_schedule_submitted'));
        $this->actingAs($hr)->post(route('work-schedules.return', $schedule), ['return_reason' => 'Falta a folga do dia 15.'])->assertSessionHas('success');
        $this->assertCount(0, $unread($hr, 'work_schedule_submitted'));
        $returned = $unread($this->coordinator, 'work_schedule_returned');
        $this->assertCount(1, $returned);
        $this->assertStringContainsString('Analista do RH devolveu a escala de Portaria', json_decode($returned[0]->data, true)['message']);
        $this->assertStringContainsString('Falta a folga do dia 15.', json_decode($returned[0]->data, true)['message']);
        $this->actingAs($this->coordinator)->getJson(route('notifications.unreadJson'))
            ->assertJsonPath('popups.0.title', 'Escala devolvida pelo RH');

        // Reenviou e o RH aprovou: o retorno positivo, com a versão.
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))->assertSessionHas('success');
        $this->actingAs($hr)->post(route('work-schedules.approve', $schedule))->assertSessionHas('success');
        $approved = $unread($this->coordinator, 'work_schedule_approved');
        $this->assertCount(1, $approved);
        $this->assertStringContainsString('Analista do RH aprovou a escala de Portaria', json_decode($approved[0]->data, true)['message']);
        $this->assertStringContainsString('versão 1', json_decode($approved[0]->data, true)['message']);
        $this->assertCount(0, $unread($hr, 'work_schedule_submitted'));

        // Abrir pelo pop-up marca como lida e leva à escala.
        $id = $approved[0]->id;
        $this->actingAs($this->coordinator)->get(route('notifications.markRead', $id))
            ->assertRedirect(route('work-schedules.show', $schedule, false));
        $this->assertNotNull(DB::table('notifications')->where('id', $id)->value('read_at'));
    }

    public function test_rh_nao_aprova_se_a_escala_passou_a_ter_bloqueio(): void
    {
        $schedule = $this->openJanuary();
        $shift = $this->shift();
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => $this->weekdays($shift)]);
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))->assertSessionHas('success');

        // Depois do envio, a regra baixou o limite do dia: a escala passou a ter bloqueio.
        WorkScheduleRule::query()->update(['daily_minutes' => 8 * 60]);

        $this->actingAs($this->hr())->post(route('work-schedules.approve', $schedule))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Devolva ao setor'));
        $this->assertSame(0, $schedule->versions()->count());
        $this->assertSame(WorkSchedule::STATUS_PENDING, $schedule->fresh()->status);
    }

    public function test_bloqueio_impede_publicar(): void
    {
        $schedule = $this->openJanuary();
        $shift = $this->shift('L', '07:00', '18:00'); // 10h de trabalho

        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-05' => (string) $shift->id]]]);

        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'bloqueio'));
        $this->assertSame(WorkSchedule::STATUS_DRAFT, $schedule->fresh()->status);

        $this->assertSame(0, $schedule->versions()->count());
    }

    /** 29/12/2026: folga a mais avisa (não bloqueia), e a folga concedida pelo RH sai da conta. */
    public function test_folga_a_mais_so_avisa_e_folga_concedida_sai_da_conta(): void
    {
        $schedule = $this->openJanuary();
        $this->shift();
        $cells = $this->weekdays('07:00-16:24', ['2027-01-15']); // sexta 15/01 de folga: 3 na semana
        $save = fn () => $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();

        $save()->assertJsonPath('can_publish', true)->assertJsonPath('issues.0.code', 'weekly_rest_max')
            ->assertJsonPath('cells.' . $this->maria->id . '.2027-01-15', 'warn');
        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'justificativa'));

        // Só quem tem as Regras da Escala cadastra.
        $data = ['day_off_date' => '2027-01-15', 'day_off_name' => 'Folga do clube'];
        $this->actingAs($this->coordinator)->post(route('work-schedules.rules.days-off.store'), $data)->assertForbidden();
        $ti = $this->makeUser('TI');
        $this->joinSector($ti, 'TI');
        $this->actingAs($ti)->post(route('work-schedules.rules.days-off.store'), ['day_off_date' => ''])->assertSessionHasErrors(['day_off_date', 'day_off_name']);
        $this->actingAs($ti)->post(route('work-schedules.rules.days-off.store'), $data)->assertSessionHas('success');
        $this->actingAs($ti)->get(route('work-schedules.rules.index'))->assertOk()->assertSee('Folga do clube');

        $save()->assertJsonPath('issues', []);
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()->assertSee('Folga concedida: Folga do clube');

        // Excluída, o dia volta a contar.
        $dayOff = GrantedDayOff::firstOrFail();
        $this->actingAs($this->coordinator)->delete(route('work-schedules.rules.days-off.destroy', $dayOff))->assertForbidden();
        $this->actingAs($ti)->delete(route('work-schedules.rules.days-off.destroy', $dayOff))->assertSessionHas('success');
        $save()->assertJsonPath('issues.0.code', 'weekly_rest_max');

        // Sem a folga concedida, vai ao RH com a justificativa.
        $this->publishViaHr($schedule, ['justification' => 'Folga combinada com o setor.']);
    }

    public function test_aviso_de_ferias_publica_com_justificativa(): void
    {
        $this->maria->absences()->create(['type' => 'vacation', 'start_date' => '2027-01-04', 'end_date' => '2027-01-08']);
        $schedule = $this->openJanuary();
        $shift = $this->shift();

        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), [
            'cells' => $this->weekdays($shift, ['2027-01-04', '2027-01-06', '2027-01-07', '2027-01-08']), // de férias, trabalha no dia 05
        ]);

        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'justificativa'));

        $this->publishViaHr($schedule, ['justification' => 'Férias remarcadas.']);

        $version = $schedule->fresh()->latestVersion();
        $this->assertSame('Férias remarcadas.', $version->justification);
        $this->assertNotEmpty($version->snapshot['warnings']);
    }

    public function test_padrao_5x2_deixa_as_ferias_de_folga(): void
    {
        $this->maria->absences()->create(['type' => 'vacation', 'start_date' => '2027-01-11', 'end_date' => '2027-01-15']);
        $schedule = $this->openJanuary();
        $shift = $this->shift();

        $this->actingAs($this->coordinator)->post(route('work-schedules.pattern', $schedule), [
            'employee_id' => $this->maria->id,
            'pattern' => '5x2',
            'work_shift_id' => $shift->id,
            'off_weekdays' => [6, 7],
        ])->assertSessionHas('success');

        $this->assertSame(16, $schedule->entries()->count());
        $this->assertFalse($schedule->entries()->whereDate('date', '2027-01-12')->exists());
    }

    /**
     * A grade de pintar (21/12/2026): o padrão em JSON só devolve os dias, de
     * vários funcionários, sem gravar; o salvamento automático grava e devolve
     * a conferência, os totais e o estado.
     */
    public function test_grade_de_pintar_padrao_em_lote_e_salvamento_automatico(): void
    {
        $joao = Employee::create([
            'employee_code' => '22222', 'name' => 'João Souza', 'cpf' => '11144477735',
            'sector_id' => $this->sectorId('Portaria'), 'work_model' => Employee::MODEL_12X36, 'sex' => Employee::SEX_MALE,
        ]);
        $this->maria->absences()->create(['type' => 'vacation', 'start_date' => '2027-01-11', 'end_date' => '2027-01-15']);
        $schedule = $this->openJanuary();
        $shift = $this->shift();

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Pincel')->assertSee('Preencher com padrão')->assertSee('Trabalhando no dia');

        $dates = $this->actingAs($this->coordinator)->postJson(route('work-schedules.pattern', $schedule), [
            'employee_ids' => [$this->maria->id, $joao->id],
            'pattern' => '5x2',
            'work_shift_id' => $shift->id,
            'off_weekdays' => [6, 7],
        ])->assertOk()->assertJsonPath('shift_id', $shift->id)->json('dates');

        $this->assertCount(16, $dates[$this->maria->id]); // 21 dias úteis menos 5 de férias
        $this->assertCount(21, $dates[$joao->id]);
        $this->assertSame(0, $schedule->entries()->count(), 'O padrão em JSON não grava.');

        $this->actingAs($this->coordinator)->postJson(route('work-schedules.pattern', $schedule), [
            'employee_ids' => [$this->maria->id], 'pattern' => '5x2', 'work_shift_id' => $shift->id, 'off_weekdays' => [6],
        ])->assertStatus(422)->assertJsonValidationErrors('off_weekdays');

        $cells = [$joao->id => array_fill_keys($dates[$joao->id], (string) $shift->id)];
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])
            ->assertOk()
            ->assertJsonPath('status', WorkSchedule::STATUS_DRAFT)
            ->assertJsonPath('totals.' . $joao->id . '.days', 21)
            ->assertJsonPath('totals.' . $joao->id . '.label', '176h24')
            ->assertJsonStructure(['saved_at', 'status_label', 'can_publish', 'issues', 'cells']);
        $this->assertSame(21, $schedule->entries()->count());

        $outros = WorkShift::create([
            'sector_id' => $this->sectorId('Comercial'), 'name' => 'Outro', 'code' => 'X',
            'start_time' => '08:00', 'end_time' => '12:00', 'active' => true,
        ]);
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => [$joao->id => ['2027-01-05' => (string) $outros->id]]])
            ->assertStatus(422)->assertJson(['message' => 'A grade tem um turno que não é deste setor. Recarregue a tela.']);
        $this->assertSame(21, $schedule->entries()->count());
    }

    /** Filtros da grade: função (várias) e modalidade; só escondem linhas no navegador. */
    public function test_grade_tem_filtro_por_funcao_e_modalidade(): void
    {
        $this->maria->update(['position' => 'Porteira']);
        Employee::create([
            'employee_code' => '22222', 'name' => 'João Souza', 'cpf' => '11144477735', 'position' => 'Vigia',
            'sector_id' => $this->sectorId('Portaria'), 'work_model' => Employee::MODEL_12X36, 'sex' => Employee::SEX_MALE,
        ]);
        Employee::create([
            'employee_code' => '33333', 'name' => 'Ana Lima', 'cpf' => '39053344705',
            'sector_id' => $this->sectorId('Portaria'), 'work_model' => Employee::MODEL_5X2, 'sex' => Employee::SEX_FEMALE,
        ]);
        $schedule = $this->openJanuary();
        $this->shift();

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Todas as funções')->assertSee('Todas as modalidades')->assertSee('Sem função')
            ->assertSee('data-position="Porteira"', false)->assertSee('data-position="Vigia"', false)
            ->assertSee('data-model="12x36"', false)->assertSee('ws-filter-' . $this->sectorId('Portaria'), false);
    }

    public function test_compensacao_semanal_marcada_pelo_rh_libera_o_dia_de_8h30(): void
    {
        $schedule = $this->openJanuary();
        $long = $this->shift('L', '07:00', '16:30');  // 8h30 de trabalho
        $short = $this->shift('C', '07:00', '16:00'); // 8h00
        $cells = [$this->maria->id => [
            '2027-01-04' => (string) $long->id, '2027-01-05' => (string) $long->id, '2027-01-06' => (string) $long->id,
            '2027-01-07' => (string) $long->id, '2027-01-08' => (string) $short->id,
        ]];
        $dailyBlocks = fn ($response) => collect($response->json('issues'))->where('code', 'daily_limit')->count();

        $before = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $this->assertSame(4, $dailyBlocks($before));

        // O próprio setor não marca a compensação: é do RH, em Regras da Escala.
        $this->actingAs($this->coordinator)->put(route('work-schedules.rules.compensation.update'), ['sectors' => [$this->sectorId('Portaria')]])
            ->assertForbidden();

        $ti = $this->makeUser('TI');
        $this->joinSector($ti, 'TI');
        $this->actingAs($ti)->get(route('work-schedules.rules.index'))->assertOk()->assertSee('Compensação semanal')->assertSee('Portaria');
        $this->actingAs($ti)->put(route('work-schedules.rules.compensation.update'), ['sectors' => [$this->sectorId('Portaria')]])
            ->assertRedirect(route('work-schedules.rules.index'));
        $this->assertTrue((bool) DB::table('sectors')->where('id', $this->sectorId('Portaria'))->value('work_schedule_compensation'));
        $this->assertFalse((bool) DB::table('sectors')->where('id', $this->sectorId('Comercial'))->value('work_schedule_compensation'));

        $after = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $this->assertSame(0, $dailyBlocks($after));
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()->assertSee('Compensação semanal');

        // Desmarcar tudo volta a bloquear.
        $this->actingAs($ti)->put(route('work-schedules.rules.compensation.update'), [])->assertRedirect();
        $this->assertSame(0, DB::table('sectors')->where('work_schedule_compensation', true)->count());
    }

    /** 30/12/2026: a marca na ficha vale só para a pessoa, com o setor sem compensação. */
    public function test_compensacao_na_ficha_libera_so_a_pessoa(): void
    {
        $joao = Employee::create([
            'employee_code' => '22222', 'name' => 'João Souza', 'cpf' => '11144477735',
            'sector_id' => $this->sectorId('Portaria'), 'work_model' => Employee::MODEL_5X2, 'sex' => Employee::SEX_MALE,
        ]);
        $this->maria->update(['work_schedule_compensation' => true]);
        $schedule = $this->openJanuary();
        $week = array_fill_keys(['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07'], '08:00-17:30') + ['2027-01-08' => '08:00-17:00'];

        $response = $this->actingAs($this->coordinator)
            ->putJson(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => $week, $joao->id => $week]])->assertOk();

        $daily = collect($response->json('issues'))->where('code', 'daily_limit');
        $this->assertSame([$joao->id], $daily->pluck('employee_id')->unique()->values()->all());
        $this->assertEmpty(collect($response->json('issues'))->where('code', 'weekly_limit'));

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('comp.</span>', false)->assertSee('ao lado do nome pode ir até');
    }

    /**
     * Compensação marcada na grade (21/12/2026): o dia leva "id@ajuste" e a
     * saída anda sobre o turno, sem cadastrar turno especial.
     */
    public function test_compensacao_marcada_na_grade_ajusta_a_saida_sem_turno_novo(): void
    {
        $schedule = $this->openJanuary();
        $shift = $this->shift('M', '07:00', '16:24'); // 8h24
        $id = (string) $shift->id;
        $cells = [$this->maria->id => [
            '2027-01-04' => "{$id}@6", '2027-01-05' => "{$id}@6", '2027-01-06' => "{$id}@6",
            '2027-01-07' => "{$id}@6", '2027-01-08' => "{$id}@-24",
        ]];
        $dailyBlocks = fn ($response) => collect($response->json('issues'))->where('code', 'daily_limit')->count();

        // Sem o acordo do setor, os 4 dias de 8h30 bloqueiam (o de 8h00 não).
        $before = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $this->assertSame(4, $dailyBlocks($before));

        DB::table('sectors')->where('id', $this->sectorId('Portaria'))->update(['work_schedule_compensation' => true]);

        $after = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])
            ->assertOk()
            ->assertJsonPath('totals.' . $this->maria->id . '.label', '42h');
        $this->assertSame(0, $dailyBlocks($after));
        $this->assertSame(1, WorkShift::count(), 'Nenhum turno novo.');

        $monday = $schedule->entries()->whereDate('date', '2027-01-04')->first();
        $this->assertSame(['16:30', 6], [$monday->end_time, $monday->compensation_minutes]);
        $friday = $schedule->entries()->whereDate('date', '2027-01-08')->first();
        $this->assertSame(['16:00', -24], [$friday->end_time, $friday->compensation_minutes]);

        // A tela devolve o valor com o ajuste e mostra o selo.
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Compensação')->assertSee('data-comp="+6"', false)->assertSee('data-comp="−24"', false);

        // Entrada fora do formato, exagerada ou que apaga o turno é recusada.
        foreach (["{$id}@300", 'abc', "{$id}@-240x"] as $bad) {
            $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-11' => $bad]]])
                ->assertStatus(422);
        }
        $short = $this->shift('P', '08:00', '09:00');
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-11' => "{$short->id}@-60"]]])
            ->assertStatus(422)->assertJson(['message' => 'A compensação de 1h em 11/01 apaga o turno P inteiro.']);
        $this->assertSame(5, $schedule->entries()->count(), 'Nada mudou com a grade recusada.');

        // Publicada, a versão guarda a compensação e o PDF mostra "HH:MM a HH:MM".
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), [
            'cells' => [$this->maria->id => $cells[$this->maria->id] + $this->weekdays($shift)[$this->maria->id]],
        ])->assertOk();
        $this->publishViaHr($schedule);
        $snapshot = collect($schedule->fresh()->latestVersion()->snapshot['entries'])->keyBy('date');
        $this->assertSame(6, $snapshot['2027-01-04']['compensation']);
        $this->assertSame('16:30', $snapshot['2027-01-04']['end']);
    }

    /** Método manual (22/12/2026): a gestão digita entrada e saída; sem turno, o Lara calcula e confere igual. */
    public function test_metodo_manual_grava_horario_digitado_sem_turno_e_confere(): void
    {
        $schedule = $this->openJanuary();

        // Sem nenhum turno cadastrado a grade já é editável: dá para digitar.
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('id="ws-type-open"', false)->assertSee('id="ws-sheet"', false)->assertSee('Digitar horários');

        // Seg a qui 07:00–16:30 (8h30) e sex 08:00–17:00 (8h): 42h na semana.
        $cells = [$this->maria->id => [
            '2027-01-04' => '07:00-16:30', '2027-01-05' => '07:00-16:30', '2027-01-06' => '07:00-16:30',
            '2027-01-07' => '07:00-16:30', '2027-01-08' => '08:00-17:00',
            '2027-01-11' => '22:00-07:24', // passa da meia-noite: 9h24 - 1h = 8h24
        ]];
        $dailyBlocks = fn ($response) => collect($response->json('issues'))->where('code', 'daily_limit')->count();

        $before = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $this->assertSame(4, $dailyBlocks($before), 'Sem o acordo do setor, os 4 dias de 8h30 passam de 8h24.');

        DB::table('sectors')->where('id', $this->sectorId('Portaria'))->update(['work_schedule_compensation' => true]);
        $after = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])
            ->assertOk()->assertJsonPath('totals.' . $this->maria->id . '.label', '50h24');
        $this->assertSame(0, $dailyBlocks($after));
        $this->assertSame([], collect($after->json('issues'))->where('code', 'weekly_limit')->all());

        $monday = $schedule->entries()->whereDate('date', '2027-01-04')->first();
        $this->assertNull($monday->work_shift_id);
        $this->assertSame(['07:00', '16:30', 0], [$monday->start_time, $monday->end_time, $monday->compensation_minutes]);
        $this->assertSame(0, WorkShift::count(), 'Nenhum turno criado.');

        // A grade devolve o horário digitado e mostra o ✎.
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Digitado 07:00 a 16:30')->assertSee('is-manual', false)
            ->assertSee('o Lara sugere a saída')
            // Folga escrita na grade e com botão na folha; bloqueios da Conferência na folha.
            ->assertSee('<span class="ws-off">folga</span>', false)->assertSee('id="ws-qf-off"', false)->assertSee('id="ws-sheet-issues"', false);

        // Dez horas de trabalho bloqueiam mesmo com o acordo (teto 10h24 não, 11h sim).
        $long = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-04' => '07:00-19:00']]])->assertOk();
        $this->assertSame(1, $dailyBlocks($long));

        // Horário que não existe, entrada igual à saída e lixo são recusados, sem mexer na grade.
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-05' => '25:00-16:00']]])
            ->assertStatus(422)->assertJson(['message' => 'O horário 25:00 em 05/01 não existe.']);
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-05' => '07:00-07:00']]])
            ->assertStatus(422)->assertJson(['message' => 'A entrada e a saída de 05/01 são iguais (07:00).']);
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-05' => '07:00-16:30@6']]])
            ->assertStatus(422);
        $this->assertSame(1, $schedule->entries()->count());

        // Publicada: a versão guarda os horários; Minha escala e PDF usam os horários, não o turno.
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $this->weekdays('07:00-16:24')])->assertOk();
        $this->publishViaHr($schedule);
        $snapshot = collect($schedule->fresh()->latestVersion()->snapshot['entries'])->keyBy('date');
        $this->assertSame(['07:00', '16:24', ''], [$snapshot['2027-01-04']['start'], $snapshot['2027-01-04']['end'], $snapshot['2027-01-04']['code']]);
    }

    /** PDF (21/12/2026): A4 em pé, semanas de segunda a domingo (desde 23/12/2026), entrada sobre a saída (30/12/2026) e só de quem for escolhido. */
    public function test_pdf_em_pe_por_semana_e_so_dos_escolhidos(): void
    {
        $joao = Employee::create([
            'employee_code' => '22222', 'name' => 'João Souza', 'cpf' => '11144477735',
            'sector_id' => $this->sectorId('Portaria'), 'work_model' => Employee::MODEL_5X2, 'sex' => Employee::SEX_MALE,
        ]);
        $schedule = $this->openJanuary();
        $shift = $this->shift();
        $cells = $this->weekdays($shift);
        $cells[$joao->id] = $cells[$this->maria->id];
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => $cells]);
        $this->publishViaHr($schedule);
        $version = $schedule->fresh()->latestVersion();

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('data-pdf-picker', false)->assertSee('Baixar PDF')->assertSee('Limpar a escala');

        $all = $this->actingAs($this->coordinator)->get(route('work-schedules.versions.pdf', [$schedule, $version]))->assertOk();
        $this->assertStringNotContainsString('parcial', $all->headers->get('content-disposition'));

        $some = $this->actingAs($this->coordinator)->get(route('work-schedules.versions.pdf', [$schedule, $version, 'funcionarios' => [$joao->id]]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('-parcial.pdf', $some->headers->get('content-disposition'));

        $this->actingAs($this->coordinator)->from(route('work-schedules.show', $schedule))
            ->get(route('work-schedules.versions.pdf', [$schedule, $version, 'funcionarios' => [999999]]))
            ->assertRedirect(route('work-schedules.show', $schedule))->assertSessionHas('error');

        // O HTML do PDF (segunda a domingo desde 23/12/2026): janeiro/2027 começa numa
        // sexta, então a 1ª semana vai de 01/01 a 03/01 (segunda a quinta vazias).
        $controller = app(\App\Http\Controllers\WorkSchedule\WorkScheduleController::class);
        $weeks = (fn () => $this->weeks($schedule))->call($controller);
        $this->assertCount(5, $weeks);
        $this->assertNull($weeks[0][0]);
        $this->assertSame('2027-01-01', $weeks[0][4]->toDateString());
        $this->assertSame('2027-01-03', $weeks[0][6]->toDateString());
        $this->assertSame('2027-01-31', $weeks[4][6]->toDateString());

        $data = (fn () => $this->versionData($schedule, $version))->call($controller);
        $html = view('work-schedules.pdf', $data + ['weeks' => $weeks, 'total' => 2])->render();
        $this->assertStringContainsString('07:00<br><span class="out">16:24</span>', $html);
        $this->assertStringContainsString('Semana de 04/01 a 10/01', $html);
        $this->assertStringContainsString('<div class="dn">2º DOM</div>', $html);
        $this->assertStringContainsString('Semanas de segunda a domingo', $html);
        $this->assertStringContainsString('FOLGA', $html);
    }

    /** Formatos do PDF, férias/afastado escritos e totais só na tela (30/12/2026). */
    public function test_pdf_em_quatro_formatos_sem_totais_e_totais_na_tela(): void
    {
        $joao = Employee::create([
            'employee_code' => '22222', 'name' => 'João Souza', 'cpf' => '11144477735',
            'sector_id' => $this->sectorId('Portaria'), 'work_model' => Employee::MODEL_5X2, 'sex' => Employee::SEX_MALE,
            'admission_date' => '2027-01-04',
        ]);
        $joao->absences()->create(['type' => 'leave', 'start_date' => '2027-01-18', 'end_date' => '2027-01-24', 'notes' => 'Cirurgia no joelho']);
        $this->maria->absences()->create(['type' => 'vacation', 'start_date' => '2027-01-11', 'end_date' => '2027-01-17']);

        $schedule = $this->openJanuary();
        $shift = $this->shift();
        $id = (string) $shift->id;
        $away = fn (array $dates, string $from, string $to) => array_filter($dates, fn ($d) => $d < $from || $d > $to, ARRAY_FILTER_USE_KEY);
        $all = $this->weekdays($shift)[$this->maria->id];
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => [
            $this->maria->id => $away($all, '2027-01-11', '2027-01-17'),
            $joao->id => array_fill_keys(array_keys($away($away($all, '2027-01-01', '2027-01-03'), '2027-01-18', '2027-01-24')), '07:00-16:24'),
        ]])->assertSessionHasNoErrors();
        $this->publishViaHr($schedule);
        $version = $schedule->fresh()->latestVersion();

        // A versão guarda por que o dia não é folga, sem o motivo do afastamento.
        $this->assertSame('vacation', $version->statusesFor($this->maria->id)['2027-01-11']);
        $this->assertSame('out', $version->statusesFor($joao->id)['2027-01-03']);
        $this->assertSame('leave', $version->statusesFor($joao->id)['2027-01-20']);
        $this->assertStringNotContainsString('joelho', json_encode($version->snapshot, JSON_UNESCAPED_UNICODE));

        $controller = app(\App\Http\Controllers\WorkSchedule\WorkScheduleController::class);
        $data = (fn () => $this->versionData($schedule, $version) + ['weeks' => $this->weeks($schedule), 'total' => 2])->call($controller);
        $html = fn (string $format) => view('work-schedules.pdf', $data + ['format' => $format])->render();

        foreach (['semanal' => '', 'mes' => '-mes', 'individual' => '-individual', 'turno' => '-turno'] as $format => $suffix) {
            $pdf = $this->actingAs($this->coordinator)->get(route('work-schedules.versions.pdf', [$schedule, $version, 'formato' => $format]))
                ->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringContainsString("escala-portaria-2027-01-v1{$suffix}.pdf", $pdf->headers->get('content-disposition'));

            // Nenhum formato leva total por pessoa.
            $this->assertStringContainsString('FÉRIAS', mb_strtoupper($html($format)));
            $this->assertStringNotContainsString('Total', $html($format));
            $this->assertStringNotContainsString('134h24', $html($format));
        }

        $this->assertStringContainsString('AFASTADO', $html('semanal'));
        $this->assertStringContainsString('Trabalhando no dia', $html('mes'));
        $this->assertStringContainsString('colspan="7">FÉRIAS', $html('mes'));
        $this->assertStringContainsString('Ciente: João Souza', $html('individual'));
        // Horário digitado igual ao do turno entra na mesma linha.
        $this->assertStringContainsString('Turno M<br><small>07:00 a 16:24</small>', $html('turno'));
        $this->assertStringContainsString('João S.', $html('turno'));

        // Formato desconhecido (ou lixo) cai no semanal.
        foreach (['xyz', ['mes']] as $bad) {
            $pdf = $this->actingAs($this->coordinator)->get(route('work-schedules.versions.pdf', [$schedule, $version, 'formato' => $bad]))->assertOk();
            $this->assertStringContainsString('2027-01-v1.pdf', $pdf->headers->get('content-disposition'));
        }

        // Os totais ficam na tela da versão: Maria 16 dias (134h24), 8 folgas (31 - 16 - 7 de férias).
        $page = $this->actingAs($this->coordinator)->get(route('work-schedules.versions.show', [$schedule, $version]))->assertOk()
            ->assertSee('data-month-totals', false)->assertSee('134h24')->assertSee('Férias')->assertSee('Afastado')
            ->assertSee('name="formato" value="turno"', false)->assertSee('Folha individual');
        $this->assertMatchesRegularExpression('/Maria da Silva<\/td>\s*<td[^>]*>16<\/td>\s*<td[^>]*>134h24<\/td>\s*<td[^>]*>8<\/td>\s*<td[^>]*>0<\/td>/', $page->getContent());
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()->assertSee('8 folga(s) · 0 dom.');

        // O RH também vê; quem só monta a escala do setor, não (nem na resposta do salvamento).
        $this->actingAs($this->hr())->get(route('work-schedules.versions.show', [$schedule, $version]))->assertOk()->assertSee('data-month-totals', false);
        $this->actingAs($this->hr())->get(route('work-schedules.show', $schedule))->assertOk()->assertSee('data-total-hours="' . $this->maria->id, false);
        $member = $this->makeUser('Auxiliar da Portaria');
        $this->joinSector($member, 'Portaria');
        // Coordenar outro setor não basta.
        $this->joinSector($member, 'Comercial', 'coordinator');
        $this->actingAs($member)->get(route('work-schedules.versions.show', [$schedule, $version]))->assertOk()
            ->assertSee('Maria da Silva')->assertDontSee('data-month-totals', false)->assertDontSee('134h24')->assertDontSee('42h');
        $this->actingAs($member)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertDontSee('data-total-hours="' . $this->maria->id, false)->assertDontSee('134h24')->assertDontSee('8 folga(s) · 0 dom.');
        $this->actingAs($member)->putJson(route('work-schedules.save', $schedule), ['cells' => []])->assertOk()->assertJsonMissingPath('totals');
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => []])->assertOk()->assertJsonStructure(['totals']);

        // Versão antiga, sem day_status nem nome do turno: continua abrindo em todos os formatos.
        $old = $version->snapshot;
        unset($old['day_status']);
        $old['entries'] = array_map(fn ($e) => array_diff_key($e, ['shift' => 1]), $old['entries']);
        DB::table('work_schedule_versions')->where('id', $version->id)->update(['snapshot' => json_encode($old)]);
        foreach (['semanal', 'mes', 'individual', 'turno'] as $format) {
            $this->actingAs($this->coordinator)->get(route('work-schedules.versions.pdf', [$schedule, $version, 'formato' => $format]))->assertOk();
        }
        $this->actingAs($this->coordinator)->get(route('work-schedules.versions.show', [$schedule, $version]))->assertOk()
            ->assertSee('Esta versão é anterior a 30/12/2026');
    }

    public function test_semana_que_atravessa_o_mes_soma_a_escala_de_dezembro(): void
    {
        // Janeiro/2027 começa numa sexta: a 1ª semana é de 28/12 a 03/01.
        $shift = $this->shift();
        $this->actingAs($this->coordinator)
            ->post(route('work-schedules.open'), ['sector_id' => $this->sectorId('Portaria'), 'month' => '2026-12'])
            ->assertRedirect();
        $december = WorkSchedule::whereDate('month', '2026-12-01')->firstOrFail();
        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $december), ['cells' => [$this->maria->id => array_fill_keys(
            ['2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31'], (string) $shift->id,
        )]]);
        $this->assertSame(4, $december->entries()->count());

        $january = $this->openJanuary();
        $this->assertNotSame($december->id, $january->id);

        // Só 01 e 02/01 em janeiro (16h48), mas a semana soma os 4 dias de dezembro: 50h24.
        $cells = [$this->maria->id => ['2027-01-01' => (string) $shift->id, '2027-01-02' => (string) $shift->id]];
        $response = $this->actingAs($this->coordinator)->postJson(route('work-schedules.validate', $january), ['cells' => $cells])
            ->assertOk()
            ->assertJsonPath('can_publish', false)
            ->assertJsonPath('cells.' . $this->maria->id . '.2027-01-01', 'block');
        $messages = collect($response->json('issues'))->where('code', 'weekly_limit')->pluck('message')->all();
        $this->assertContains('Semana de 28/12 a 03/01: 50h24 de trabalho; o limite é 42h.', $messages);

        // Sem dezembro, os mesmos dois dias passam na semana.
        $december->entries()->delete();
        $response = $this->actingAs($this->coordinator)->postJson(route('work-schedules.validate', $january), ['cells' => $cells])->assertOk();
        $this->assertSame([], collect($response->json('issues'))->where('code', 'weekly_limit')->all());

        // A grade mostra 28 a 31/12 só para leitura (sem data-e: o pincel não alcança).
        $december->entries()->create([
            'employee_id' => $this->maria->id, 'date' => '2026-12-30', 'work_shift_id' => $shift->id,
            'start_time' => '07:00', 'end_time' => '16:24',
        ]);
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $january), ['cells' => $cells])->assertOk();
        $html = $this->actingAs($this->coordinator)->get(route('work-schedules.show', $january))->assertOk()->getContent();
        // Coluna "Sem." depois de cada domingo (5 semanas), com o mês vizinho: 30/12 + 01 e 02/01 = 25h12.
        $this->assertSame(5, substr_count($html, '<th class="ws-wk"'));
        $this->assertMatchesRegularExpression('/data-week="' . $this->maria->id . '\|2026-12-28"[^>]*>25h12</', $html);
        $this->assertMatchesRegularExpression('/data-week="' . $this->maria->id . '\|2027-01-04"[^>]*>—</', $html);
        // Na célula, entrada em cima e saída embaixo (também no dia do mês vizinho).
        $this->assertStringContainsString('<span class="ws-t"><span>07:00</span><span>16:24</span></span>', $html);
        $this->assertStringContainsString('is-edge-work" title="30/12', $html);
        $this->assertStringContainsString('Mês vizinho (só leitura, conta na semana)', $html);
        $this->assertStringContainsString('30/12 · 07:00 a 16:24 (8h24) · escala de dezembro · Portaria · conta na semana de 28/12 a 03/01', $html);
        $this->assertStringContainsString('28/12 · nada na escala de dezembro', $html);
        $this->assertStringNotContainsString('data-d="2026-12-30"', $html);
        // 31/01/2027 é domingo: nada de fevereiro depois do mês.
        $this->assertStringNotContainsString('escala de fevereiro', $html);
    }

    public function test_turno_de_outro_setor_e_recusado_e_turno_usado_fica_inativo(): void
    {
        $schedule = $this->openJanuary();
        $other = WorkShift::create([
            'sector_id' => $this->sectorId('Comercial'), 'name' => 'Outro', 'code' => 'X',
            'start_time' => '08:00', 'end_time' => '12:00', 'active' => true,
        ]);

        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-05' => (string) $other->id]]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'turno'));
        $this->assertSame(0, $schedule->entries()->count());

        $shift = $this->shift();
        $this->actingAs($this->coordinator)->get(route('work-schedules.shifts.index'))->assertOk()
            ->assertSee('Turno M')->assertDontSee('Outro');

        $this->actingAs($this->coordinator)->post(route('work-schedules.shifts.store'), [
            'sector_id' => $this->sectorId('Comercial'), 'name' => 'Intruso', 'code' => 'I', 'start_time' => '08:00', 'end_time' => '12:00',
        ])->assertForbidden();

        $this->actingAs($this->coordinator)->put(route('work-schedules.save', $schedule), ['cells' => [$this->maria->id => ['2027-01-05' => (string) $shift->id]]]);
        $this->actingAs($this->coordinator)->delete(route('work-schedules.shifts.destroy', $shift))->assertRedirect();

        $this->assertFalse($shift->fresh()->active);
        $this->assertSame(1, $schedule->entries()->count());
    }

    public function test_cadastro_exige_modelo_de_trabalho_e_sexo_na_ficha(): void
    {
        $ti = $this->makeUser('RH');
        $this->joinSector($ti, 'TI');

        $this->actingAs($ti)->get(route('employees.show', $this->maria))->assertOk()
            ->assertSee('Modelo de trabalho')->assertSee('Feminino');
    }

    public function test_intervalo_por_setor_marcado_pelo_rh_muda_a_conta(): void
    {
        $schedule = $this->openJanuary();
        // Seg a sex 07:00–16:54: 8h54 com 1h de intervalo; 8h24 com 1h30.
        $cells = $this->weekdays('07:00-16:54');
        $blocks = fn ($response) => collect($response->json('issues'))->where('severity', 'block')->pluck('code')->unique()->values()->all();

        $before = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $this->assertContains('daily_limit', $blocks($before));

        // O setor não marca o próprio intervalo: é do RH, em Regras da Escala.
        $this->actingAs($this->coordinator)->put(route('work-schedules.rules.breaks.update'), ['breaks' => [$this->sectorId('Portaria') => '1:30']])
            ->assertForbidden();

        $ti = $this->makeUser('TI');
        $this->joinSector($ti, 'TI');
        $this->actingAs($ti)->get(route('work-schedules.rules.index'))->assertOk()->assertSee('Intervalo por setor');

        // Fora da faixa (do intervalo da regra ao máximo da CLT) é recusado.
        $this->actingAs($ti)->from(route('work-schedules.rules.index'))
            ->put(route('work-schedules.rules.breaks.update'), ['breaks' => [$this->sectorId('Portaria') => '0:45']])
            ->assertRedirect()->assertSessionHasErrors('breaks.' . $this->sectorId('Portaria'));
        $this->actingAs($ti)->from(route('work-schedules.rules.index'))
            ->put(route('work-schedules.rules.breaks.update'), ['breaks' => [$this->sectorId('Portaria') => '2:30']])
            ->assertSessionHasErrors('breaks.' . $this->sectorId('Portaria'));
        $this->assertNull(DB::table('sectors')->where('id', $this->sectorId('Portaria'))->value('work_schedule_break_minutes'));

        $this->actingAs($ti)->put(route('work-schedules.rules.breaks.update'), ['breaks' => [$this->sectorId('Portaria') => '1:30', $this->sectorId('Comercial') => '']])
            ->assertRedirect(route('work-schedules.rules.index'));
        $this->assertSame(90, (int) DB::table('sectors')->where('id', $this->sectorId('Portaria'))->value('work_schedule_break_minutes'));
        $this->assertNull(DB::table('sectors')->where('id', $this->sectorId('Comercial'))->value('work_schedule_break_minutes'));

        // Com 1h30, as mesmas semanas fecham 42h e passam limpas (21 dias × 8h24).
        $after = $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $this->assertSame([], $blocks($after));
        $this->assertSame('176h24', $after->json('totals.' . $this->maria->id . '.label'));
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()->assertSee('Intervalo 1h30');
        $this->actingAs($this->coordinator)->get(route('work-schedules.shifts.index', ['sector_id' => $this->sectorId('Portaria')]))
            ->assertOk()->assertSee('desconta 90 minutos');

        // Igual ao da regra = volta a seguir a regra.
        $this->actingAs($ti)->put(route('work-schedules.rules.breaks.update'), ['breaks' => [$this->sectorId('Portaria') => '1:00']])->assertRedirect();
        $this->assertNull(DB::table('sectors')->where('id', $this->sectorId('Portaria'))->value('work_schedule_break_minutes'));
    }

    // --- Ajustes de 28/12/2026 -------------------------------------------------------

    public function test_cargo_de_confianca_fica_de_fora_da_escala(): void
    {
        $chefe = Employee::create([
            'employee_code' => '22222', 'name' => 'Rita Gerente', 'cpf' => '11144477735',
            'sector_id' => $this->sectorId('Portaria'), 'work_model' => Employee::MODEL_5X2, 'sex' => Employee::SEX_FEMALE,
        ]);
        $schedule = $this->openJanuary();
        $shift = $this->shift();
        $cells = $this->weekdays($shift);
        $cells[$chefe->id] = $cells[$this->maria->id];
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $this->assertSame(42, $schedule->entries()->count());

        $chefe->update(['trust_position' => true]);
        CarbonImmutable::setTestNow('2027-01-10');

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Maria da Silva')->assertDontSee('Rita Gerente');
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertStatus(422);

        // Os dias antigos não vão para a versão, e voltam se a marca sair.
        $this->publishViaHr($schedule);
        $snapshot = $schedule->fresh()->latestVersion()->snapshot;
        $this->assertSame([$this->maria->id], array_column($snapshot['employees'], 'id'));
        $this->assertCount(21, $snapshot['entries']);
        $chefe->update(['trust_position' => false]);
        $this->assertCount(2, $schedule->employees());

        // Num mês já encerrado, quem trabalhou nele continua na escala.
        $chefe->update(['trust_position' => true]);
        CarbonImmutable::setTestNow('2027-02-10');
        $this->assertCount(2, $schedule->employees());
        CarbonImmutable::setTestNow();
    }

    public function test_varios_rascunhos_guardam_e_voltam_a_grade(): void
    {
        $schedule = $this->openJanuary();
        $shift = $this->shift();
        $optionA = $this->weekdays($shift);
        $optionB = $this->weekdays('08:00-17:24', ['2027-01-29'], ['2027-01-30']);
        $save = fn (array $cells) => $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk();
        $grid = fn () => $schedule->entries()->orderBy('date')->get()->map(fn ($e) => $e->date->toDateString() . $e->start_time . $e->end_time . $e->work_shift_id)->all();
        $store = fn (string $name) => $this->actingAs($this->coordinator)->post(route('work-schedules.drafts.store', $schedule), ['draft_name' => $name]);

        $save($optionA);
        $gridA = $grid();
        $store('Opção A')->assertRedirect(route('work-schedules.show', $schedule))->assertSessionHas('success');
        $save($optionB);
        $gridB = $grid();
        $store('Opção B')->assertSessionHas('success');
        $store('')->assertSessionHasErrors('draft_name');
        $this->assertSame($gridB, $grid(), 'Guardar não mexe na grade.');

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Rascunhos (2)')->assertSee('Opção A')->assertSee('Opção B');

        // O turno muda de horário depois: o rascunho volta como foi guardado.
        $shift->update(['start_time' => '09:00', 'end_time' => '18:24']);
        [$a, $b] = [$schedule->drafts()->where('name', 'Opção A')->first(), $schedule->drafts()->where('name', 'Opção B')->first()];
        $this->actingAs($this->coordinator)->post(route('work-schedules.drafts.load', [$schedule, $a]))->assertSessionHas('success');
        $this->assertSame($gridA, $grid());
        $this->assertSame(0, $schedule->drafts()->where('is_backup', true)->count(), 'A grade trocada já estava guardada na Opção B.');

        // Mudança não guardada vira a cópia automática ao abrir outro rascunho.
        $save($this->weekdays($shift, ['2027-01-22'], ['2027-01-23']));
        $unsaved = $grid();
        $this->actingAs($this->coordinator)->post(route('work-schedules.drafts.load', [$schedule, $b]))->assertSessionHas('success');
        $this->assertSame($gridB, $grid());
        $backup = $schedule->drafts()->where('is_backup', true)->firstOrFail();
        $this->actingAs($this->coordinator)->put(route('work-schedules.drafts.update', [$schedule, $backup]))->assertSessionHas('error');
        $this->actingAs($this->coordinator)->post(route('work-schedules.drafts.load', [$schedule, $backup]))->assertSessionHas('success');
        $this->assertSame($unsaved, $grid());

        // Atualizar troca o conteúdo; excluir não mexe na grade.
        $this->actingAs($this->coordinator)->put(route('work-schedules.drafts.update', [$schedule, $a]))->assertSessionHas('success');
        $this->assertContains('2027-01-23', array_column($a->fresh()->entries, 'date'));
        $this->actingAs($this->coordinator)->delete(route('work-schedules.drafts.destroy', [$schedule, $b]))->assertSessionHas('success');
        $this->assertNull($b->fresh());
        $this->assertSame($unsaved, $grid());

        // Rascunho de outra escala, outro setor e grade com o RH: não.
        $other = WorkSchedule::create(['sector_id' => $this->sectorId('Portaria'), 'month' => '2027-02-01', 'status' => 'draft']);
        $this->actingAs($this->coordinator)->post(route('work-schedules.drafts.load', [$other, $a]))->assertNotFound();
        $this->grant('Comercial', [P::FUNCIONARIOS_ESCALA_EDITAR]);
        $outsider = $this->makeUser('Do Comercial');
        $this->joinSector($outsider, 'Comercial');
        $this->actingAs($outsider)->post(route('work-schedules.drafts.store', $schedule), ['draft_name' => 'X'])->assertForbidden();
        $this->actingAs($outsider)->post(route('work-schedules.drafts.load', [$schedule, $a]))->assertForbidden();

        $this->actingAs($this->coordinator)->post(route('work-schedules.submit', $schedule))->assertSessionHas('success');
        $this->actingAs($this->coordinator)->post(route('work-schedules.drafts.load', [$schedule, $a]))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'está com o RH'));
        $this->assertSame($unsaved, $grid());
    }

    public function test_previa_em_pdf_antes_de_enviar_ao_rh(): void
    {
        $schedule = $this->openJanuary();
        $this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $this->weekdays('07:00-16:24', plus: ['2027-01-16'])])->assertOk(); // 6 dias na semana

        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()
            ->assertSee('Prévia em PDF')->assertSee('id="ws-preview-top"', false)->assertSee('id="ws-preview-submit"', false);

        // Os quatro formatos da versão valem para a prévia, na tela e no arquivo.
        $screen = $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule));
        foreach (['semanal' => '', 'mes' => '-mes', 'individual' => '-individual', 'turno' => '-turno'] as $format => $suffix) {
            $url = route('work-schedules.preview', [$schedule, 'formato' => $format]);
            $screen->assertSee($url, false);
            $pdf = $this->actingAs($this->coordinator)->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringContainsString("escala-portaria-2027-01-previa{$suffix}.pdf", $pdf->headers->get('content-disposition'));
            if ($format === 'individual') { // a tarja da prévia não empurra a folha para a segunda página
                $this->assertSame(1, preg_match_all('~/Type\s*/Page\b(?!s)~', $pdf->getContent()));
            }
        }

        // Abre mesmo com bloqueio, no navegador, sem criar versão.
        $pdf = $this->actingAs($this->coordinator)->get(route('work-schedules.preview', $schedule))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('inline', $pdf->headers->get('content-disposition'));
        $this->assertStringContainsString('escala-portaria-2027-01-previa.pdf', $pdf->headers->get('content-disposition'));
        $this->assertSame(0, $schedule->versions()->count());

        $controller = app(\App\Http\Controllers\WorkSchedule\WorkScheduleController::class);
        $preview = app(\App\Services\WorkSchedule\WorkScheduleService::class)->preview($schedule);
        $html = view('work-schedules.pdf', (fn () => $this->snapshotData($schedule, $preview['snapshot']) + ['weeks' => $this->weeks($schedule)])->call($controller)
            + ['version' => null, 'preview' => $preview, 'total' => 1])->render();
        $this->assertStringContainsString('PRÉVIA', $html);
        $this->assertStringContainsString('2 bloqueio(s)', $html);
        $this->assertStringContainsString('07:00<br><span class="out">16:24</span>', $html);

        $this->actingAs($this->makeUser('Sem Acesso'))->get(route('work-schedules.preview', $schedule))->assertForbidden();
        $this->grant('Comercial', [P::FUNCIONARIOS_ESCALA_EDITAR]);
        $outsider = $this->makeUser('Do Comercial');
        $this->joinSector($outsider, 'Comercial');
        $this->actingAs($outsider)->get(route('work-schedules.preview', $schedule))->assertForbidden();
    }

    public function test_limite_de_horas_por_setor_marcado_pelo_rh(): void
    {
        $schedule = $this->openJanuary();
        $portaria = $this->sectorId('Portaria');
        $cells = $this->weekdays('07:00-16:24');
        $codes = fn () => collect($this->actingAs($this->coordinator)->putJson(route('work-schedules.save', $schedule), ['cells' => $cells])->assertOk()->json('issues'))
            ->pluck('code')->unique()->values()->all();
        $this->assertSame([], $codes());

        $this->actingAs($this->coordinator)->put(route('work-schedules.rules.hours.update'), ['daily' => [$portaria => '7:00']])->assertForbidden();

        $ti = $this->makeUser('TI');
        $this->joinSector($ti, 'TI');
        $put = fn (array $data) => $this->actingAs($ti)->from(route('work-schedules.rules.index'))->put(route('work-schedules.rules.hours.update'), $data);
        $this->actingAs($ti)->get(route('work-schedules.rules.index'))->assertOk()->assertSee('Limite de horas por setor');

        // Nunca acima da regra.
        $put(['daily' => [$portaria => '9:00'], 'weekly' => [$portaria => '44:00']])
            ->assertSessionHasErrors(["daily.{$portaria}", "weekly.{$portaria}"]);

        $put(['daily' => [$portaria => '7:00'], 'weekly' => [$portaria => '35:00', $this->sectorId('Comercial') => '']])->assertSessionHas('success');
        $this->assertSame([420, 2100], array_values((array) DB::table('sectors')->where('id', $portaria)
            ->first(['work_schedule_daily_minutes', 'work_schedule_weekly_minutes'])));
        $this->assertSame(['daily_limit', 'weekly_limit'], $codes());
        $this->actingAs($this->coordinator)->get(route('work-schedules.show', $schedule))->assertOk()->assertSee('Limite 7h por dia, 35h na semana');

        // Igual ao da regra = volta a seguir a regra.
        $put(['daily' => [$portaria => '8:24'], 'weekly' => [$portaria => '42:00']])->assertSessionHas('success');
        $this->assertNull(DB::table('sectors')->where('id', $portaria)->value('work_schedule_weekly_minutes'));
        $this->assertSame([], $codes());
    }
}
