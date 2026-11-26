<?php

namespace App\Services\Social;

use App\Models\Social\SocialBooking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Exportação da Agenda dos espaços sociais (26/11/2026): as reservas de um
 * período, em tabela (PDF ou Excel, no formato da planilha que a secretaria já
 * usava) ou em calendário (PDF, um mês por página).
 *
 * Entram só as reservas que ocupam a data (ACTIVE_STAGES); com
 * `$confirmedOnly`, só as confirmadas — a lista que vai para a operação.
 * Colunas da tabela: Data, Horário, Local, Evento, Responsável, Requisição
 * (Consumo no bar / Abastecimento — SocialBooking::hasBeverages) e
 * Informações gerais (mesas e cadeiras).
 */
class SocialAgendaExport
{
    /** Período máximo de uma exportação, em dias. */
    public const MAX_DAYS = 366;

    /** Vermelho do cabeçalho da planilha da secretaria. */
    private const HEADER_RGB = 'C0504D';

    /** @return Collection<int, SocialBooking> */
    public function bookings(Carbon $from, Carbon $to, ?int $groupId = null, bool $confirmedOnly = false): Collection
    {
        return SocialBooking::with(['place.group', 'member', 'items'])
            ->when($confirmedOnly, fn ($q) => $q->where('stage', SocialBooking::STAGE_CONFIRMED), fn ($q) => $q->active())
            ->whereBetween('event_date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('place', function ($q) use ($groupId) {
                $q->whereHas('group', fn ($g) => $g->social());
                if ($groupId) {
                    $q->where('place_group_id', $groupId);
                }
            })
            ->get()
            ->sortBy(fn (SocialBooking $b) => [$b->event_date->toDateString(), (string) $b->start_time, (string) optional($b->place)->name])
            ->values();
    }

    /**
     * Uma linha por reserva, com os textos prontos — a tabela do PDF e a do
     * Excel saem daqui, para não divergirem.
     *
     * @return list<array{date: string, time: string, place: string, event: string, member: string, bar: bool, supply: bool, info: string, stage: string}>
     */
    public function rows(Collection $bookings): array
    {
        return $bookings->map(fn (SocialBooking $b) => [
            'date' => $b->event_date->format('d') . '/' . mb_strtolower($b->event_date->locale('pt_BR')->translatedFormat('M')),
            'time' => $b->scheduleLabel(),
            'place' => (string) optional($b->place)->name,
            'event' => (string) $b->event_type,
            'member' => mb_strtoupper((string) (optional($b->member)->name ?? 'Sócio não identificado')),
            'bar' => ! $b->hasBeverages(),
            'supply' => $b->hasBeverages(),
            'info' => $b->tablesTotal() . ' mesas e ' . $b->chairsTotal() . ' cadeiras',
            'stage' => $b->stageLabel(),
        ])->all();
    }

    /**
     * Os meses do período, cada um com as semanas (domingo a sábado) e as
     * reservas de cada dia — o calendário do PDF.
     *
     * @return list<array{month: Carbon, weeks: list<list<?array{date: Carbon, in_range: bool, bookings: Collection}>>}>
     */
    public function months(Carbon $from, Carbon $to, Collection $bookings): array
    {
        $byDate = $bookings->groupBy(fn (SocialBooking $b) => $b->event_date->toDateString());
        $months = [];

        for ($month = $from->copy()->startOfMonth(); $month->lte($to); $month->addMonth()) {
            $weeks = [];
            $week = array_fill(0, $month->dayOfWeek, null);

            for ($day = $month->copy(); $day->month === $month->month; $day->addDay()) {
                $week[] = [
                    'date' => $day->copy(),
                    'in_range' => $day->betweenIncluded($from, $to),
                    'bookings' => $byDate[$day->toDateString()] ?? collect(),
                ];
                if (count($week) === 7) {
                    $weeks[] = $week;
                    $week = [];
                }
            }
            if ($week !== []) {
                $weeks[] = array_pad($week, 7, null);
            }

            $months[] = ['month' => $month->copy(), 'weeks' => $weeks];
        }

        return $months;
    }

    /** A tabela em .xlsx, gravada num arquivo temporário; devolve o caminho. */
    public function xlsx(array $rows, string $title, bool $withStage): string
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Agenda');

        $columns = ['Data', 'Horário', 'Local', 'Evento', 'Responsável', 'Requisição', '', 'Informações gerais'];
        if ($withStage) {
            $columns[] = 'Situação';
        }
        $last = chr(ord('A') + count($columns) - 1);

        // Faixa do título, cabeçalho em duas linhas (Requisição sobre Consumo no bar / Abastecimento).
        $sheet->setCellValue('A1', $title);
        $sheet->mergeCells("A1:{$last}1");
        $sheet->fromArray($columns, null, 'A2');
        $sheet->setCellValue('F3', 'Consumo no bar');
        $sheet->setCellValue('G3', 'Abastecimento');
        $sheet->mergeCells('F2:G2');
        foreach (array_merge(['A', 'B', 'C', 'D', 'E', 'H'], $withStage ? ['I'] : []) as $col) {
            $sheet->mergeCells("{$col}2:{$col}3");
        }

        $line = 4;
        foreach ($rows as $row) {
            $values = [$row['date'], $row['time'], $row['place'], $row['event'], $row['member'], $row['bar'] ? 'X' : '', $row['supply'] ? 'X' : '', $row['info']];
            if ($withStage) {
                $values[] = $row['stage'];
            }
            $sheet->fromArray($values, null, "A{$line}");
            $line++;
        }
        $end = max(3, $line - 1);

        $sheet->getStyle("A1:{$last}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADER_RGB]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->getStyle("A2:{$last}3")->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $sheet->getStyle("A2:{$last}{$end}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("F4:G{$end}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("F4:G{$end}")->getFont()->setBold(true);

        foreach (['A' => 9, 'B' => 18, 'C' => 26, 'D' => 22, 'E' => 40, 'F' => 11, 'G' => 13, 'H' => 24, 'I' => 22] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->freezePane('A4');

        $path = tempnam(sys_get_temp_dir(), 'agenda-social-') . '.xlsx';
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return $path;
    }
}
