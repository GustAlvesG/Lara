<?php

namespace Tests\Unit\WorkSchedule;

use App\Services\WorkSchedule\EmployeeProfile;
use App\Services\WorkSchedule\Limits;
use App\Services\WorkSchedule\PatternGenerator;
use App\Services\WorkSchedule\ScheduleContext;
use App\Services\WorkSchedule\ScheduleContextBuilder;
use App\Services\WorkSchedule\ScheduleValidator;
use App\Services\WorkSchedule\ValidationResult;
use App\Services\WorkSchedule\WorkedShift;
use App\Services\WorkSchedule\WorkTime;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * As travas da escala de funcionários, sem banco (o motor é puro). Janeiro de
 * 2027 começa numa sexta: a primeira semana (28/12 a 03/01) atravessa o mês.
 *
 * Regras de 21/12/2026: 5x2 até 8h24 por dia + 1h de intervalo, 42h de
 * segunda a domingo, 2 folgas na semana; 12x36 plantão de 12h e 36h de
 * descanso, sem a trava semanal; funcionária com 2 domingos de folga no mês;
 * férias e afastamento só avisam.
 */
class ScheduleRulesTest extends TestCase
{
    private const DAY_5X2 = ['07:00', '16:24']; // 9h24 de permanência = 8h24 de trabalho

    private function limits(): array
    {
        return [
            new Limits(CarbonImmutable::parse('2026-12-16'), 42 * 60, 8 * 60 + 24, 60, 2, 120),
            new Limits(CarbonImmutable::parse('2027-12-16'), 40 * 60, 8 * 60, 60, 2, 120),
        ];
    }

    private function employee(int $id = 1, string $model = '5x2', ?string $sex = 'M', array $extra = []): EmployeeProfile
    {
        return new EmployeeProfile(
            id: $id,
            name: "Pessoa {$id}",
            workModel: $model,
            sex: $sex,
            admission: $extra['admission'] ?? null,
            termination: $extra['termination'] ?? null,
            trashed: $extra['trashed'] ?? false,
            absences: $extra['absences'] ?? [],
            weeklyCompensation: $extra['compensation'] ?? false,
        );
    }

    /**
     * @param  array<string, array{0: string, 1: string}|true>  $days  data => [entrada, saída] (true = turno 5x2 padrão)
     */
    private function validate(array $employees, array $days, string $month = '2027-01-01', array $others = [], array $holidays = [], bool $compensation = false, array $granted = []): ValidationResult
    {
        $context = new ScheduleContext(CarbonImmutable::parse($month), [], [], $this->limits());
        $shifts = [];

        foreach ([[$days, true], [$others, false]] as [$byEmployee, $own]) {
            foreach ($byEmployee as $employeeId => $dates) {
                foreach ($dates as $date => $times) {
                    [$start, $end] = $times === true ? self::DAY_5X2 : $times;
                    $shifts[] = ScheduleContextBuilder::shift($context, $employeeId, $date, $start, $end, $own, $own ? '' : 'Portaria');
                }
            }
        }

        $profiles = [];
        foreach ($employees as $employee) {
            $profiles[$employee->id] = $employee;
        }

        return (new ScheduleValidator())->validate(
            new ScheduleContext(CarbonImmutable::parse($month), $profiles, $shifts, $this->limits(), $holidays, $compensation, grantedDaysOff: $granted),
        );
    }

    /** Segunda a sexta de janeiro/2027, 07:00–16:24. */
    private function weekdaysOfJanuary(): array
    {
        return array_fill_keys(PatternGenerator::fiveByTwo(CarbonImmutable::parse('2027-01-01'), [6, 7]), true);
    }

    // --- Conta de horas -------------------------------------------------------

    public function test_intervalo_e_descontado_sozinho(): void
    {
        $this->assertSame(504, WorkTime::workMinutes(WorkTime::spanMinutes('07:00', '16:24'), 60));
        $this->assertSame(480, WorkTime::spanMinutes('22:00', '06:00'));
        $this->assertSame(255, WorkTime::workMinutes(WorkTime::spanMinutes('08:00', '12:30'), 60)); // 15 min
        $this->assertSame(240, WorkTime::workMinutes(240, 60)); // até 4h, sem intervalo
    }

    public function test_cinco_por_dois_dentro_da_regra_passa_limpo(): void
    {
        $result = $this->validate([$this->employee(sex: 'F')], [1 => $this->weekdaysOfJanuary()]);

        $this->assertSame([], $result->codes());
        $this->assertTrue($result->canPublish());
    }

    // --- 5x2 -------------------------------------------------------------------

    public function test_dia_acima_de_8h24_bloqueia(): void
    {
        $result = $this->validate([$this->employee()], [1 => ['2027-01-05' => ['07:00', '17:00']]]);

        $this->assertContains('daily_limit', $result->codes());
        $this->assertFalse($result->canPublish());
        $this->assertSame(['2027-01-05'], $result->blocks()[0]->dates);
    }

    /** 4 dias de 8h30 e 1 de 8h00 (seg–sex) = 42h: a semana fecha, o dia passa das 8h24. */
    private function compensatedWeek(): array
    {
        $days = [];
        foreach (['04', '05', '06', '07'] as $d) {
            $days["2027-01-{$d}"] = ['07:00', '16:30']; // 8h30 de trabalho
        }
        $days['2027-01-08'] = ['07:00', '16:00']; // 8h00

        return $days;
    }

    public function test_dia_de_8h30_sem_compensacao_bloqueia_e_sugere_o_acordo(): void
    {
        $result = $this->validate([$this->employee()], [1 => $this->compensatedWeek() + $this->weekdaysOfJanuary()]);

        $this->assertSame(['daily_limit'], array_values(array_unique($result->codes())));
        $this->assertCount(4, $result->blocks());
        $this->assertStringContainsString('compensação semanal', $result->blocks()[0]->message);
    }

    public function test_setor_com_compensacao_aceita_8h30_quando_a_semana_fecha_42h(): void
    {
        $result = $this->validate([$this->employee()], [1 => $this->compensatedWeek() + $this->weekdaysOfJanuary()], compensation: true);

        $this->assertSame([], $result->codes());
        $this->assertTrue($result->canPublish());
    }

    /** 30/12/2026: o administrativo do Comercial compensa; o resto do setor, não. */
    public function test_compensacao_so_da_pessoa_nao_libera_o_resto_do_setor(): void
    {
        $days = $this->compensatedWeek() + $this->weekdaysOfJanuary();
        $result = $this->validate([$this->employee(1, extra: ['compensation' => true]), $this->employee(2)], [1 => $days, 2 => $days]);

        $this->assertCount(4, $result->blocks());
        $this->assertSame([2], array_values(array_unique(array_map(fn ($i) => $i->employeeId, $result->blocks()))));

        // Cinco dias de 8h30 = 42h30: o dia passa, a semana bloqueia.
        $days['2027-01-08'] = ['08:00', '17:30'];
        $codes = $this->validate([$this->employee(1, extra: ['compensation' => true])], [1 => $days])->codes();
        $this->assertContains('weekly_limit', $codes);
        $this->assertNotContains('daily_limit', $codes);
    }

    public function test_compensacao_tem_teto_de_duas_horas_por_dia(): void
    {
        // 07:00–18:24 = 10h24 de trabalho (8h24 + 2h): no teto. 07:00–18:30 passa.
        $ok = $this->validate([$this->employee()], [1 => ['2027-01-05' => ['07:00', '18:24']]], compensation: true);
        $this->assertNotContains('daily_limit', $ok->codes());

        $over = $this->validate([$this->employee()], [1 => ['2027-01-05' => ['07:00', '18:30']]], compensation: true);
        $this->assertContains('daily_limit', $over->codes());
        $this->assertStringContainsString('10h24', $over->blocks()[0]->message);
    }

    public function test_compensacao_nao_libera_a_semana(): void
    {
        $days = $this->compensatedWeek();
        $days['2027-01-08'] = ['07:00', '16:30']; // 5 × 8h30 = 42h30

        $result = $this->validate([$this->employee()], [1 => $days], compensation: true);

        $this->assertContains('weekly_limit', $result->codes());
        $this->assertNotContains('daily_limit', $result->codes());
    }

    public function test_seis_dias_na_semana_passam_das_42h_e_deixam_uma_folga(): void
    {
        $days = [];
        foreach (['04', '05', '06', '07', '08', '09'] as $d) {
            $days["2027-01-{$d}"] = ['07:00', '15:00']; // 7h de trabalho × 6 = 42h: no limite de horas
        }
        $result = $this->validate([$this->employee()], [1 => $days]);
        $this->assertNotContains('weekly_limit', $result->codes());
        $this->assertContains('weekly_rest', $result->codes());

        $days['2027-01-09'] = self::DAY_5X2; // 7h × 5 + 8h24 = 43h24
        $this->assertContains('weekly_limit', $this->validate([$this->employee()], [1 => $days])->codes());
    }

    public function test_semana_de_segunda_a_domingo_atravessa_o_mes(): void
    {
        // 28 a 31/12 na escala de dezembro + 01 e 02/01 nesta: 6 dias de 8h24.
        $december = ['2026-12-28' => true, '2026-12-29' => true, '2026-12-30' => true, '2026-12-31' => true];
        $result = $this->validate([$this->employee()], [1 => ['2027-01-01' => true, '2027-01-02' => true]], others: [1 => $december]);

        $this->assertContains('weekly_limit', $result->codes());
        $this->assertContains('weekly_rest', $result->codes());
        // Só os dias desta escala são destacados.
        foreach ($result->blocks() as $issue) {
            foreach ($issue->dates as $date) {
                $this->assertStringStartsWith('2027-01', $date);
            }
        }
    }

    public function test_descanso_de_11h_entre_um_dia_e_outro(): void
    {
        $result = $this->validate([$this->employee()], [1 => [
            '2027-01-05' => ['14:00', '23:24'],
            '2027-01-06' => ['07:00', '16:24'],
        ]]);

        $this->assertContains('rest_between', $result->codes());
    }

    public function test_sete_dias_seguidos_bloqueiam_e_seis_passam(): void
    {
        $days = [];
        foreach (range(4, 9) as $d) {
            $days[sprintf('2027-01-%02d', $d)] = ['08:00', '12:00']; // 4h: sem estourar horas
        }
        $this->assertNotContains('consecutive_days', $this->validate([$this->employee()], [1 => $days])->codes());

        $days['2027-01-10'] = ['08:00', '12:00'];
        $result = $this->validate([$this->employee()], [1 => $days]);
        $this->assertContains('consecutive_days', $result->codes());
        $this->assertSame(['2027-01-10'], $result->blocks()[array_search('consecutive_days', array_map(fn ($i) => $i->code, $result->blocks()))]->dates);
    }

    public function test_dias_seguidos_atravessam_a_semana(): void
    {
        // Folga seg/ter na semana de 04/01 e sáb/dom na de 11/01: duas folgas em cada
        // semana, mas qua 06 a sex 15 dá 10 dias seguidos — bloqueia.
        $days = [];
        foreach (range(6, 15) as $d) {
            $days[sprintf('2027-01-%02d', $d)] = ['08:00', '12:00'];
        }

        $result = $this->validate([$this->employee()], [1 => $days]);

        $this->assertNotContains('weekly_rest', $result->codes());
        $this->assertContains('consecutive_days', $result->codes());
    }

    public function test_feriado_so_avisa_no_5x2(): void
    {
        $holidays = ['2027-01-01' => 'Confraternização Universal'];

        $five = $this->validate([$this->employee()], [1 => $this->weekdaysOfJanuary()], holidays: $holidays);
        $this->assertSame(['holiday'], $five->codes());
        $this->assertTrue($five->canPublish());

        $twelve = $this->validate([$this->employee(model: '12x36')], [1 => ['2027-01-01' => ['07:00', '19:00']]], holidays: $holidays);
        $this->assertNotContains('holiday', $twelve->codes());
    }

    public function test_limite_segue_a_vigencia(): void
    {
        // Semana de 20 a 26/12/2027 (depois de 16/12/2027: 40h e 8h por dia).
        $days = [];
        foreach (['20', '21', '22', '23', '24'] as $d) {
            $days["2027-12-{$d}"] = self::DAY_5X2;
        }

        $codes = $this->validate([$this->employee()], [1 => $days], '2027-12-01')->codes();

        $this->assertContains('daily_limit', $codes);
        $this->assertContains('weekly_limit', $codes);
    }

    // --- 12x36 ---------------------------------------------------------------------

    public function test_doze_por_trinta_e_seis_dia_sim_dia_nao_passa_e_ignora_as_42h(): void
    {
        $days = array_fill_keys(
            PatternGenerator::twelveByThirtySix(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-02')),
            ['07:00', '19:00'],
        );

        $result = $this->validate([$this->employee(model: '12x36')], [1 => $days]);

        // Semanas de 4 plantões (44h) não bloqueiam no 12x36 (decisão de 21/12/2026).
        $this->assertSame([], $result->codes());
    }

    public function test_doze_por_trinta_e_seis_exige_36h_e_plantao_de_12h(): void
    {
        $result = $this->validate([$this->employee(model: '12x36')], [1 => [
            '2027-01-04' => ['07:00', '19:00'],
            '2027-01-05' => ['07:00', '19:00'],
            '2027-01-08' => ['07:00', '20:00'],
        ]]);

        $this->assertContains('rest_between', $result->codes());
        $this->assertContains('shift_length', $result->codes());
    }

    // --- Todos -------------------------------------------------------------------

    public function test_funcionaria_precisa_de_dois_domingos_de_folga(): void
    {
        // Domingos de janeiro/2027: 03, 10, 17, 24 e 31. Trabalha em quatro deles.
        $days = [];
        foreach (['03', '10', '17', '24'] as $d) {
            $days["2027-01-{$d}"] = ['08:00', '12:00'];
        }

        $female = $this->validate([$this->employee(sex: 'F')], [1 => $days]);
        $this->assertContains('female_sundays', $female->codes());
        $sundays = array_values(array_filter($female->blocks(), fn ($i) => $i->code === 'female_sundays'));
        $this->assertSame(['2027-01-03', '2027-01-10', '2027-01-17', '2027-01-24'], $sundays[0]->dates);

        $this->assertNotContains('female_sundays', $this->validate([$this->employee(sex: 'M')], [1 => $days])->codes());

        unset($days['2027-01-24']);
        $this->assertNotContains('female_sundays', $this->validate([$this->employee(sex: 'F')], [1 => $days])->codes());
    }

    public function test_ferias_e_afastamento_so_avisam(): void
    {
        $absences = [['type' => 'vacation', 'label' => 'Férias', 'start' => '2027-01-04', 'end' => '2027-01-15']];

        $days = array_filter($this->weekdaysOfJanuary(), fn ($d) => $d < '2027-01-04' || $d > '2027-01-15', ARRAY_FILTER_USE_KEY);
        $result = $this->validate([$this->employee(extra: ['absences' => $absences])], [1 => $days + ['2027-01-05' => true]]);

        $this->assertSame(['absence'], $result->codes());
        $this->assertTrue($result->canPublish());
        $this->assertStringContainsString('férias', $result->warnings()[0]->message);
    }

    public function test_cadastro_incompleto_e_fora_do_contrato_bloqueiam(): void
    {
        $result = $this->validate([
            new EmployeeProfile(1, 'Sem modelo', null, null),
            $this->employee(2, extra: ['admission' => '2027-01-10']),
            $this->employee(3, extra: ['termination' => '2027-01-05']),
        ], [
            1 => ['2027-01-05' => true],
            2 => ['2027-01-05' => true],
            3 => ['2027-01-05' => true],
        ]);

        $this->assertContains('profile_work_model', $result->codes());
        $this->assertContains('profile_sex', $result->codes());
        $this->assertCount(2, array_filter($result->blocks(), fn ($i) => $i->code === 'not_employed'));
    }

    public function test_mesmo_dia_em_outra_escala_bloqueia(): void
    {
        $result = $this->validate([$this->employee()], [1 => ['2027-01-05' => true]], others: [1 => ['2027-01-05' => ['17:00', '22:00']]]);

        $this->assertContains('other_schedule', $result->codes());
    }

    public function test_turno_da_noite_ocupa_o_dia_seguinte(): void
    {
        $shift = new WorkedShift(1, '2027-01-05', CarbonImmutable::parse('2027-01-05 22:00'), CarbonImmutable::parse('2027-01-06 06:00'), 420);
        $this->assertSame(['2027-01-05', '2027-01-06'], $shift->touchedDates());

        $midnight = new WorkedShift(1, '2027-01-05', CarbonImmutable::parse('2027-01-05 15:00'), CarbonImmutable::parse('2027-01-06 00:00'), 480);
        $this->assertSame(['2027-01-05'], $midnight->touchedDates());
    }

    public function test_padroes_do_mes(): void
    {
        $january = CarbonImmutable::parse('2027-01-01');

        $this->assertCount(21, PatternGenerator::fiveByTwo($january, [6, 7]));
        $plantoes = PatternGenerator::twelveByThirtySix($january, CarbonImmutable::parse('2027-01-02'));
        $this->assertCount(15, $plantoes);
        $this->assertSame('2027-01-02', $plantoes[0]);
        $this->assertNotContains('2027-01-01', $plantoes);
    }

    // --- Máximo de folgas (28/12/2026; só avisa desde 29/12/2026) -------------------------------------------

    private function restMax(ValidationResult $result): array
    {
        return array_values(array_filter($result->warnings(), fn ($i) => $i->code === 'weekly_rest_max'));
    }

    public function test_terceira_folga_na_semana_so_avisa(): void
    {
        $days = $this->weekdaysOfJanuary();
        unset($days['2027-01-13']); // quarta: 3 folgas na semana de 11 a 17/01

        $result = $this->validate([$this->employee()], [1 => $days]);
        $issues = $this->restMax($result);

        $this->assertTrue($result->canPublish());
        $this->assertCount(1, $issues);
        $this->assertSame('Semana de 11/01 a 17/01: 3 folgas; o máximo é 2.', $issues[0]->message);
        $this->assertSame(['2027-01-13', '2027-01-16', '2027-01-17'], $issues[0]->dates);

        // O 12x36 folga dia sim, dia não: a regra não é dele.
        $this->assertSame([], $this->restMax($this->validate([$this->employee(model: '12x36')], [1 => $days])));
    }

    public function test_ausencia_feriado_e_fora_do_contrato_nao_sao_folga_a_mais(): void
    {
        $days = $this->weekdaysOfJanuary();
        unset($days['2027-01-13']);

        $away = [['type' => 'leave', 'label' => 'Afastamento', 'start' => '2027-01-13', 'end' => '2027-01-13']];
        $this->assertSame([], $this->restMax($this->validate([$this->employee(extra: ['absences' => $away])], [1 => $days])));
        $this->assertSame([], $this->restMax($this->validate([$this->employee()], [1 => $days], holidays: ['2027-01-13' => 'Aniversário da cidade'])));

        // Admitido numa quinta: segunda a quarta não são folga.
        $hired = array_filter($this->weekdaysOfJanuary(), fn ($d) => $d >= '2027-01-14', ARRAY_FILTER_USE_KEY);
        $this->assertSame([], $this->restMax($this->validate([$this->employee(extra: ['admission' => '2027-01-14'])], [1 => $hired])));
    }

    public function test_maximo_de_folgas_na_semana_que_atravessa_o_mes(): void
    {
        // Dezembro sem nada marcado: 28 a 31/12 não contam; sáb e dom são as 2 folgas.
        $days = $this->weekdaysOfJanuary();
        $this->assertSame([], $this->restMax($this->validate([$this->employee()], [1 => $days])));

        // Dezembro montado com a quinta 31/12 de folga: com sáb e dom são 3.
        $december = ['2026-12-28' => true, '2026-12-29' => true, '2026-12-30' => true];
        $issues = $this->restMax($this->validate([$this->employee()], [1 => $days], others: [1 => $december]));
        $this->assertCount(1, $issues);
        $this->assertSame(['2027-01-02', '2027-01-03'], $issues[0]->dates, 'Só os dias desta escala são destacados.');
    }

    public function test_semana_sem_nenhum_dia_marcado_nao_e_conferida(): void
    {
        // Mês inteiro em branco: nada a dizer.
        $this->assertSame([], $this->validate([$this->employee()], [])->codes());

        // Dezembro só com a última semana (28 a 31/12), para montar janeiro: as
        // outras semanas estão em branco e janeiro ainda não foi montado.
        $lastWeek = ['2026-12-28' => true, '2026-12-29' => true, '2026-12-30' => true, '2026-12-31' => true];
        $this->assertSame([], $this->validate([$this->employee(sex: 'F')], [1 => $lastWeek], '2026-12-01')->codes());

        // Um dia marcado basta para conferir a semana, e só ela.
        $issues = $this->restMax($this->validate([$this->employee()], [1 => ['2027-01-13' => true]]));
        $this->assertCount(1, $issues);
        $this->assertSame('Semana de 11/01 a 17/01: 6 folgas; o máximo é 2.', $issues[0]->message);
    }

    public function test_folga_concedida_pelo_clube_nao_conta_no_maximo(): void
    {
        // Sexta 01/01 de folga + sábado e domingo, com dezembro montado: 3 folgas.
        $december = ['2026-12-28' => true, '2026-12-29' => true, '2026-12-30' => true, '2026-12-31' => true];
        $days = $this->weekdaysOfJanuary();
        unset($days['2027-01-01']);
        $granted = ['2027-01-01' => 'Folga de Ano-Novo'];

        $this->assertCount(1, $this->restMax($this->validate([$this->employee()], [1 => $days], others: [1 => $december])));
        $this->assertSame([], $this->validate([$this->employee()], [1 => $days], others: [1 => $december], granted: $granted)->codes());

        // Quem trabalha no dia não recebe aviso (não é feriado), e a folga a mais em outro dia continua avisando.
        $this->assertSame([], $this->validate([$this->employee()], [1 => $this->weekdaysOfJanuary()], granted: $granted)->codes());
        unset($december['2026-12-30']);
        $this->assertCount(1, $this->restMax($this->validate([$this->employee()], [1 => $days], others: [1 => $december], granted: $granted)));

        // A folga concedida não afrouxa o mínimo: ela continua valendo como folga.
        $sixDays = ['2027-01-04' => true, '2027-01-05' => true, '2027-01-06' => true, '2027-01-07' => true, '2027-01-09' => true];
        $this->assertNotContains('weekly_rest', $this->validate([$this->employee()], [1 => $sixDays], granted: ['2027-01-08' => 'Ponte'])->codes());
    }

    // --- Limite de horas do setor (28/12/2026) -------------------------------------

    public function test_limite_de_horas_do_setor_so_reduz_o_da_regra(): void
    {
        $limits = $this->limits()[0];
        $this->assertSame([420, 2160], [$limits->withSectorHours(420, 2160)->dailyMinutes, $limits->withSectorHours(420, 2160)->weeklyMinutes]);
        $this->assertSame([504, 2520], [$limits->withSectorHours(600, 3000)->dailyMinutes, $limits->withSectorHours(600, 3000)->weeklyMinutes]);

        // Setor em 8h12: vale 8h12 na regra de 8h24 e 8h quando a lei baixar.
        $context = new ScheduleContext(CarbonImmutable::parse('2027-12-01'), [], [], $this->limits(), sectorBreakMinutes: 90, sectorDailyMinutes: 492);
        $this->assertSame([492, 90], [$context->limitsOn('2027-12-01')->dailyMinutes, $context->limitsOn('2027-12-01')->breakMinutes]);
        $this->assertSame(480, $context->limitsOn('2027-12-20')->dailyMinutes);
    }

    // --- Intervalo do setor ------------------------------------------------------

    public function test_intervalo_do_setor_fica_entre_o_da_regra_e_o_maximo(): void
    {
        $limits = $this->limits()[0];

        $this->assertSame(60, $limits->withSectorBreak(null)->breakMinutes);
        $this->assertSame(60, $limits->withSectorBreak(45)->breakMinutes, 'Nunca abaixo do da regra.');
        $this->assertSame(90, $limits->withSectorBreak(90)->breakMinutes);
        $this->assertSame(Limits::BREAK_MAX, $limits->withSectorBreak(300)->breakMinutes, 'Nunca acima do máximo da CLT.');
        $this->assertSame($limits->dailyMinutes, $limits->withSectorBreak(90)->dailyMinutes, 'O limite do dia não muda.');
    }

    public function test_intervalo_do_setor_muda_a_conta_do_dia_e_as_travas(): void
    {
        $month = CarbonImmutable::parse('2027-01-01');
        $context = new ScheduleContext($month, [], [], $this->limits(), sectorBreakMinutes: 90);

        // 07:00–16:54 com 1h30 de intervalo = 8h24; com a regra (1h) seria 8h54.
        $this->assertSame(504, ScheduleContextBuilder::shift($context, 1, '2027-01-05', '07:00', '16:54', true)->workMinutes);
        // Dia de outra escala conta com o intervalo do setor dela.
        $this->assertSame(534, ScheduleContextBuilder::shift($context, 1, '2027-01-05', '07:00', '16:54', false, 'Outro', null)->workMinutes);
        $this->assertSame(504, ScheduleContextBuilder::shift($context, 1, '2027-01-05', '07:00', '16:54', false, 'Outro', 90)->workMinutes);
        $this->assertSame(90, $context->limitsOn('2027-01-05')->breakMinutes);
        $this->assertSame(60, $context->ruleLimitsOn('2027-01-05')->breakMinutes);

        // A semana de 5 dias de 07:00–16:54 fecha 42h: passa limpa com 1h30, bloqueia com 1h.
        $days = array_fill_keys(PatternGenerator::fiveByTwo($month, [6, 7]), ['07:00', '16:54']);
        $build = function (?int $break) use ($month, $days) {
            $context = new ScheduleContext($month, [], [], $this->limits(), sectorBreakMinutes: $break);
            $shifts = [];
            foreach ($days as $date => [$start, $end]) {
                $shifts[] = ScheduleContextBuilder::shift($context, 1, $date, $start, $end, true);
            }

            return (new ScheduleValidator())->validate(
                new ScheduleContext($month, [1 => $this->employee(sex: 'F')], $shifts, $this->limits(), [], false, $break),
            );
        };
        $this->assertSame([], $build(90)->codes());
        $this->assertContains('daily_limit', $build(null)->codes());
        $this->assertContains('weekly_limit', $build(null)->codes());
    }
}
