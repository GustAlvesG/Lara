<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Parking\ElectricVehicleController;
use App\Models\Parking\ElectricVehicle;
use App\Models\Parking\ElectricVehiclePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Motos elétricas para o app da guarita (Lara Externos), `api_token:portaria`.
 * Só consulta e só cadastro ativo. CPF, telefone e a observação da secretaria
 * não saem daqui.
 *
 * Mudou o formato? Atualize
 * docs/prompts/LaraExternos/motos-eletricas-consulta-prompt.md.
 */
class ElectricVehicleApiController extends Controller
{
    private const LIMIT = 20;

    public function index(Request $request): JsonResponse
    {
        $term = is_string($request->query('q')) ? trim($request->query('q')) : '';

        if (mb_strlen($term) < 2 || mb_strlen($term) > 100) {
            return response()->json([
                'ok' => false,
                'error' => 'term_required',
                'message' => 'Informe a matrícula, o nome, a identificação, o modelo ou a cor (pelo menos 2 letras ou números).',
            ], 422);
        }

        $found = ElectricVehicle::active()->search($term)->with('photos')
            ->orderBy('member_name')->orderBy('id')
            ->limit(self::LIMIT + 1)->get();

        return response()->json([
            'ok' => true,
            'truncated' => $found->count() > self::LIMIT,
            'vehicles' => $found->take(self::LIMIT)->map(fn (ElectricVehicle $v) => $this->row($v))->values(),
        ]);
    }

    public function photo(Request $request, ElectricVehicle $electricVehicle, ElectricVehiclePhoto $photo): Response
    {
        abort_unless($electricVehicle->isActive(), 404);

        return ElectricVehicleController::photoResponse($electricVehicle, $photo, $request->query('size') === 'thumb');
    }

    private function row(ElectricVehicle $vehicle): array
    {
        return [
            'id' => $vehicle->id,
            'title_code' => $vehicle->title_code,
            'member_name' => $vehicle->member_name,
            'member_type' => $vehicle->member_titular ? 'titular' : 'dependente',
            'chassis' => $vehicle->chassis,
            'brand_model' => $vehicle->brand_model,
            'color' => $vehicle->color,
            'photos' => $vehicle->photos->map(function (ElectricVehiclePhoto $photo) use ($vehicle) {
                $path = route('api.parking.electric-vehicles.photo', [$vehicle, $photo], false);

                return ['id' => $photo->id, 'path' => $path, 'thumb_path' => $path . '?size=thumb'];
            })->values(),
        ];
    }
}
