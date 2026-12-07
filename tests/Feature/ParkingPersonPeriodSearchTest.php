<?php

namespace Tests\Feature;

use App\Models\Company\Company;
use App\Models\Company\CompanyAccessLog;
use App\Models\Company\CompanyWorker;
use App\Models\Freelancer;
use App\Models\Parking;
use App\Models\UberAccessRequest;
use App\Services\Parking\PeriodSearch;
use App\Services\Parking\PersonSearch;
use App\Services\Parking\RatchetAccessRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Concerns\CreatesFreelancerPixSchema;
use Tests\TestCase;

/**
 * SIV — busca por pessoa e por horário (07/12/2026). Mesmas janelas da busca
 * de placa: sócio pela catraca da mesma portaria a ±15 s, externo pelo
 * Monitor de Acesso a ±60 s, carro de aplicativo pela placa.
 *
 * Sem RefreshDatabase (ver ParkingAccessCorrelationTest): só as migrations
 * desta feature, no SQLite :memory: do phpunit.xml. As catracas do
 * MultiClubes são o RatchetAccessRepository, trocado por um mock.
 */
class ParkingPersonPeriodSearchTest extends TestCase
{
    use CreatesFreelancerPixSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createFreelancerPixSchema();
        Schema::create('users', fn ($table) => $table->id());

        Schema::withoutForeignKeyConstraints(function () {
            foreach ([
                '2024_05_15_130715_create_parkings_table',
                '2024_05_15_162438_add_column_file',
                '2026_12_07_100000_add_entry_date_index_to_parkings',
                '2026_07_20_150000_create_uber_access_requests_tables',
                '2026_07_21_120000_add_matricula_to_uber_access_requests',
                '2026_08_27_170000_add_member_validation_to_uber_access_requests',
                '2026_09_10_100000_add_member_validation_type_to_uber_access_requests',
                '2026_01_14_151220_create_companies_table',
                '2026_01_14_151348_create_company_workers_table',
                '2026_06_02_100000_create_company_access_logs_table',
                '2026_06_10_000000_create_app_drivers_table',
                '2026_06_10_000100_add_app_driver_to_company_access_logs',
                '2026_07_21_000000_add_uber_fields_to_company_access_logs',
                '2026_08_03_130000_add_freelancer_to_company_access_logs',
                '2026_09_11_140000_create_one_off_accesses_table',
                '2026_09_11_140100_add_one_off_access_to_company_access_logs',
            ] as $migration) {
                (require base_path("database/migrations/{$migration}.php"))->up();
            }
        });

        // A portaria da leitura foi criada direto no banco das câmeras, sem migration.
        Schema::table('parkings', fn (Blueprint $table) => $table->string('gate', 1)->nullable());
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function catracas(array $between = [], array $ofMember = [], array $members = [], ?\Throwable $falha = null): void
    {
        $mock = Mockery::mock(RatchetAccessRepository::class);

        if ($falha) {
            $mock->shouldReceive('between')->andThrow($falha);
            $mock->shouldReceive('findMembers')->andThrow($falha);
        } else {
            $mock->shouldReceive('between')->andReturn($between);
            $mock->shouldReceive('findMembers')->andReturn($members);
        }
        $mock->shouldReceive('ofMember')->andReturn($ofMember);

        $this->app->instance(RatchetAccessRepository::class, $mock);
    }

    private function catraca(string $quando, string $gate, string $nome = 'Marina Costa', ?int $memberId = 10): array
    {
        return [
            'at' => Carbon::parse($quando), 'gate' => $gate, 'member_id' => $memberId,
            'name' => $nome, 'title_code' => '12345', 'telephone' => '(21) 99999-0000',
        ];
    }

    private function leitura(string $placa, string $quando, ?string $gate = 'A', string $cor = 'prata'): Parking
    {
        $parking = new Parking(['plate' => $placa, 'color' => $cor, 'entry_date' => $quando, 'file' => "{$placa}/x.jpg"]);
        $parking->gate = $gate;
        $parking->save();

        return $parking;
    }

    private function registro(array $attributes, string $quando, bool $allowed = true): CompanyAccessLog
    {
        $log = new CompanyAccessLog(array_merge(['target' => '52998224725', 'allowed' => $allowed, 'reason' => 'access_granted'], $attributes));
        $log->created_at = Carbon::parse($quando);
        $log->updated_at = Carbon::parse($quando);
        $log->save();

        return $log;
    }

    private function terceirizado(string $name = 'Bruno Terceiro', string $document = '529.982.247-25'): CompanyWorker
    {
        $company = Company::create(['name' => 'Acme Serviços']);

        return CompanyWorker::create([
            'company_id' => $company->id, 'name' => $name, 'email' => 'b@acme.test',
            'position' => 'Eletricista', 'telephone' => '(21) 98888-0000', 'document' => $document,
        ]);
    }

    // ---- Busca por horário ------------------------------------------------

    public function test_horario_liga_cada_leitura_as_pessoas_da_janela(): void
    {
        $worker = $this->terceirizado();
        $freela = Freelancer::create(['name' => 'Fábio Freela', 'cpf' => '11144477735']);

        $carro = $this->leitura('RKT4F21', '2026-10-01 10:00:00', 'A');
        $semPlaca = $this->leitura('Sem placa', '2026-10-01 10:30:00', 'A');

        $this->catracas(between: [
            $this->catraca('2026-10-01 10:00:10', 'A'),                       // entra
            $this->catraca('2026-10-01 10:00:12', 'A'),                       // mesma pessoa: uma vez só
            $this->catraca('2026-10-01 10:00:05', 'B', 'Outra Portaria', 11), // outra portaria
            $this->catraca('2026-10-01 10:00:16', 'A', 'Longe Demais', 12),   // fora dos 15 s
        ]);

        $this->registro(['company_id' => $worker->company_id, 'company_worker_id' => $worker->id], '2026-10-01 10:00:50');
        $this->registro(['freelancer_id' => $freela->id], '2026-10-01 10:01:01'); // fora dos 60 s

        UberAccessRequest::create([
            'contact_uuid' => 'c-1', 'contact_phone' => '5521977770000', 'status' => UberAccessRequest::STATUS_CONCLUIDO,
            'requester_name' => 'Paulo Passageiro', 'vehicle_plate' => 'RKT4F21', 'accessed_at' => Carbon::parse('2026-10-01 10:05:00'),
        ]);

        $r = app(PeriodSearch::class)->run(Carbon::parse('2026-10-01 09:00'), Carbon::parse('2026-10-01 11:00:59'));

        $this->assertSame(2, $r['total']);
        $this->assertSame(1, $r['with_people']);
        $this->assertFalse($r['truncated']);
        $this->assertFalse($r['members_unavailable']);

        [$primeira, $segunda] = $r['readings'];
        $this->assertSame($carro->id, $primeira['id']);
        $this->assertSame(
            ['Marina Costa', 'Bruno Terceiro', 'Paulo Passageiro'],
            array_column($primeira['people'], 'name')
        );
        $this->assertSame(['associado', 'terceirizado', 'aplicativo'], array_column($primeira['people'], 'kind'));
        $this->assertSame('Mat. 12345', $primeira['people'][0]['ident']);
        $this->assertSame('10:00:10', $primeira['people'][0]['time']);
        $this->assertArrayNotHasKey('at', $primeira['people'][1], 'O instante exato não vai para a tela.');

        $this->assertSame($semPlaca->id, $segunda['id']);
        $this->assertSame([], $segunda['people']);
    }

    public function test_horario_segue_sem_socios_quando_o_multiclubes_cai(): void
    {
        $worker = $this->terceirizado();
        $this->leitura('RKT4F21', '2026-10-01 10:00:00');
        $this->registro(['company_id' => $worker->company_id, 'company_worker_id' => $worker->id], '2026-10-01 10:00:20');
        $this->catracas(falha: new \RuntimeException('SQL Server fora'));

        $r = app(PeriodSearch::class)->run(Carbon::parse('2026-10-01 09:00'), Carbon::parse('2026-10-01 11:00'));

        $this->assertTrue($r['members_unavailable']);
        $this->assertSame(['Bruno Terceiro'], array_column($r['readings'][0]['people'], 'name'));
    }

    public function test_horario_sem_leitura_nao_consulta_as_catracas(): void
    {
        $mock = Mockery::mock(RatchetAccessRepository::class);
        $mock->shouldNotReceive('between');
        $this->app->instance(RatchetAccessRepository::class, $mock);

        $r = app(PeriodSearch::class)->run(Carbon::parse('2026-10-01 09:00'), Carbon::parse('2026-10-01 11:00'));

        $this->assertSame(0, $r['total']);
        $this->assertSame([], $r['readings']);
    }

    // ---- Busca por pessoa: candidatos -------------------------------------

    public function test_pessoa_por_cpf_acha_terceirizado_com_mascara_e_freelancer(): void
    {
        $this->terceirizado('Bruno Terceiro', '529.982.247-25');
        Freelancer::create(['name' => 'Bruna Freela', 'cpf' => '52998224725']);
        Freelancer::create(['name' => 'Outra Pessoa', 'cpf' => '11144477735']);
        $this->catracas(members: [['id' => 10, 'name' => 'Bruna Sócia', 'title_code' => '12345', 'document' => '52998224725', 'telephone' => null, 'titular' => true]]);

        $c = app(PersonSearch::class)->candidates('529.982.247-25');

        $this->assertFalse($c['members_unavailable']);
        $this->assertSame(['socio:10', 'terceirizado:1', 'freelancer:1'], array_column($c['people'], 'key'));
        $this->assertSame('Titular · CPF 529.***.**7-25', $c['people'][0]['detail']);
        $this->assertSame('Mat. 12345', $c['people'][0]['ident']);
        $this->assertSame('Acme Serviços', $c['people'][1]['ident']);
        $this->assertStringNotContainsString('982.247', $c['people'][2]['detail'], 'O CPF aparece mascarado.');
    }

    public function test_pessoa_por_matricula_so_procura_socio(): void
    {
        $this->terceirizado('12345 Nome Estranho');
        $this->catracas(members: [['id' => 10, 'name' => 'Marina Costa', 'title_code' => '12345', 'document' => null, 'telephone' => null, 'titular' => false]]);

        $c = app(PersonSearch::class)->candidates('12345');

        $this->assertSame(['socio:10'], array_column($c['people'], 'key'));
        $this->assertSame('Dependente', $c['people'][0]['detail']);
    }

    public function test_pessoa_por_nome_sem_multiclubes_traz_os_externos_e_avisa(): void
    {
        $this->terceirizado('Bruno Terceiro');
        $this->catracas(falha: new \RuntimeException('SQL Server fora'));

        $c = app(PersonSearch::class)->candidates('bruno');

        $this->assertTrue($c['members_unavailable']);
        $this->assertSame(['terceirizado:1'], array_column($c['people'], 'key'));
    }

    public function test_pessoa_com_texto_curto_nao_busca(): void
    {
        $mock = Mockery::mock(RatchetAccessRepository::class);
        $mock->shouldNotReceive('findMembers');
        $this->app->instance(RatchetAccessRepository::class, $mock);

        $this->assertSame([], app(PersonSearch::class)->candidates('ab')['people']);
    }

    // ---- Busca por pessoa: entradas e placas ------------------------------

    public function test_socio_entradas_com_placas_da_mesma_portaria_em_15_segundos(): void
    {
        $this->leitura('RKT4F21', '2026-10-01 10:00:00', 'A');
        $this->leitura('OUT1B22', '2026-10-01 10:00:05', 'B');   // outra portaria
        $this->leitura('Sem placa', '2026-10-01 10:00:12', 'A');
        $this->leitura('LON9G99', '2026-10-01 10:00:40', 'A');   // fora dos 15 s
        $this->leitura('RKT4F21', '2026-10-02 18:00:03', 'A');

        $this->catracas(ofMember: [
            $this->catraca('2026-10-01 10:00:10', 'A'),
            $this->catraca('2026-10-01 10:00:20', 'A'), // a catraca registrou duas vezes
            $this->catraca('2026-10-02 18:00:00', 'A'),
            $this->catraca('2026-10-03 09:00:00', 'B'), // a pé
        ]);

        $person = ['key' => 'socio:10', 'kind' => PersonSearch::KIND_MEMBER];
        $r = app(PersonSearch::class)->entries($person, Carbon::parse('2026-10-01'), Carbon::parse('2026-10-03 23:59:59'));

        $this->assertSame(3, $r['total']);
        $this->assertFalse($r['truncated']);

        // Da mais recente para a mais antiga.
        [$aPe, $segunda, $primeira] = $r['entries'];
        $this->assertSame('2026-10-03 09:00:00', $aPe['at']->format('Y-m-d H:i:s'));
        $this->assertSame([], $aPe['readings']);

        $this->assertSame('A', $primeira['gate']);
        $this->assertSame(['Sem placa', 'RKT4F21'], array_column($primeira['readings'], 'plate'), 'A mais perto da entrada primeiro.');
        $this->assertSame([2, -10], array_column($primeira['readings'], 'offset'));
        $this->assertSame([3], array_column($segunda['readings'], 'offset'));

        // "Sem placa" não entra no resumo; RKT4F21 em 2 das 2 entradas com placa.
        $this->assertCount(1, $r['plates']);
        $this->assertSame('RKT4F21', $r['plates'][0]['plate']);
        $this->assertSame(2, $r['plates'][0]['entries']);
        $this->assertSame(100.0, $r['plates'][0]['share']);
        $this->assertSame('2026-10-02 18:00:03', $r['plates'][0]['last_at']->format('Y-m-d H:i:s'));
    }

    public function test_terceirizado_entradas_em_60_segundos_de_qualquer_portaria_inclusive_negada(): void
    {
        $worker = $this->terceirizado();
        $outro = $this->terceirizado('Outro Terceiro', '11144477735');
        $ids = ['company_id' => $worker->company_id, 'company_worker_id' => $worker->id];

        $this->registro($ids, '2026-10-01 10:00:00', allowed: false);
        $this->registro(['company_id' => $outro->company_id, 'company_worker_id' => $outro->id], '2026-10-01 11:00:00');

        $this->leitura('RKT4F21', '2026-10-01 09:59:10', 'B');
        $this->leitura('ABC1D23', '2026-10-01 10:00:59', 'A');
        $this->leitura('LON9G99', '2026-10-01 10:01:01', 'A'); // fora dos 60 s

        $this->catracas();
        $r = app(PersonSearch::class)->entries(
            ['key' => 'terceirizado:' . $worker->id, 'kind' => 'terceirizado'],
            Carbon::parse('2026-10-01'), Carbon::parse('2026-10-01 23:59:59')
        );

        $this->assertSame(1, $r['total']);
        $entrada = $r['entries'][0];
        $this->assertFalse($entrada['allowed']);
        $this->assertNull($entrada['gate']);
        $this->assertSame('Acme Serviços', $entrada['detail']);
        $this->assertSame(['RKT4F21', 'ABC1D23'], array_column($entrada['readings'], 'plate'));
        $this->assertSame(100.0, $r['plates'][0]['share'], 'Uma entrada, duas placas: cada uma em 1 de 1.');
    }

    public function test_resolve_recusa_chave_estranha(): void
    {
        $this->catracas();

        $this->assertNull(app(PersonSearch::class)->resolve('socio:abc'));
        $this->assertNull(app(PersonSearch::class)->resolve('funcionario:1'));
        $this->assertNull(app(PersonSearch::class)->resolve('freelancer:999'));
    }
}
