<?php

namespace App\Http\Controllers\Freelancer;

use App\Exceptions\SpreadsheetImportException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ImportSpreadsheetRequest;
use App\Http\Requests\StoreFreelancerRequest;
use App\Http\Requests\UpdateFreelancerRequest;
use App\Imports\FreelancerImport;
use App\Models\Freelancer;
use App\Models\FreelancerService;
use App\Services\FreelancerService as FreelancerServiceManager;
use App\Support\Cpf;
use Illuminate\Http\Request;

class FreelancerController extends Controller
{
    public function __construct(private FreelancerServiceManager $freelancerService)
    {
    }

    public function index(Request $request)
    {
        $search = $request->query('q');

        $freelancers = Freelancer::withCount('freelancerServices')
            ->when($search, fn($query) => $query->where(fn($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('cpf', 'like', "%{$search}%")
                // CPF gravado com ou sem máscara, digitado com ou sem
                ->when(Cpf::digits($search) !== '', fn($q) => $q->orWhereRaw(
                    Cpf::digitsSql('freelancers.cpf') . ' like ?',
                    ['%' . Cpf::digits($search) . '%']
                ))))
            ->orderBy('name')
            ->get();

        // O selo "Excesso de serviços" do cartão é da SEMANA ATUAL (segunda a
        // domingo): na segunda a contagem zera e o selo apaga. Olhar o
        // histórico inteiro deixava aceso para sempre quem passou do limite
        // numa semana antiga — e parecia que o freelancer estava bloqueado.
        // O histórico com ⚠️ por contrato continua na ficha do freelancer.
        [$weekStart, $weekEnd] = FreelancerService::weekBoundsFor(today());
        $weeklyCounts = FreelancerService::weeklyCountsFor($freelancers->modelKeys(), today());

        $functionCounts = FreelancerService::functionCountsFor($freelancers->modelKeys());

        foreach ($freelancers as $freelancer) {
            $freelancer->services_this_week = (int) ($weeklyCounts[$freelancer->id] ?? 0);
            $freelancer->exceeds_weekly_limit = $freelancer->services_this_week > FreelancerService::WEEKLY_LIMIT;

            // Em que funções já atuou, para as tags do card.
            $freelancer->function_counts = $functionCounts[$freelancer->id] ?? [];
        }

        return view('freelancer.freelancers.index', compact('freelancers', 'search', 'weekStart', 'weekEnd'));
    }

    public function create(FreelancerImport $import)
    {
        return view('freelancer.freelancers.create', ['importColumns' => $import->columns()]);
    }

    public function store(StoreFreelancerRequest $request)
    {
        $freelancer = $this->freelancerService->create($request->validated());

        return redirect()->route('freelancers.show', $freelancer)
            ->with('success', 'Freelancer "' . $freelancer->name . '" cadastrado com sucesso.');
    }

    /** Arquivo .xlsx em branco, no formato aceito pela importação. */
    public function importTemplate(FreelancerImport $import)
    {
        return $import->downloadTemplate();
    }

    public function import(ImportSpreadsheetRequest $request, FreelancerImport $import)
    {
        try {
            $result = $import->import($request->file('spreadsheet')->getRealPath());
        } catch (SpreadsheetImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($result['errors']) {
            return back()
                ->with('error', 'Nenhum freelancer foi importado. Corrija a planilha e envie novamente.')
                ->with('import_errors', $result['errors']);
        }

        return redirect()->route('freelancers.index')
            ->with('success', $result['imported'] . ' freelancer(s) importado(s) com sucesso.');
    }

    public function show(Freelancer $freelancer)
    {
        $freelancer->load([
            'freelancerServices.functionFreelancer',
            'freelancerServices.status',
            'createdBy',
            'updatedBy',
        ]);

        $excessFlags = FreelancerService::flagExcessWithinCollection($freelancer->freelancerServices);

        return view('freelancer.freelancers.show', compact('freelancer', 'excessFlags'));
    }

    public function update(UpdateFreelancerRequest $request, Freelancer $freelancer)
    {
        $this->freelancerService->updateFreelancer($freelancer, $request->validated());

        return redirect()->route('freelancers.show', $freelancer)
            ->with('success', 'Freelancer atualizado com sucesso.');
    }

    public function destroy(Freelancer $freelancer)
    {
        if ($freelancer->freelancerServices()->exists()) {
            return redirect()->route('freelancers.index')
                ->with('error', 'Não é possível excluir "' . $freelancer->name . '" pois possui serviços vinculados.');
        }

        $name = $freelancer->name;
        $freelancer->delete();

        return redirect()->route('freelancers.index')
            ->with('success', 'Freelancer "' . $name . '" excluído com sucesso.');
    }
}
