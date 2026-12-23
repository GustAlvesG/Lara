<?php

namespace Tests\Feature;

use App\Authorization\Permissions as P;
use App\Authorization\UserAccess;
use App\Models\HomeAssistantOverride;
use App\Models\ScheduleRules;
use App\Models\User;
use App\Services\ScheduleRuleWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * Regras de locação (23/12/2026): validação, gravação pelo ScheduleRuleWriter
 * e o bloqueio que acende as luzes (agendamento do Home Assistant amarrado
 * pela coluna schedule_rule_id).
 *
 * Sem RefreshDatabase (ver ScheduleLightingTest): só as tabelas usadas, no
 * SQLite :memory: do phpunit.xml. O usuário é mockado (User preso ao mysql).
 */
class ScheduleRuleWriterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();

        DB::table('weekdays')->insert(collect(range(1, 7))->map(fn ($id) => ['id' => $id, 'name' => "dia {$id}"])->all());
        DB::table('contactors')->insert([
            ['id' => 1, 'name' => 'Tênis 1 e 2', 'entity_id' => 'switch.tenis_12'],
            ['id' => 2, 'name' => 'Tênis 3', 'entity_id' => 'switch.tenis_3'],
        ]);
        DB::table('place_groups')->insert([
            ['id' => 1, 'name' => 'Tênis'],
            ['id' => 2, 'name' => 'Futebol'],
        ]);
        DB::table('places')->insert([
            ['id' => 10, 'name' => 'Quadra 1', 'place_group_id' => 1, 'status_id' => 1, 'contactor_id' => 1],
            ['id' => 11, 'name' => 'Quadra 2', 'place_group_id' => 1, 'status_id' => 1, 'contactor_id' => 1],
            ['id' => 12, 'name' => 'Quadra 3', 'place_group_id' => 1, 'status_id' => 1, 'contactor_id' => 2],
            ['id' => 13, 'name' => 'Saibro', 'place_group_id' => 1, 'status_id' => 1, 'contactor_id' => null],
            ['id' => 20, 'name' => 'Campo', 'place_group_id' => 2, 'status_id' => 1, 'contactor_id' => null],
        ]);

        Carbon::setTestNow('2026-12-23 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_cria_bloqueio_sem_luz(): void
    {
        $this->salvar($this->dados())
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('redirect', route('place-group.show', 1) . '#regras');

        $rule = ScheduleRules::with('places')->sole();
        $this->assertSame('exclude', $rule->type);
        $this->assertSame([10, 11], $rule->places->pluck('id')->sort()->values()->all());
        $this->assertSame([1, 7], $rule->weekdayIds());
        $this->assertSame('Sáb e dom', $rule->weekdaysLabel());
        $this->assertSame('18:00 às 22:00', $rule->timeLabel());
        $this->assertSame('De 24/12/2026 a 26/12/2026', $rule->periodLabel());
        $this->assertSame(ScheduleRules::PHASE_UPCOMING, $rule->phase());
        $this->assertSame(0, HomeAssistantOverride::count());
    }

    public function test_validacao_em_portugues(): void
    {
        $this->salvar(['place_group_id' => 1, 'type' => 'exclude', 'all_day' => false, 'start_time' => '20:00', 'end_time' => '18:00', 'end_date' => '2026-12-01', 'start_date' => '2026-12-24'])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Dê um nome à regra.')
            ->assertJsonPath('errors.weekdays.0', 'Marque pelo menos um dia da semana.')
            ->assertJsonPath('errors.places.0', 'Marque pelo menos uma quadra.')
            ->assertJsonPath('errors.end_time.0', 'O término precisa ser depois do início, no mesmo dia.')
            ->assertJsonPath('errors.end_date.0', 'A data de término não pode ser antes do início.');

        // Quadra de outra modalidade não entra.
        $this->salvar($this->dados(['places' => [10, 20]]))
            ->assertStatus(422)
            ->assertJsonPath('errors.places.0', 'Marque só quadras desta modalidade.');

        $this->assertSame(0, ScheduleRules::count());
    }

    public function test_dia_inteiro_descarta_os_horarios(): void
    {
        $this->salvar($this->dados(['all_day' => true, 'start_time' => '', 'end_time' => '']))->assertOk();

        $rule = ScheduleRules::sole();
        $this->assertNull($rule->start_time);
        $this->assertTrue($rule->isAllDay());
        $this->assertSame('O dia inteiro', $rule->timeLabel());
    }

    public function test_bloqueio_com_luz_cria_agendamento_do_home_assistant(): void
    {
        $this->salvar($this->dados(['places' => [10, 11, 12, 13], 'lights' => true, 'lights_on' => '17:30', 'lights_off' => '23:30']), [P::HOME_ASSISTANT])
            ->assertOk();

        $rule = ScheduleRules::sole();
        $override = HomeAssistantOverride::with(['contactors', 'weekdays', 'windows'])->sole();

        $this->assertSame($rule->id, (int) $override->schedule_rule_id);
        $this->assertSame('Bloqueio: Torneio de Natal', $override->name);
        $this->assertSame('schedule_override', $override->mode);
        $this->assertSame(ScheduleRuleWriter::LIGHT_PRIORITY, $override->priority);
        $this->assertSame(ScheduleRuleWriter::LIGHT_ORIGIN, $override->origin);
        $this->assertSame('2026-12-24', $override->start_date->format('Y-m-d'));
        $this->assertSame('2026-12-26', $override->end_date->format('Y-m-d'));
        // Contator repetido (quadras 1 e 2) entra uma vez; quadra sem luz não entra.
        $this->assertSame([1, 2], $override->contactors->pluck('id')->sort()->values()->all());
        $this->assertSame([1, 7], $override->weekdays->pluck('id')->sort()->values()->all());
        $this->assertSame(['17:30', '23:30', 'on'], [$override->windows->sole()->turn_on_at, $override->windows->sole()->turn_off_at, $override->windows->sole()->state]);
        $this->assertSame(7, (int) $override->created_by);

        // Sábado 26/12 às 20h a luz está mandada acender; sexta 25/12 não é dia da regra.
        $this->assertTrue($override->stateAt(Carbon::parse('2026-12-26 20:00')));
        $this->assertNull($override->stateAt(Carbon::parse('2026-12-25 20:00')));
    }

    public function test_luz_estendida_alem_do_bloqueio(): void
    {
        // Bloqueio das 18h às 20h; a luz acende 1h antes e apaga 15 min depois.
        $this->salvar($this->dados(['start_time' => '18:00', 'end_time' => '20:00', 'lights' => true, 'lights_on' => '17:00', 'lights_off' => '20:15']), [P::HOME_ASSISTANT])
            ->assertOk();

        $this->assertSame('18:00 às 20:00', ScheduleRules::sole()->timeLabel());
        $override = HomeAssistantOverride::with('windows')->sole();
        $this->assertSame(['17:00', '20:15'], [$override->windows->sole()->turn_on_at, $override->windows->sole()->turn_off_at]);
        $this->assertTrue($override->stateAt(Carbon::parse('2026-12-26 17:05')));
        $this->assertTrue($override->stateAt(Carbon::parse('2026-12-26 20:10')));
        $this->assertNull($override->stateAt(Carbon::parse('2026-12-26 20:20')));
    }

    public function test_quem_mexe_so_na_agenda_tambem_acende(): void
    {
        $this->salvar($this->dados(['lights' => true, 'lights_on' => '18:00', 'lights_off' => '22:00']), [P::RESERVAS_LUZ])->assertOk();

        $this->assertSame(1, HomeAssistantOverride::count());
    }

    public function test_sem_permissao_de_luz_o_pedido_de_luz_e_ignorado(): void
    {
        $this->salvar($this->dados(['lights' => true, 'lights_on' => '18:00', 'lights_off' => '22:00']))->assertOk();

        $this->assertSame(1, ScheduleRules::count());
        $this->assertSame(0, HomeAssistantOverride::count());
    }

    public function test_luz_pedida_sem_quadra_com_luz_e_recusada(): void
    {
        $this->salvar($this->dados(['places' => [13], 'lights' => true, 'lights_on' => '18:00', 'lights_off' => '22:00']), [P::HOME_ASSISTANT])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('lights');

        $this->assertSame(0, ScheduleRules::count(), 'Nada fica gravado pela metade.');
    }

    public function test_luz_exige_horarios(): void
    {
        $this->salvar($this->dados(['lights' => true, 'lights_on' => '', 'lights_off' => '']), [P::HOME_ASSISTANT])
            ->assertStatus(422)
            ->assertJsonPath('errors.lights_on.0', 'Informe a hora de acender as luzes.')
            ->assertJsonValidationErrorFor('lights_off');
    }

    public function test_editar_a_regra_reescreve_o_agendamento_e_desmarcar_apaga(): void
    {
        $this->salvar($this->dados(['lights' => true, 'lights_on' => '18:00', 'lights_off' => '22:00']), [P::HOME_ASSISTANT]);
        $rule = ScheduleRules::sole();

        $this->editar($rule->id, $this->dados(['name' => 'Torneio de Ano Novo', 'end_date' => '2026-12-31', 'weekdays' => [6, 7, 1], 'places' => [12], 'lights' => true, 'lights_on' => '19:00', 'lights_off' => '01:00']), [P::HOME_ASSISTANT])
            ->assertOk();

        $override = HomeAssistantOverride::with(['contactors', 'weekdays', 'windows'])->sole();
        $this->assertSame('Bloqueio: Torneio de Ano Novo', $override->name);
        $this->assertSame('2026-12-31', $override->end_date->format('Y-m-d'));
        $this->assertSame([2], $override->contactors->pluck('id')->all());
        $this->assertSame([1, 6, 7], $override->weekdays->pluck('id')->sort()->values()->all());
        $this->assertSame('19:00', $override->windows->sole()->turn_on_at);
        // Janela que passa da meia-noite: a madrugada de sábado é da sexta.
        $this->assertTrue($override->stateAt(Carbon::parse('2026-12-26 00:30')));

        $this->editar($rule->id, $this->dados(['places' => [12], 'lights' => false]), [P::HOME_ASSISTANT])->assertOk();
        $this->assertSame(0, HomeAssistantOverride::count());
        $this->assertSame(0, DB::table('home_assistant_override_windows')->count());
    }

    public function test_sem_permissao_de_luz_a_luz_existente_acompanha_a_regra(): void
    {
        $this->salvar($this->dados(['lights' => true, 'lights_on' => '18:00', 'lights_off' => '22:00']), [P::HOME_ASSISTANT]);
        $rule = ScheduleRules::sole();

        // Quem só configura reservas muda datas e quadras; não manda "lights" e a luz não some.
        $this->editar($rule->id, $this->dados(['end_date' => '2026-12-27', 'places' => [10, 12]]))->assertOk();

        $override = HomeAssistantOverride::with(['contactors', 'windows'])->sole();
        $this->assertSame('2026-12-27', $override->end_date->format('Y-m-d'));
        $this->assertSame([1, 2], $override->contactors->pluck('id')->sort()->values()->all());
        $this->assertSame('18:00', $override->windows->sole()->turn_on_at);
    }

    public function test_virar_inclusao_ou_excluir_a_regra_apaga_a_luz(): void
    {
        $this->salvar($this->dados(['lights' => true, 'lights_on' => '18:00', 'lights_off' => '22:00']), [P::HOME_ASSISTANT]);
        $rule = ScheduleRules::sole();

        $this->editar($rule->id, $this->dados(['type' => 'include']))->assertOk();
        $this->assertSame(0, HomeAssistantOverride::count());

        $this->editar($rule->id, $this->dados(['lights' => true, 'lights_on' => '18:00', 'lights_off' => '22:00']), [P::HOME_ASSISTANT]);
        $this->assertSame(1, HomeAssistantOverride::count());

        $this->actingAs($this->usuario([P::RESERVAS_CONFIGURAR]))
            ->delete(route('place-group.destroyScheduleRule', $rule->id))
            ->assertRedirect(route('place-group.show', 1))
            ->assertSessionHas('success', 'Regra excluída, junto com o agendamento de luz dela.');

        $this->assertSame(0, ScheduleRules::count());
        $this->assertSame(0, HomeAssistantOverride::count());
    }

    public function test_regra_de_uma_modalidade_nao_e_salva_como_de_outra(): void
    {
        $this->salvar($this->dados());
        $rule = ScheduleRules::sole();

        $this->editar($rule->id, $this->dados(['place_group_id' => 2, 'places' => [20]]))->assertStatus(422);
    }

    public function test_sem_permissao_de_configurar_nao_grava(): void
    {
        $this->actingAs($this->usuario([P::HOME_ASSISTANT]))
            ->postJson(route('schedule-rules.store'), $this->dados())
            ->assertForbidden();
    }

    public function test_frases_dos_dias(): void
    {
        $this->assertSame('Todos os dias', ScheduleRules::describeWeekdays([1, 2, 3, 4, 5, 6, 7]));
        $this->assertSame('Seg a sex', ScheduleRules::describeWeekdays([6, 5, 4, 3, 2]));
        $this->assertSame('Seg, qua e dom', ScheduleRules::describeWeekdays([1, 4, 2]));
        $this->assertSame('Sex', ScheduleRules::describeWeekdays([6]));
    }

    /* ───────────────────────────── apoio ───────────────────────────── */

    private function dados(array $extra = []): array
    {
        return array_merge([
            'place_group_id' => 1,
            'name' => 'Torneio de Natal',
            'type' => 'exclude',
            'start_date' => '2026-12-24',
            'end_date' => '2026-12-26',
            'weekdays' => [7, 1],
            'all_day' => false,
            'start_time' => '18:00',
            'end_time' => '22:00',
            'places' => [10, 11],
            'lights' => false,
        ], $extra);
    }

    /** @param list<string> $extra */
    private function salvar(array $dados, array $extra = [])
    {
        return $this->actingAs($this->usuario(array_merge([P::RESERVAS_CONFIGURAR], $extra)))
            ->postJson(route('schedule-rules.store'), $dados);
    }

    /** @param list<string> $extra */
    private function editar(int $id, array $dados, array $extra = [])
    {
        return $this->actingAs($this->usuario(array_merge([P::RESERVAS_CONFIGURAR], $extra)))
            ->putJson(route('place-group.updateScheduleRule', $id), $dados);
    }

    /** @param list<string> $permissions */
    private function usuario(array $permissions): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('access')->andReturn(new UserAccess($permissions));
        $user->shouldReceive('isCoordinator')->andReturn(false);
        $user->id = 7;
        $user->name = 'Esportes';

        return $user;
    }

    private function createSchema(): void
    {
        Schema::create('weekdays', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });
        Schema::create('contactors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('entity_id')->unique();
            $table->timestamps();
        });
        Schema::create('place_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('category')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('place_group_id');
            $table->unsignedInteger('status_id')->default(1);
            $table->unsignedBigInteger('contactor_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('schedule_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedInteger('status_id')->default(1);
            $table->string('type');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('place_schedule_rule', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('place_id');
            $table->unsignedBigInteger('schedule_rule_id');
            $table->timestamps();
        });
        Schema::create('week_days_schedule_rule', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('schedule_rule_id');
            $table->unsignedBigInteger('weekday_id');
            $table->timestamps();
        });
        Schema::create('home_assistant_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('mode');
            $table->unsignedInteger('priority')->default(0);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_quick')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('origin', 80)->nullable();
            $table->unsignedBigInteger('schedule_rule_id')->nullable();
            $table->timestamps();
        });
        Schema::create('home_assistant_override_contactor', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('home_assistant_override_id');
            $table->unsignedBigInteger('contactor_id');
        });
        Schema::create('home_assistant_override_weekday', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('home_assistant_override_id');
            $table->unsignedBigInteger('weekday_id');
        });
        Schema::create('home_assistant_override_windows', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('home_assistant_override_id');
            $table->string('turn_on_at', 5);
            $table->string('turn_off_at', 5);
            $table->string('state', 3)->default('on');
            $table->timestamps();
        });
    }
}
