<?php

namespace App\Http\Controllers;

use App\Models\Parking;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreParkingRequest;
use App\Http\Requests\UpdateParkingRequest;
use Illuminate\Http\Request;
use App\Http\Controllers\FtpController;
use App\Http\Controllers\AccessController;
use App\Services\ParkingAccessCorrelationService;
use App\Services\Parking\LikelyDrivers;
use App\Services\Parking\PeriodSearch;
use App\Services\Parking\PersonSearch;
use DateTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

class ParkingController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function search()
    {
        $startOfDay = date('Y-m-d\T00:00:00');
        $endOfDay = date('Y-m-d\T23:59:59');
        $todayParking = Parking::whereBetween('entry_date', [$startOfDay, $endOfDay])->get();

        $todayParkingCount = $todayParking->count();
        $todayParkingNoPlate = $todayParking->where('plate', 'Sem placa')->count();
        return view('parking.search')->with('todayParkingCount', $todayParkingCount)->with('todayParkingNoPlate', $todayParkingNoPlate);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreParkingRequest $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    // Método 'show' do controlador 'ParkingController'
    public function show(Request $request)
    {
        // Obtém todos os dados da requisição
        $inputs = $request->all();
        // Extrai a placa do veículo e a data dos dados da requisição
        $plate = $inputs['plate'];
        $datetime = $inputs['datetime'];

        // Define o início e o fim do dia com base na data fornecida
        $startOfDay = date('Y-m-d\T00:00:00', strtotime($datetime));
        $endOfDay = date('Y-m-d\T23:59:59', strtotime($datetime));

        // Se a data não for fornecida, define o início e o fim do dia como 'hoje'
        if ($datetime == null) {
            $startOfDay = date('Y-m-d\T00:00:00', strtotime('today'));
            $endOfDay = date('Y-m-d\T23:59:59', strtotime('today'));
        }

        // Cria um array com os dados do carro
        $car = [
            'plate' => $plate,
            'datetime' => $datetime
        ];

        // Busca os dados de estacionamento com base na placa do veículo e na data fornecida
        $data = Parking::where('plate', $plate)->whereBetween('entry_date', [$startOfDay, $endOfDay])->get();

        // Externos (terceirizado, freelancer, liberação pontual) e pedidos de
        // carro de aplicativo: o pedido casa pela placa, o externo pelo horário.
        $correlation = app(ParkingAccessCorrelationService::class);
        $appCarRequests = $correlation->appCarRequests((string) $plate, $startOfDay, $endOfDay);
        $appCarsByEntry = $correlation->appCarsByEntry($data->pluck('entry_date', 'id')->all(), $appCarRequests);

        // Inicializa arrays para os dados da resposta
        $response = [];

        // Itera sobre os dados de estacionamento
        foreach ($data as $item) {
            // Formata a data de entrada
            $temp_date = explode(' ', $item->entry_date);
            $temp_date[1] = str_replace('-', ':', $temp_date[1]);
            $date = $temp_date[0] . " " . $temp_date[1];
            $date = new Datetime($date);
            $date = $date->format('H:i:s d/m/Y');

            // Adiciona os dados formatados à resposta
            $response[] = [
                'entry_date' => $date,
                // Chama o método 'getImage' do controlador 'FtpController' para obter a imagem do carro
                'file' => FtpController::getImage($item->file),
                // Chama o método 'findAccessByTime' do controlador 'AccessController' para obter os dados de acesso
                'access' => AccessController::findAccessByTime($item->entry_date, $item->gate),
                // Externos registrados na portaria em torno do mesmo horário
                'externals' => $correlation->externalsAround($item->entry_date),
                // Pedidos de carro de aplicativo desta placa liberados nesta leitura
                'app_cars' => $appCarsByEntry[$item->id] ?? [],
            ];

            // Adiciona a cor do carro ao array do carro
            $car['color'] = $item->color;
        };

        $lasts = Parking::where('plate', $plate)->where('entry_date', '<', $endOfDay)->orderBy('entry_date', 'desc')->limit(10)->get();

        // Condutores prováveis: as pessoas ligadas a cada uma das 10 últimas
        // leituras. Externo liberado também é candidato (o tipo vira selo).
        // Carro de aplicativo fica de fora: quem pediu é o passageiro, não
        // quem dirige. A conta mora em LikelyDrivers.
        $readings = [];
        foreach ($lasts as $item) {
            $candidates = [];
            foreach (AccessController::findAccessByTime($item->entry_date, $item->gate) as $access) {
                $candidates[] = ['name' => $access->Name, 'telephone' => $access->Telephone];
            }
            foreach ($correlation->externalsAround($item->entry_date) as $external) {
                if ($external['allowed']) {
                    $candidates[] = ['name' => $external['name'], 'telephone' => $external['telephone'], 'label' => $external['label']];
                }
            }
            $readings[] = $candidates;
        }

        $likelyDrivers = LikelyDrivers::rank($readings);

        // Retorna a view 'parking.show' com os dados da resposta e do carro
        return view('parking.show')->with('data', array_reverse($response))->with('plate', $plate)->with('datetime', $datetime)->with('car', $car)->with('likelyDrivers', $likelyDrivers)->with('appCarRequests', $appCarRequests);
    }

    /**
     * Busca por pessoa (07/12/2026): sócio, terceirizado ou freelancer por
     * nome, CPF ou matrícula; depois, as entradas dela no período e as placas
     * lidas em volta de cada uma. Sem `person`, lista quem casou com o texto
     * (com um só, já mostra o resultado). Regras em PersonSearch.
     */
    public function person(Request $request, PersonSearch $search)
    {
        $validator = Validator::make($request->all(), [
            'term' => ['required_without:person', 'nullable', 'string', 'max:100'],
            'person' => ['nullable', 'string', 'max:40'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'term.required_without' => 'Informe o nome, o CPF ou a matrícula.',
            'from.required' => 'Informe a data inicial.',
            'to.required' => 'Informe a data final.',
            'to.after_or_equal' => 'A data final não pode ser antes da inicial.',
        ]);

        $validator->after(function ($validator) use ($request) {
            $term = trim((string) $request->input('term'));
            if (! $request->filled('person') && $term !== '' && ! preg_match('/^[\d.\-\/\s]+$/', $term) && mb_strlen($term) < 3) {
                $validator->errors()->add('term', 'Digite pelo menos 3 letras do nome.');
            }
            if (! $validator->errors()->hasAny(['from', 'to'])
                && Carbon::parse($request->input('from'))->addDays(PersonSearch::MAX_DAYS)->lte(Carbon::parse($request->input('to')))) {
                $validator->errors()->add('to', 'O período pode ter no máximo ' . PersonSearch::MAX_DAYS . ' dias.');
            }
        });

        if ($validator->fails()) {
            return redirect()->route('parking.search', ['busca' => 'pessoa'])
                ->withErrors($validator, 'person')->withInput();
        }

        $data = $validator->validated();
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->endOfDay();
        $term = trim((string) ($data['term'] ?? ''));

        $people = [];
        $membersUnavailable = false;
        $person = null;

        if (! empty($data['person'])) {
            try {
                $person = $search->resolve($data['person']);
            } catch (\Throwable $e) {
                report($e);

                return redirect()->route('parking.search', ['busca' => 'pessoa'])->withInput()
                    ->withErrors(['term' => 'O MultiClubes não respondeu. Tente de novo em alguns minutos.'], 'person');
            }

            if ($person === null) {
                return redirect()->route('parking.search', ['busca' => 'pessoa'])->withInput()
                    ->withErrors(['term' => 'Pessoa não encontrada. Faça a busca de novo.'], 'person');
            }
        } else {
            ['people' => $people, 'members_unavailable' => $membersUnavailable] = $search->candidates($term);

            if (count($people) === 1) {
                $person = $people[0];
            }
        }

        $result = null;
        if ($person !== null) {
            try {
                $result = $search->entries($person, $from, $to);
            } catch (\Throwable $e) {
                report($e);

                return redirect()->route('parking.search', ['busca' => 'pessoa'])->withInput()
                    ->withErrors(['term' => 'O MultiClubes não respondeu. Tente de novo em alguns minutos.'], 'person');
            }
        }

        return view('parking.person', [
            'searchMode' => 'pessoa',
            'personTerm' => $term,
            'personFrom' => $from->toDateString(),
            'personTo' => $to->toDateString(),
            'people' => $people,
            'membersUnavailable' => $membersUnavailable,
            'person' => $person,
            'result' => $result,
            'electricVehicles' => $person !== null && $request->user()?->can('acessar-motos-eletricas')
                ? $search->electricVehicles($person)
                : collect(),
        ]);
    }

    /** GET em /parking/person (voltar do navegador, link salvo): leva ao formulário. */
    public function personForm()
    {
        return redirect()->route('parking.search', ['busca' => 'pessoa']);
    }

    /**
     * Busca por horário (07/12/2026): todas as leituras da câmera no período
     * e quem foi ligado a cada uma. GET: o período pode ir na URL. Regras em
     * PeriodSearch.
     */
    public function period(Request $request, PeriodSearch $search)
    {
        $validator = Validator::make($request->all(), [
            'from' => ['required', 'date_format:Y-m-d\TH:i'],
            'to' => ['required', 'date_format:Y-m-d\TH:i', 'after:from'],
        ], [
            'from.required' => 'Informe o início do período.',
            'to.required' => 'Informe o fim do período.',
            'to.after' => 'O fim do período precisa ser depois do início.',
        ]);

        $validator->after(function ($validator) use ($request) {
            if (! $validator->errors()->hasAny(['from', 'to'])
                && Carbon::parse($request->input('from'))->addHours(PeriodSearch::MAX_HOURS)->lt(Carbon::parse($request->input('to')))) {
                $validator->errors()->add('to', 'O período pode ter no máximo ' . PeriodSearch::MAX_HOURS . ' horas.');
            }
        });

        if ($validator->fails()) {
            return redirect()->route('parking.search', ['busca' => 'horario'])
                ->withErrors($validator, 'period')->withInput();
        }

        $from = Carbon::parse($request->input('from'))->startOfMinute();
        // O minuto final entra inteiro: "até 15:00" inclui 15:00:59.
        $to = Carbon::parse($request->input('to'))->endOfMinute();

        return view('parking.period', [
            'searchMode' => 'horario',
            'periodFrom' => $from->format('Y-m-d\TH:i'),
            'periodTo' => $to->format('Y-m-d\TH:i'),
            'from' => $from,
            'to' => $to,
            'result' => $search->run($from, $to),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Parking $parking)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateParkingRequest $request, Parking $parking)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Parking $parking)
    {
        //
    }
}
