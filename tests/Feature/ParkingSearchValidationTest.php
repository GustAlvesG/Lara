<?php

namespace Tests\Feature;

use App\Authorization\Permissions as P;
use App\Authorization\UserAccess;
use App\Services\Parking\PeriodSearch;
use App\Services\Parking\PersonSearch;
use Mockery;
use Tests\Feature\Rebrand\Concerns\RendersScreens;
use Tests\TestCase;

/**
 * SIV — validação das buscas por pessoa e por horário (07/12/2026). Erro
 * volta para a Busca, na aba certa, com o erro na bolsa da própria busca
 * (pessoa e horário têm campos com o mesmo nome). Os serviços são mocks: a
 * busca não pode rodar com dados inválidos.
 */
class ParkingSearchValidationTest extends TestCase
{
    use RendersScreens;

    private function portaria()
    {
        return $this->usuario(new UserAccess([P::SIV_BUSCA]));
    }

    private function semBusca(): void
    {
        $person = Mockery::mock(PersonSearch::class);
        $person->shouldNotReceive('candidates', 'entries', 'resolve');
        $this->app->instance(PersonSearch::class, $person);

        $period = Mockery::mock(PeriodSearch::class);
        $period->shouldNotReceive('run');
        $this->app->instance(PeriodSearch::class, $period);
    }

    public function test_pessoa_sem_texto_volta_para_a_aba_pessoa(): void
    {
        $this->semBusca();

        $this->actingAs($this->portaria())
            ->post(route('parking.person'), ['term' => '', 'from' => '2026-10-01', 'to' => '2026-10-07', 'mode' => 'pessoa'])
            ->assertRedirect(route('parking.search', ['busca' => 'pessoa']))
            ->assertSessionHasErrors(['term' => 'Informe o nome, o CPF ou a matrícula.'], null, 'person');
    }

    public function test_pessoa_com_nome_curto_ou_periodo_longo_e_recusada(): void
    {
        $this->semBusca();

        $this->actingAs($this->portaria())
            ->post(route('parking.person'), ['term' => 'ab', 'from' => '2026-10-01', 'to' => '2026-10-07'])
            ->assertSessionHasErrors(['term' => 'Digite pelo menos 3 letras do nome.'], null, 'person');

        $this->actingAs($this->portaria())
            ->post(route('parking.person'), ['term' => 'Marina', 'from' => '2026-10-01', 'to' => '2026-11-01'])
            ->assertSessionHasErrors(['to' => 'O período pode ter no máximo 31 dias.'], null, 'person');

        $this->actingAs($this->portaria())
            ->post(route('parking.person'), ['term' => 'Marina', 'from' => '2026-10-07', 'to' => '2026-10-01'])
            ->assertSessionHasErrors(['to'], null, 'person');
    }

    public function test_pessoa_com_um_candidato_so_ja_mostra_as_entradas(): void
    {
        $person = ['key' => 'socio:10', 'kind' => 'socio', 'label' => 'Sócio', 'name' => 'Marina Costa', 'ident' => null, 'detail' => null, 'telephone' => null];
        $search = Mockery::mock(PersonSearch::class);
        $search->shouldReceive('candidates')->with('Marina')->andReturn(['people' => [$person], 'members_unavailable' => false]);
        $search->shouldReceive('entries')->withArgs(fn ($p, $from, $to) => $p === $person
            && $from->format('Y-m-d H:i:s') === '2026-10-01 00:00:00'
            && $to->format('Y-m-d H:i:s') === '2026-10-31 23:59:59')
            ->andReturn(['entries' => [], 'plates' => [], 'total' => 0, 'truncated' => false]);
        $this->app->instance(PersonSearch::class, $search);

        $this->actingAs($this->portaria())
            ->post(route('parking.person'), ['term' => 'Marina', 'from' => '2026-10-01', 'to' => '2026-10-31'])
            ->assertOk()
            ->assertViewIs('parking.person')
            ->assertSee('Nenhuma entrada de');
    }

    public function test_pessoa_por_get_volta_ao_formulario(): void
    {
        $this->actingAs($this->portaria())
            ->get('/parking/person')
            ->assertRedirect(route('parking.search', ['busca' => 'pessoa']));
    }

    public function test_horario_acima_de_12_horas_ou_invertido_e_recusado(): void
    {
        $this->semBusca();

        $this->actingAs($this->portaria())
            ->get(route('parking.period', ['from' => '2026-10-01T08:00', 'to' => '2026-10-01T20:01']))
            ->assertRedirect(route('parking.search', ['busca' => 'horario']))
            ->assertSessionHasErrors(['to' => 'O período pode ter no máximo 12 horas.'], null, 'period');

        $this->actingAs($this->portaria())
            ->get(route('parking.period', ['from' => '2026-10-01T10:00', 'to' => '2026-10-01T09:00']))
            ->assertSessionHasErrors(['to' => 'O fim do período precisa ser depois do início.'], null, 'period');

        $this->actingAs($this->portaria())
            ->get(route('parking.period', ['from' => 'ontem', 'to' => '2026-10-01T09:00']))
            ->assertSessionHasErrors(['from'], null, 'period');
    }

    public function test_horario_valido_inclui_o_minuto_final_inteiro(): void
    {
        $search = Mockery::mock(PeriodSearch::class);
        $search->shouldReceive('run')->withArgs(fn ($from, $to) => $from->format('Y-m-d H:i:s') === '2026-10-01 08:00:00'
            && $to->format('Y-m-d H:i:s') === '2026-10-01 20:00:59')
            ->andReturn(['readings' => [], 'total' => 0, 'truncated' => false, 'with_people' => 0, 'members_unavailable' => false]);
        $this->app->instance(PeriodSearch::class, $search);

        $this->actingAs($this->portaria())
            ->get(route('parking.period', ['from' => '2026-10-01T08:00', 'to' => '2026-10-01T20:00']))
            ->assertOk()
            ->assertSee('Nenhuma leitura da câmera');
    }

    public function test_sem_a_permissao_da_busca_nao_entra(): void
    {
        $this->semBusca();
        $outro = $this->usuario(new UserAccess([P::SIV_FROTA]));

        $this->actingAs($outro)->post(route('parking.person'), ['term' => 'Marina', 'from' => '2026-10-01', 'to' => '2026-10-07'])->assertForbidden();
        $this->actingAs($outro)->get(route('parking.period', ['from' => '2026-10-01T08:00', 'to' => '2026-10-01T09:00']))->assertForbidden();
    }
}
