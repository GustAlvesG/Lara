<?php

namespace App\Models\Parking;

use Illuminate\Database\Eloquent\Model;

/**
 * Foto de uma moto elétrica. Os arquivos ficam no disco privado (`local`):
 * só saem pela rota da tela (com permissão) ou da API da guarita (com token).
 */
class ElectricVehiclePhoto extends Model
{
    public const DISK = 'local';

    public const DIR = 'siv/motos-eletricas';

    protected $fillable = ['electric_vehicle_id', 'file', 'thumb', 'position'];

    protected $casts = ['position' => 'integer'];

    public function vehicle()
    {
        return $this->belongsTo(ElectricVehicle::class, 'electric_vehicle_id');
    }
}
