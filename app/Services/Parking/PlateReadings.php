<?php

namespace App\Services\Parking;

use App\Models\Parking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * SIV — leituras da câmera (`parkings`) por faixa de horário, para as buscas
 * por pessoa e por horário (07/12/2026). Usa o índice parkings_entry_date_idx.
 */
class PlateReadings
{
    /** Placa que a câmera não conseguiu ler: entra na lista, mas não é placa. */
    public const NO_PLATE = 'Sem placa';

    /**
     * @return Collection<int, Parking>
     */
    public function between(Carbon $from, Carbon $to, ?int $limit = null): Collection
    {
        $query = Parking::query()
            ->whereBetween('entry_date', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')])
            ->orderBy('entry_date')
            ->orderBy('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public static function at(Parking $reading): Carbon
    {
        return Carbon::parse($reading->getRawOriginal('entry_date') ?? $reading->entry_date);
    }

    public static function isPlate(?string $plate): bool
    {
        return $plate !== null && trim($plate) !== '' && strcasecmp(trim($plate), self::NO_PLATE) !== 0;
    }
}
