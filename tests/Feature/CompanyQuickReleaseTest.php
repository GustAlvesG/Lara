<?php

namespace Tests\Feature;

use App\Authorization\UserAccess;
use App\Models\Company\Company;
use App\Models\Company\CompanyAccessRule;
use App\Models\Company\CompanyWorker;
use App\Models\User;
use App\Services\CompanyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * Externos › liberação rápida de funcionário (23/12/2026): pela lista de
 * Empresas, sem abrir o perfil e sem recarregar (JSON). E a correção que ela
 * pedia: regra individual vencida não deixa mais o funcionário bloqueado para
 * sempre — ele volta às regras da empresa.
 *
 * Sem RefreshDatabase (ver OneOffAccessTest): só as migrations usadas, no
 * SQLite :memory: do phpunit.xml. Usuário mockado (User preso ao mysql).
 */
class CompanyQuickReleaseTest extends TestCase
{
    private Company $company;
    private CompanyWorker $worker;

    protected function setUp(): void
    {
        parent::setUp();

        // created_by_user tem FK para users: basta a linha existir (o model User nunca é consultado).
        Schema::create('users', fn ($table) => $table->id());
        DB::table('users')->insert(['id' => 7]);
        Schema::withoutForeignKeyConstraints(function () {
            (require base_path('database/migrations/2025_06_11_163705_week_days_table.php'))->up();
            (require base_path('database/migrations/2026_01_14_151220_create_companies_table.php'))->up();
            (require base_path('database/migrations/2026_01_14_151348_create_company_workers_table.php'))->up();
            (require base_path('database/migrations/2026_01_14_151811_create_company_access_rules_table.php'))->up();
            (require base_path('database/migrations/2026_01_15_151052_add_description_access_rule.php'))->up();
            (require base_path('database/migrations/2026_01_15_160000_fix_company_access_rules_structure.php'))->up();
            (require base_path('database/migrations/2026_06_12_000001_add_audit_to_company_workers_and_rules.php'))->up();
        });

        // Quarta-feira, 10h.
        Carbon::setTestNow('2026-12-23 10:00:00');

        $this->company = Company::forceCreate(['name' => 'Limpeza Brilho']);
        $this->worker = CompanyWorker::forceCreate(['company_id' => $this->company->id, 'name' => 'Carlos Souza']);

        // Regra da empresa: seg a sex, 7h às 17h.
        $this->regraDaEmpresa('include', '2026-01-01', null, '07:00', '17:00', [2, 3, 4, 5, 6]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_libera_hoje_sem_abrir_o_perfil(): void
    {
        Carbon::setTestNow('2026-12-23 19:00:00'); // fora do horário da empresa
        $this->assertFalse($this->entraAgora());

        $this->liberar(['period' => 'today'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('worker_id', $this->worker->id)
            ->assertJsonPath('message', 'Liberação criada para Carlos Souza: 23/12.');

        $rule = CompanyAccessRule::with('weekdays')->where('company_worker_id', $this->worker->id)->sole();
        $this->assertSame('include', $rule->type);
        $this->assertSame('Liberação rápida', $rule->description);
        $this->assertSame('2026-12-23', Carbon::parse($rule->start_date)->toDateString());
        $this->assertSame('2026-12-23', Carbon::parse($rule->end_date)->toDateString());
        $this->assertCount(7, $rule->weekdays);
        $this->assertTrue($this->entraAgora());
    }

    public function test_amanha_e_periodo_com_horario(): void
    {
        $this->liberar(['period' => 'tomorrow'])->assertOk()->assertJsonPath('message', 'Liberação criada para Carlos Souza: 24/12.');

        $this->liberar(['period' => 'range', 'start_date' => '2026-12-26', 'end_date' => '2026-12-27', 'start_time' => '08:00', 'end_time' => '12:00', 'description' => 'Conserto do portão'])
            ->assertOk()
            ->assertJsonPath('message', 'Liberação criada para Carlos Souza: 26/12 a 27/12, das 08:00 às 12:00.');

        $rule = CompanyAccessRule::where('description', 'Conserto do portão')->sole();
        $this->assertSame('08:00', substr($rule->start_time, 0, 5));
        $this->assertSame('12:00', substr($rule->end_time, 0, 5));
    }

    public function test_validacao(): void
    {
        $this->liberar(['period' => 'range', 'start_date' => '2026-12-20', 'end_date' => '2026-12-19'])
            ->assertStatus(422)
            ->assertJsonPath('errors.start_date.0', 'O primeiro dia não pode ser antes de hoje.')
            ->assertJsonPath('errors.end_date.0', 'O último dia não pode ser antes do primeiro.');

        $this->liberar(['period' => 'today', 'start_time' => '10:00'])
            ->assertStatus(422)
            ->assertJsonPath('errors.end_time.0', 'Informe os dois horários, ou nenhum.');

        $this->liberar(['period' => 'sempre'])->assertStatus(422)->assertJsonPath('errors.period.0', 'Escolha quando liberar.');

        $this->assertSame(0, CompanyAccessRule::whereNotNull('company_worker_id')->count());
    }

    public function test_funcionario_de_outra_empresa_da_404(): void
    {
        $outra = Company::forceCreate(['name' => 'Outra']);

        $this->actingAs($this->usuario())
            ->postJson(route('company.worker.rules.quick', [$outra->id, $this->worker->id]), ['period' => 'today'])
            ->assertNotFound();
    }

    public function test_regra_individual_vencida_volta_as_regras_da_empresa(): void
    {
        // Liberação de ontem, já vencida: antes, ela deixava Carlos bloqueado para sempre.
        $vencida = CompanyAccessRule::forceCreate([
            'company_id' => $this->company->id, 'company_worker_id' => $this->worker->id,
            'type' => 'include', 'start_date' => '2026-12-22', 'end_date' => '2026-12-22',
        ]);
        $this->assertNotNull($vencida->id);

        $this->assertTrue($this->entraAgora(), 'Quarta às 10h: vale a regra da empresa.');

        // Regra individual vigente continua mandando sozinha.
        CompanyAccessRule::forceCreate([
            'company_id' => $this->company->id, 'company_worker_id' => $this->worker->id,
            'type' => 'exclude', 'start_date' => '2026-12-23', 'end_date' => '2026-12-23',
        ]);
        $this->assertFalse($this->entraAgora());
    }

    /* ───────────────────────────── apoio ───────────────────────────── */

    private function entraAgora(): bool
    {
        return app(CompanyService::class)->workerAllowedNow($this->company->fresh(), $this->worker->fresh());
    }

    private function liberar(array $dados)
    {
        return $this->actingAs($this->usuario())
            ->postJson(route('company.worker.rules.quick', [$this->company->id, $this->worker->id]), $dados);
    }

    private function regraDaEmpresa(string $type, string $start, ?string $end, ?string $from, ?string $to, array $days): void
    {
        $rule = CompanyAccessRule::forceCreate([
            'company_id' => $this->company->id, 'type' => $type,
            'start_date' => $start, 'end_date' => $end, 'start_time' => $from, 'end_time' => $to,
        ]);
        foreach ($days as $day) {
            DB::table('week_days_company_access_rule')->insert(['weekday_id' => $day, 'company_access_rule_id' => $rule->id]);
        }
    }

    private function usuario(): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('access')->andReturn(new UserAccess([]));
        $user->shouldReceive('isCoordinator')->andReturn(false);
        $user->id = 7;
        $user->name = 'Portaria';

        return $user;
    }
}
