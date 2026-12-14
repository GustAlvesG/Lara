<?php

namespace App\Http\Controllers\Parking;

use App\Http\Controllers\Controller;
use App\Http\Requests\Parking\ElectricVehicleRequest;
use App\Models\Parking\ElectricVehicle;
use App\Models\Parking\ElectricVehiclePhoto;
use App\Services\Parking\ElectricVehicleMemberDirectory;
use App\Services\Parking\ElectricVehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * SIV › Motos Elétricas (14/12/2026): motos e scooters elétricas dos sócios,
 * que não têm placa. Consulta para quem tem `siv.motos-eletricas` ou a de
 * cadastrar; gravação só com `siv.motos-eletricas.cadastrar` (nas rotas).
 */
class ElectricVehicleController extends Controller
{
    public const STATUSES = ['ativos' => 'Ativos', 'baixados' => 'Com baixa', 'todos' => 'Todos'];

    public function __construct(private ElectricVehicleService $service)
    {
    }

    public function index(Request $request): View
    {
        $term = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $status = is_string($request->query('status')) && isset(self::STATUSES[$request->query('status')])
            ? $request->query('status')
            : 'ativos';

        $vehicles = ElectricVehicle::query()->with('photos')
            ->when($status === 'ativos', fn ($q) => $q->active())
            ->when($status === 'baixados', fn ($q) => $q->retired())
            ->search($term)
            ->latest('id')
            ->paginate(24)
            ->withQueryString();

        return view('parking.electric.index', [
            'vehicles' => $vehicles,
            'term' => $term,
            'status' => $status,
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(ElectricVehicle $electricVehicle): View
    {
        return view('parking.electric.show', [
            'vehicle' => $electricVehicle->load('photos'),
            // As outras do mesmo título: a família costuma ter mais de uma.
            'siblings' => ElectricVehicle::active()->with('photos')
                ->where('title_code', $electricVehicle->title_code)
                ->whereKeyNot($electricVehicle->id)
                ->orderBy('member_name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('parking.electric.create');
    }

    public function edit(ElectricVehicle $electricVehicle): View|RedirectResponse
    {
        if (! $electricVehicle->isActive()) {
            return redirect()->route('electric-vehicles.show', $electricVehicle)
                ->with('warning', 'Este cadastro está com baixa. Reative antes de editar.');
        }

        return view('parking.electric.edit', ['vehicle' => $electricVehicle->load('photos')]);
    }

    public function store(ElectricVehicleRequest $request): JsonResponse|RedirectResponse
    {
        $vehicle = $this->service->create($request->validated(), $request->photos(), $request->user());

        return $this->saved($request, $vehicle, 'Moto elétrica cadastrada.');
    }

    public function update(ElectricVehicleRequest $request, ElectricVehicle $electricVehicle): JsonResponse|RedirectResponse
    {
        $this->service->update(
            $electricVehicle,
            $request->validated(),
            $request->photos(),
            array_map('intval', $request->validated('remove_photos') ?? []),
            $request->user(),
        );

        return $this->saved($request, $electricVehicle, 'Cadastro atualizado.');
    }

    public function retire(Request $request, ElectricVehicle $electricVehicle): RedirectResponse
    {
        $data = $request->validate(
            ['reason' => ['required', 'string', 'min:3', 'max:255']],
            ['reason.*' => 'Informe o motivo da baixa (de 3 a 255 letras).'],
        );

        $this->service->retire($electricVehicle, $data['reason'], $request->user());

        return redirect()->route('electric-vehicles.show', $electricVehicle)
            ->with('success', 'Baixa registrada. A moto não aparece mais para a portaria.');
    }

    public function reactivate(Request $request, ElectricVehicle $electricVehicle): RedirectResponse
    {
        $this->service->reactivate($electricVehicle, $request->user());

        return redirect()->route('electric-vehicles.show', $electricVehicle)
            ->with('success', 'Cadastro reativado.');
    }

    /** Busca de sócio do formulário (JSON). */
    public function members(Request $request, ElectricVehicleMemberDirectory $directory): JsonResponse
    {
        $data = $request->validate(['term' => ['required', 'string', 'max:100']]);

        try {
            return response()->json(['members' => $directory->search($data['term'])]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'O MultiClubes não respondeu. Tente de novo em alguns minutos.'], 503);
        }
    }

    public function photo(Request $request, ElectricVehicle $electricVehicle, ElectricVehiclePhoto $photo): Response
    {
        return self::photoResponse($electricVehicle, $photo, $request->query('size') === 'thumb');
    }

    /** O arquivo da foto, do disco privado — também usado pela API da guarita. */
    public static function photoResponse(ElectricVehicle $vehicle, ElectricVehiclePhoto $photo, bool $thumb): Response
    {
        $path = $thumb ? $photo->thumb : $photo->file;
        $disk = Storage::disk(ElectricVehiclePhoto::DISK);

        abort_unless((int) $photo->electric_vehicle_id === $vehicle->id && $disk->exists($path), 404);

        // Foto trocada tem id novo, então o aparelho pode guardar esta.
        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * O formulário envia por fetch, para um erro não fazer a pessoa perder as
     * fotos já escolhidas; numa requisição comum, redireciona.
     */
    private function saved(Request $request, ElectricVehicle $vehicle, string $message): JsonResponse|RedirectResponse
    {
        $url = route('electric-vehicles.show', $vehicle);

        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['redirect' => $url]);
        }

        return redirect()->to($url)->with('success', $message);
    }
}
