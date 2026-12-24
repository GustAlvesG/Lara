<?php

namespace Tests\Feature;

use App\Models\Access\AccessArea;
use App\Models\Company\Company;
use App\Models\Company\CompanyAccessLog;
use App\Models\Company\CompanyAccessRule;
use App\Models\Company\CompanyWorker;
use App\Services\CompanyService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Locais de acesso na portaria (24/12/2026) — terceirizado: a regra diz onde
 * libera; o Parque inclui o Clube; excluir o Clube derruba o Parque; a API
 * recebe o local (vazio = Clube) e o histórico grava onde foi.
 * Ver docs/funcionalidades/locais-de-acesso.md.
 *
 * Sem RefreshDatabase (ver OneOffAccessTest): só as migrations usadas, no
 * SQLite :memory: do phpunit.xml.
 */
class AccessAreasPortariaTest extends TestCase
{
    private Company $company;
    private CompanyWorker $worker;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', fn ($table) => $table->id());
        Schema::withoutForeignKeyConstraints(function () {
            foreach ([
                '2025_06_11_163705_week_days_table.php',
                '2026_01_14_151220_create_companies_table.php',
                '2026_01_14_151348_create_company_workers_table.php',
                '2026_01_14_151811_create_company_access_rules_table.php',
                '2026_01_15_151052_add_description_access_rule.php',
                '2026_01_15_160000_fix_company_access_rules_structure.php',
                '2026_06_12_000001_add_audit_to_company_workers_and_rules.php',
                '2026_06_02_100000_create_company_access_logs_table.php',
                '2026_12_24_100000_create_access_areas_tables.php',
            ] as $migration) {
                (require base_path('database/migrations/' . $migration))->up();
            }
        });

        Carbon::setTestNow('2026-12-23 10:00:00');

        $this->company = Company::forceCreate(['name' => 'Limpeza Brilho']);
        $this->worker = CompanyWorker::forceCreate(['company_id' => $this->company->id, 'name' => 'Carlos Souza']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function rule(string $type, array $areas = [], ?int $workerId = null): CompanyAccessRule
    {
        $rule = CompanyAccessRule::forceCreate([
            'company_id' => $this->company->id, 'company_worker_id' => $workerId, 'type' => $type,
            'start_date' => '2026-01-01', 'end_date' => null, 'start_time' => null, 'end_time' => null,
        ]);
        foreach (range(1, 7) as $day) {
            DB::table('week_days_company_access_rule')->insert(['weekday_id' => $day, 'company_access_rule_id' => $rule->id]);
        }
        if ($areas !== []) {
            // Como o CompanyService grava: a exclusão fica como foi marcada.
            $rule->syncAccessAreas($areas, close: $type !== 'exclude');
        }

        return $rule;
    }

    private function areasNow(): array
    {
        return app(CompanyService::class)->workerAreasNow($this->company->fresh(), $this->worker->fresh());
    }

    public function test_regra_sem_local_vale_so_no_clube(): void
    {
        $this->rule('include');

        $this->assertSame(['clube'], $this->areasNow());

        $parque = app(CompanyService::class)->atArea('parque_aquatico')->registerWorkerAccess($this->worker->id);
        $entry = $parque['workers'][0];
        $this->assertFalse($entry['allowed']);
        $this->assertSame(CompanyService::REASON_AREA_NOT_ALLOWED, $entry['reason']);
        $this->assertSame('Clube', $entry['areas_label']);

        $clube = app(CompanyService::class)->registerWorkerAccess($this->worker->id);
        $this->assertTrue($clube['workers'][0]['allowed']);
    }

    public function test_regra_do_parque_libera_os_dois_e_entra_quantas_vezes_quiser(): void
    {
        $this->rule('include', ['parque_aquatico']);

        $this->assertSame(['clube', 'parque_aquatico'], $this->areasNow());

        foreach (range(1, 3) as $i) {
            $this->assertTrue(app(CompanyService::class)->atArea('parque_aquatico')->registerWorkerAccess($this->worker->id)['workers'][0]['allowed']);
        }
        $this->assertTrue(app(CompanyService::class)->atArea('clube')->registerWorkerAccess($this->worker->id)['workers'][0]['allowed']);

        $parqueId = AccessArea::where('code', 'parque_aquatico')->value('id');
        $clubeId = AccessArea::where('code', 'clube')->value('id');
        $this->assertSame(3, CompanyAccessLog::where('access_area_id', $parqueId)->where('allowed', true)->count());
        $this->assertSame(1, CompanyAccessLog::where('access_area_id', $clubeId)->count());
    }

    public function test_excluir_o_clube_derruba_o_parque_e_excluir_o_parque_deixa_o_clube(): void
    {
        $this->rule('include', ['parque_aquatico']);
        $exclude = $this->rule('exclude', ['parque_aquatico']);

        $this->assertSame(['clube'], $this->areasNow());

        $exclude->syncAccessAreas(['clube'], close: false);
        $this->assertSame([], $this->areasNow());
    }

    public function test_rotulo_da_regra_mostra_onde_libera_e_o_que_bloqueia(): void
    {
        $include = $this->rule('include', ['parque_aquatico']);
        $exclude = $this->rule('exclude', ['parque_aquatico']);
        $old = $this->rule('exclude');

        $this->assertSame('Clube + Parque Aquático', $include->accessAreasLabel());
        $this->assertSame('Parque Aquático', $exclude->accessAreasLabel());
        $this->assertSame('Clube', $old->accessAreasLabel());
    }

    public function test_exclusao_antiga_sem_local_continua_barrando_tudo(): void
    {
        $this->rule('include', ['parque_aquatico']);
        $this->rule('exclude');

        $this->assertSame([], $this->areasNow());
    }

    public function test_regra_individual_com_parque_substitui_a_da_empresa(): void
    {
        $this->rule('include');
        $this->rule('include', ['parque_aquatico'], $this->worker->id);

        $this->assertSame(['clube', 'parque_aquatico'], $this->areasNow());
    }

    public function test_api_lista_os_locais_e_recusa_local_desconhecido(): void
    {
        $this->getJson('/api/company-access/areas')
            ->assertOk()
            ->assertJsonPath('areas.0.code', 'clube')
            ->assertJsonPath('areas.1.code', 'parque_aquatico')
            ->assertJsonPath('areas.1.single_entry', false)
            ->assertJsonPath('areas.1.includes', ['clube']);

        $this->postJson('/api/company-access/register-worker-access', ['worker_id' => $this->worker->id, 'access_area' => 'piscina'])
            ->assertStatus(422);
    }

    public function test_api_sem_local_e_clube_e_devolve_o_local(): void
    {
        $this->rule('include', ['parque_aquatico']);

        $this->postJson('/api/company-access/register-worker-access', ['worker_id' => $this->worker->id])
            ->assertOk()
            ->assertJsonPath('access_area.code', 'clube')
            ->assertJsonPath('workers.0.allowed', true)
            ->assertJsonPath('workers.0.areas', ['clube', 'parque_aquatico']);

        $this->postJson('/api/company-access/register-worker-access', ['worker_id' => $this->worker->id, 'access_area' => 'parque_aquatico'])
            ->assertOk()
            ->assertJsonPath('access_area.name', 'Parque Aquático')
            ->assertJsonPath('workers.0.allowed', true);
    }

    public function test_historico_filtra_por_local_e_o_antigo_conta_como_clube(): void
    {
        CompanyAccessLog::create(['target' => 'antigo', 'allowed' => true, 'reason' => 'access_granted']);
        $parqueId = AccessArea::where('code', 'parque_aquatico')->value('id');
        CompanyAccessLog::create(['target' => 'parque', 'allowed' => true, 'reason' => 'access_granted', 'access_area_id' => $parqueId]);

        $this->assertSame(['antigo'], CompanyAccessLog::atArea('clube')->pluck('target')->all());
        $this->assertSame(['parque'], CompanyAccessLog::atArea('parque_aquatico')->pluck('target')->all());
    }
}
