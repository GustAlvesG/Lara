<?php

namespace App\Services\WorkSchedule;

use Carbon\CarbonImmutable;

/**
 * As contas de apresentação da escala publicada (30/12/2026): os formatos do
 * PDF, o rótulo do dia sem trabalho, os turnos da folha "Por turno" e os
 * totais do mês. Sem banco: trabalha com o snapshot da versão (ou da prévia).
 *
 * Os totais por pessoa são só para as telas de quem monta e aprova a escala —
 * nunca no PDF, que vai para o mural (decisão de 30/12/2026).
 */
final class ScheduleSheet
{
    public const WEEKLY = 'semanal';
    public const MONTH = 'mes';
    public const INDIVIDUAL = 'individual';
    public const BY_SHIFT = 'turno';

    /** formato => [rótulo, para que serve]; o primeiro é o padrão. */
    public const FORMATS = [
        self::WEEKLY => ['Semanal', 'Uma tabela por semana, para o mural'],
        self::MONTH => ['Mês em uma página', 'Folha deitada, com quantos trabalham no dia'],
        self::INDIVIDUAL => ['Folha individual', 'Um calendário por funcionário, com ciência'],
        self::BY_SHIFT => ['Por turno', 'Quem está em cada turno, dia a dia'],
    ];

    /** Fundo de cada turno no PDF, na ordem do horário de entrada. */
    private const COLORS = ['#FFF3CF', '#DDF3E6', '#FBDCCB', '#D9DDF3', '#F3D9EA', '#D6ECFF', '#E3F0C0', '#E8E0FF'];

    /** Folga, Férias, Afastado (sem o motivo) ou "—" (fora do contrato). */
    public static function restLabel(?string $status): string
    {
        return match ($status) {
            'vacation' => 'Férias',
            'leave' => 'Afastado',
            'out' => '—',
            default => 'Folga',
        };
    }

    /**
     * Totais do mês de uma pessoa. Férias, afastamento e dia fora do contrato
     * não contam como folga.
     *
     * @param  array<string, int>  $minutes  'Y-m-d' => minutos de trabalho
     * @param  callable(string): ?string  $statusOn
     * @return array{minutes: int, days: int, offs: int, sundays: int}
     */
    public static function totals(CarbonImmutable $monthStart, array $minutes, callable $statusOn): array
    {
        $offs = $sundays = 0;

        for ($day = $monthStart; $day->month === $monthStart->month; $day = $day->addDay()) {
            $date = $day->toDateString();

            if (isset($minutes[$date])) {
                $sundays += $day->isSunday() ? 1 : 0;
            } elseif ($statusOn($date) === null) {
                $offs++;
            }
        }

        return ['minutes' => array_sum($minutes), 'days' => count($minutes), 'offs' => $offs, 'sundays' => $sundays];
    }

    /** Horário do turno do dia, sem a compensação: "07:00 a 16:24". É a chave da linha em "Por turno". */
    public static function shiftKey(array $entry): string
    {
        $end = CarbonImmutable::parse('2000-01-02 ' . $entry['end'])->subMinutes((int) ($entry['compensation'] ?? 0));

        return $entry['start'] . ' a ' . $end->format('H:i');
    }

    /**
     * Os turnos usados, pela hora de entrada. Horário digitado igual ao de um
     * turno entra na linha dele; sem turno, a linha leva só o horário. Versão
     * antiga não tem o nome do turno: vai a sigla.
     *
     * @param  array<int, array<string, array>>  $entries  [funcionário][Y-m-d]
     * @return array<string, array{name: string, color: string}>
     */
    public static function shifts(array $entries): array
    {
        $names = [];

        foreach ($entries as $days) {
            foreach ($days as $entry) {
                $key = self::shiftKey($entry);
                $name = ($entry['shift'] ?? '') ?: (($entry['code'] ?? '') !== '' ? 'Turno ' . $entry['code'] : '');
                $names[$key] ??= [];

                if ($name !== '') {
                    $names[$key][$name] = true;
                }
            }
        }

        ksort($names);
        $shifts = [];

        foreach (array_keys($names) as $i => $key) {
            $shifts[$key] = ['name' => implode(' / ', array_keys($names[$key])), 'color' => self::COLORS[$i % count(self::COLORS)]];
        }

        return $shifts;
    }

    /**
     * Nome curto ("Ana M.") para caber na coluna do dia; quando dois ficariam
     * iguais, os dois saem com o nome inteiro.
     *
     * @param  list<array{id: int, name: string}>  $employees
     * @return array<int, string>
     */
    public static function shortNames(array $employees): array
    {
        $short = [];

        foreach ($employees as $employee) {
            $parts = preg_split('/\s+/u', trim($employee['name'])) ?: [''];
            $short[$employee['id']] = $parts[0] . (count($parts) > 1 ? ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : '');
        }

        $count = array_count_values($short);

        foreach ($employees as $employee) {
            if ($count[$short[$employee['id']]] > 1) {
                $full[$employee['id']] = $employee['name'];
            }
        }

        return ($full ?? []) + $short;
    }
}
