<?php

namespace Tests\Unit\WorkSchedule;

use App\Services\WorkSchedule\ScheduleSheet;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/** As contas do PDF e dos totais da escala, sem banco. */
class ScheduleSheetTest extends TestCase
{
    public function test_totais_nao_contam_ferias_como_folga(): void
    {
        // Janeiro/2027: 03/01 é domingo.
        $totals = ScheduleSheet::totals(
            CarbonImmutable::parse('2027-01-01'),
            ['2027-01-03' => 504, '2027-01-04' => 504],
            fn (string $date) => $date >= '2027-01-11' ? 'vacation' : null,
        );

        $this->assertSame(['minutes' => 1008, 'days' => 2, 'offs' => 8, 'sundays' => 1], $totals);
    }

    public function test_turno_ignora_a_compensacao_e_passa_da_meia_noite(): void
    {
        $this->assertSame('07:00 a 16:24', ScheduleSheet::shiftKey(['start' => '07:00', 'end' => '17:24', 'compensation' => 60]));
        $this->assertSame('15:00 a 23:54', ScheduleSheet::shiftKey(['start' => '15:00', 'end' => '00:24', 'compensation' => 30]));
        $this->assertSame('19:00 a 07:00', ScheduleSheet::shiftKey(['start' => '19:00', 'end' => '07:00']));
    }

    public function test_turnos_pela_entrada_e_digitado_na_linha_do_turno(): void
    {
        $shifts = ScheduleSheet::shifts([
            1 => ['2027-01-04' => ['start' => '13:00', 'end' => '22:24', 'code' => 'T', 'shift' => 'Tarde']],
            2 => ['2027-01-04' => ['start' => '07:00', 'end' => '16:24', 'code' => '', 'shift' => ''],
                '2027-01-05' => ['start' => '07:00', 'end' => '16:24', 'code' => 'M']],
        ]);

        $this->assertSame(['07:00 a 16:24', '13:00 a 22:24'], array_keys($shifts));
        $this->assertSame(['Turno M', 'Tarde'], array_column($shifts, 'name'));
    }

    public function test_nome_curto_repetido_sai_inteiro(): void
    {
        $this->assertSame([1 => 'Ana Moreira', 2 => 'Ana Paula Melo', 3 => 'Igor D.', 4 => 'Zé'], (function () {
            $names = ScheduleSheet::shortNames([
                ['id' => 1, 'name' => 'Ana Moreira'], ['id' => 2, 'name' => 'Ana Paula Melo'],
                ['id' => 3, 'name' => 'Igor Ferreira Dias'], ['id' => 4, 'name' => 'Zé'],
            ]);
            ksort($names);

            return $names;
        })());
    }
}
