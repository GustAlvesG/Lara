<?php

namespace App\Services\Parking;

use App\Models\Parking;
use App\Services\ParkingAccessCorrelationService as Correlation;
use Illuminate\Support\Carbon;

/**
 * SIV — busca por horário (07/12/2026): todas as leituras da câmera num
 * período e quem foi ligado a cada uma.
 *
 * Mesma ligação da busca de placa (sócio pela catraca da mesma portaria a
 * ±15 s, externo pelo Monitor de Acesso a ±60 s, carro de aplicativo pela
 * placa a até 30 min), mas com UMA consulta por fonte para o período inteiro
 * e o cruzamento em memória: um dia tem ~2 mil leituras, e uma consulta ao
 * MultiClubes por leitura levaria minutos.
 */
class PeriodSearch
{
    /** Período máximo, em horas. */
    public const MAX_HOURS = 12;

    /** Teto de leituras na tela; acima disso a tela pede um período menor. */
    public const MAX_READINGS = 1000;

    private const MEMBER_WINDOW_SECONDS = 15;

    public function __construct(
        private RatchetAccessRepository $ratchets,
        private PlateReadings $readings,
        private Correlation $correlation,
    ) {
    }

    /**
     * @return array{readings: array<int, array<string, mixed>>, total: int, truncated: bool, with_people: int, members_unavailable: bool}
     */
    public function run(Carbon $from, Carbon $to): array
    {
        $readings = $this->readings->between($from, $to, self::MAX_READINGS + 1);
        $truncated = $readings->count() > self::MAX_READINGS;
        $readings = $readings->take(self::MAX_READINGS)->values();

        if ($readings->isEmpty()) {
            return ['readings' => [], 'total' => 0, 'truncated' => false, 'with_people' => 0, 'members_unavailable' => false];
        }

        $first = PlateReadings::at($readings->first());
        $last = PlateReadings::at($readings->last());

        $membersUnavailable = false;
        try {
            $members = $this->bySecond($this->ratchets->between(
                $first->copy()->subSeconds(self::MEMBER_WINDOW_SECONDS),
                $last->copy()->addSeconds(self::MEMBER_WINDOW_SECONDS),
            ));
        } catch (\Throwable $e) {
            report($e);
            $members = [];
            $membersUnavailable = true;
        }

        $externals = $this->bySecond($this->correlation->externalsBetween(
            $first->copy()->subSeconds(Correlation::EXTERNAL_WINDOW_SECONDS),
            $last->copy()->addSeconds(Correlation::EXTERNAL_WINDOW_SECONDS),
        ));

        $appCars = $this->appCarsByReading($readings, $first, $last);

        $rows = [];
        $withPeople = 0;

        foreach ($readings as $reading) {
            $at = PlateReadings::at($reading);
            $people = array_merge(
                $this->membersAround($members, $at, $reading->gate),
                Correlation::dedupeExternals($this->around($externals, $at, Correlation::EXTERNAL_WINDOW_SECONDS)),
                $appCars[$reading->id] ?? [],
            );

            if ($people !== []) {
                $withPeople++;
            }

            $rows[] = [
                'id' => $reading->id,
                'at' => $at,
                'plate' => (string) $reading->plate,
                'color' => $reading->color,
                'gate' => $reading->gate,
                'file' => $reading->file,
                'people' => $people,
            ];
        }

        return [
            'readings' => $rows,
            'total' => count($rows),
            'truncated' => $truncated,
            'with_people' => $withPeople,
            'members_unavailable' => $membersUnavailable,
        ];
    }

    /**
     * Sócios na catraca da mesma portaria a até 15 s, no formato da tabela de
     * pessoas do acesso. A mesma pessoa duas vezes na janela aparece uma vez.
     */
    private function membersAround(array $members, Carbon $at, ?string $gate): array
    {
        $rows = [];

        foreach ($this->around($members, $at, self::MEMBER_WINDOW_SECONDS) as $access) {
            if ($gate && $access['gate'] && $access['gate'] !== $gate) {
                continue;
            }

            $key = 'associado:' . ($access['member_id'] ?? $access['name']);
            $rows[$key] ??= [
                'key' => $key,
                'kind' => 'associado',
                'label' => 'Associado',
                'ident' => $access['title_code'] ? 'Mat. ' . $access['title_code'] : null,
                'name' => $access['name'],
                'detail' => null,
                'telephone' => $access['telephone'],
                'time' => $access['at']->format('H:i:s'),
                'allowed' => true,
            ];
        }

        return array_values($rows);
    }

    /** Pedidos de carro de aplicativo, placa a placa, para a leitura mais próxima. */
    private function appCarsByReading($readings, Carbon $first, Carbon $last): array
    {
        $byPlate = [];
        foreach ($readings as $reading) {
            if (PlateReadings::isPlate($reading->plate)) {
                $byPlate[$this->correlation->normalizePlate((string) $reading->plate)][$reading->id] = $reading->getRawOriginal('entry_date');
            }
        }

        $requests = $this->correlation->appCarRequestsForPlates(array_keys($byPlate), $first, $last)
            ->groupBy('vehicle_plate');

        $result = [];
        foreach ($requests as $plate => $plateRequests) {
            foreach ($this->correlation->appCarsByEntry($byPlate[$plate] ?? [], $plateRequests) as $readingId => $rows) {
                $result[$readingId] = $rows;
            }
        }

        return $result;
    }

    /**
     * Indexa por segundo (timestamp) para achar a janela de cada leitura sem
     * varrer a lista inteira.
     *
     * @param  array<int, array{at: Carbon}>  $rows
     */
    private function bySecond(array $rows): array
    {
        $index = [];
        foreach ($rows as $row) {
            $index[$row['at']->getTimestamp()][] = $row;
        }

        return $index;
    }

    private function around(array $index, Carbon $at, int $window): array
    {
        $found = [];
        $center = $at->getTimestamp();

        for ($second = $center - $window; $second <= $center + $window; $second++) {
            foreach ($index[$second] ?? [] as $row) {
                $found[] = $row;
            }
        }

        return $found;
    }
}
