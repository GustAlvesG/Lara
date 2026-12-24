<?php

namespace App\Http\Controllers\Company;

use App\Models\Company\Company;
use App\Models\Company\CompanyWorker;
use App\Models\Company\CompanyAccessRule;
use App\Models\Company\CompanyAccessLog;
use App\Models\UberAccessRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyAccessRulesRequest;
use App\Http\Requests\UpdateCompanyAccessRulesRequest;
use App\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Access\AccessAreas;
use Illuminate\Validation\Rule;

class CompanyAccessRulesController extends Controller
{
    public function __construct(private CompanyService $companyService)
    {
        $this->companyService = $companyService;
    }

    public function create(Company $company)
    {
        return view('companies.rules.create', ['company' => $company->id]);
    }

    public function createForWorker(Company $company, CompanyWorker $worker)
    {
        return view('companies.rules.create', ['company' => $company->id, 'worker' => $worker]);
    }

    public function store(StoreCompanyAccessRulesRequest $request)
    {
        try {
            $this->companyService->storeAccessRule($request->all());

            if ($request->company_worker_id) {
                return redirect()->route('company.worker.show', [$request->company_id, $request->company_worker_id])
                    ->with('success', 'Regra de acesso criada com sucesso.');
            }

            return redirect()->route('company.show', $request->company_id)
                ->with('success', 'Regra de acesso criada com sucesso.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Ocorreu um erro ao criar a regra de acesso: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Liberação rápida (23/12/2026): cria a regra individual de inclusão sem
     * sair da lista de Empresas e sem recarregar a página. Responde JSON com o
     * acesso do funcionário recalculado, para a tela trocar o selo na hora.
     * Como o resto de Empresas, vale para todo mundo logado.
     */
    public function quickRelease(Request $request, Company $company, CompanyWorker $worker): JsonResponse
    {
        abort_unless((int) $worker->company_id === (int) $company->id, 404);

        $data = $request->validate([
            'period' => ['required', 'in:today,tomorrow,range'],
            'start_date' => ['exclude_unless:period,range', 'required', 'date', 'after_or_equal:today'],
            'end_date' => ['exclude_unless:period,range', 'required', 'date', 'after_or_equal:start_date'],
            'start_time' => ['nullable', 'date_format:H:i', 'required_with:end_time'],
            'end_time' => ['nullable', 'date_format:H:i', 'required_with:start_time', 'after:start_time'],
            'description' => ['nullable', 'string', 'max:500'],
        ] + app(AccessAreas::class)->validationRules(), [
            'period.*' => 'Escolha quando liberar.',
            'start_date.required' => 'Informe o primeiro dia.',
            'start_date.after_or_equal' => 'O primeiro dia não pode ser antes de hoje.',
            'end_date.required' => 'Informe o último dia.',
            'end_date.after_or_equal' => 'O último dia não pode ser antes do primeiro.',
            'start_time.required_with' => 'Informe os dois horários, ou nenhum.',
            'end_time.required_with' => 'Informe os dois horários, ou nenhum.',
            'start_time.date_format' => 'Horário inválido.',
            'end_time.date_format' => 'Horário inválido.',
            'end_time.after' => 'O horário final precisa ser depois do inicial.',
            'description.max' => 'A observação pode ter no máximo 500 letras.',
        ]);

        [$start, $end] = match ($data['period']) {
            'today' => [now()->toDateString(), now()->toDateString()],
            'tomorrow' => [now()->addDay()->toDateString(), now()->addDay()->toDateString()],
            'range' => [$data['start_date'], $data['end_date']],
        };

        $result = $this->companyService->quickRelease($company, $worker, [
            'start_date' => $start,
            'end_date' => $end,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'description' => $data['description'] ?? null,
            'access_areas' => $data['access_areas'] ?? [],
        ]);

        $when = $start === $end
            ? \Illuminate\Support\Carbon::parse($start)->format('d/m')
            : \Illuminate\Support\Carbon::parse($start)->format('d/m') . ' a ' . \Illuminate\Support\Carbon::parse($end)->format('d/m');
        $hours = ! empty($data['start_time']) ? ", das {$data['start_time']} às {$data['end_time']}" : '';
        // O local só aparece quando não é o de sempre (só o Clube).
        $codes = $result['rule']->grantedAccessAreaCodes();
        $where = $codes === [\App\Models\Access\AccessArea::CLUBE] ? '' : ' (' . app(AccessAreas::class)->label($codes) . ')';
        $message = "Liberação criada para {$worker->name}: {$when}{$hours}{$where}.";

        $startsToday = $start === now()->toDateString();
        if ($startsToday && ! $result['allowed'] && empty($data['start_time'])) {
            $message .= ' Atenção: uma regra de exclusão do funcionário ainda bloqueia a entrada agora.';
        }

        return response()->json([
            'ok' => true,
            'message' => $message,
            'allowed' => $result['allowed'],
            'worker_id' => $worker->id,
            'company_id' => $company->id,
            'rule_id' => $result['rule']->id,
        ]);
    }

    public function edit(Company $company, CompanyAccessRule $rule)
    {
        $rule->load('weekdays', 'creator', 'editor');
        return view('companies.rules.edit', compact('company', 'rule'));
    }

    public function update(UpdateCompanyAccessRulesRequest $request, Company $company, CompanyAccessRule $rule)
    {
        try {
            $this->companyService->updateAccessRule($request->all(), $rule);

            if ($rule->company_worker_id) {
                return redirect()->route('company.worker.show', [$company->id, $rule->company_worker_id])
                    ->with('success', 'Regra de acesso atualizada com sucesso.');
            }

            return redirect()->route('company.show', $company->id)
                ->with('success', 'Regra de acesso atualizada com sucesso.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Ocorreu um erro ao atualizar a regra: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function destroy(Company $company, CompanyAccessRule $rule)
    {
        $rule->delete();
        return redirect()->route('company.show', $company->id)
            ->with('success', 'Regra de acesso removida com sucesso.');
    }

    public function bulkDestroy(Request $request, Company $company)
    {
        $ids = array_filter((array) $request->input('rule_ids', []), 'is_numeric');
        $deleted = CompanyAccessRule::where('company_id', $company->id)->whereIn('id', $ids)->delete();
        return redirect()->route('company.show', $company->id)
            ->with('success', $deleted . ' regra(s) removida(s) com sucesso.');
    }

    public function monitor()
    {
        return view('companies.access-monitor', ['accessAreas' => app(AccessAreas::class)->options()]);
    }

    public function accessLogs(Request $request)
    {
        $type = $request->input('type') === 'app' ? 'app' : 'all';

        $areas = app(AccessAreas::class);
        $relations = ['company', 'worker', 'appDriver', 'uberRequest', 'freelancer', 'freelancerService', 'oneOffAccess.creator'];
        if ($areas->available()) {
            $relations[] = 'accessArea';
        }

        $query = CompanyAccessLog::with($relations)->latest();

        // Aba separada: apenas acessos de carros de aplicativo (Uber e motoristas de app).
        if ($type === 'app') {
            $query->appCars();
        }

        // Empresa não se aplica a carros de aplicativo (só filtro por data).
        if ($type !== 'app' && $request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }

        if ($request->filled('status') && in_array($request->status, ['1', '0'])) {
            $query->where('allowed', (bool) $request->status);
        }

        // Local (24/12/2026). Registro sem local é de antes: conta como Clube.
        if ($type !== 'app' && ($area = $areas->find($request->input('access_area')))) {
            $query->atArea($area->code);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $query->search($request->input('q'));

        $logs = $query->paginate(25)->withQueryString();
        $accessAreas = $areas->options();
        $companies = Company::orderBy('name')->get();

        // Estatísticas do dia respeitam a aba selecionada.
        $statsBase = fn () => CompanyAccessLog::whereDate('created_at', today())
            ->when($type === 'app', fn ($q) => $q->appCars());

        $stats = [
            'total'   => $statsBase()->count(),
            'allowed' => $statsBase()->where('allowed', true)->count(),
            'denied'  => $statsBase()->where('allowed', false)->count(),
        ];

        return view('companies.access-logs', compact('logs', 'companies', 'stats', 'type', 'accessAreas'));
    }

    /**
     * Lista TODOS os pedidos de Uber (uber_access_requests), em qualquer status
     * — não só os que viraram acesso. Aba "Pedidos" da seção de Uber.
     */
    public function uberRequests(Request $request)
    {
        $query = UberAccessRequest::query()->latest('id');

        $this->applyUberRequestFilters($query, $request);

        $requests = $query->paginate(25)->withQueryString();
        $statuses = UberAccessRequest::STATUS_LABELS;
        $memberValidations = UberAccessRequest::MEMBER_VALIDATION_LABELS;

        $stats = [
            'total'      => UberAccessRequest::whereDate('created_at', today())->count(),
            'aguardando' => UberAccessRequest::where('status', UberAccessRequest::STATUS_AGUARDANDO_ACESSO)->count(),
            'concluido'  => UberAccessRequest::whereDate('created_at', today())->where('status', UberAccessRequest::STATUS_CONCLUIDO)->count(),
            'expirado'   => UberAccessRequest::whereDate('created_at', today())->where('status', UberAccessRequest::STATUS_EXPIRADO)->count(),
        ];

        return view('companies.uber.requests', compact('requests', 'statuses', 'memberValidations', 'stats'));
    }

    /**
     * Filtros da aba "Pedidos". Todos combinam entre si (E), e todos os campos
     * de texto são "contém" — o dado vem digitado no WhatsApp e raramente
     * chega exatamente como quem procura espera.
     *
     * Placa e telefone são comparados sem máscara: o banco guarda a placa
     * normalizada (ABC1D23) e o telefone como a Poli entrega, então procurar
     * por "ABC-1D23" ou "(41) 99999-9999" precisa achar mesmo assim.
     */
    private function applyUberRequestFilters($query, Request $request): void
    {
        if ($request->filled('status') && array_key_exists($request->status, UberAccessRequest::STATUS_LABELS)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('member_validation')
            && array_key_exists($request->member_validation, UberAccessRequest::MEMBER_VALIDATION_LABELS)) {
            $query->where('member_validation', $request->member_validation);
        }

        if ($request->filled('name')) {
            $name = trim($request->input('name'));
            $query->where(function ($q) use ($name) {
                $q->where('requester_name', 'like', "%{$name}%")
                    ->orWhere('contact_name_whatsapp', 'like', "%{$name}%");
            });
        }

        if ($request->filled('plate')) {
            $plate = $this->onlyAlphanumeric($request->input('plate'));
            $query->where('vehicle_plate', 'like', "%{$plate}%");
        }

        if ($request->filled('matricula')) {
            $matricula = trim($request->input('matricula'));
            $digits = $this->onlyDigits($matricula);
            $query->where(function ($q) use ($matricula, $digits) {
                $q->where('matricula', 'like', "%{$matricula}%");
                if ($digits !== '') {
                    $q->orWhereRaw($this->unmasked('matricula') . ' like ?', ["%{$digits}%"]);
                }
            });
        }

        if ($request->filled('phone')) {
            $phone = $this->onlyDigits($request->input('phone'));
            if ($phone !== '') {
                $query->whereRaw($this->unmasked('contact_phone') . ' like ?', ["%{$phone}%"]);
            }
        }

        if ($request->filled('location')) {
            $location = trim($request->input('location'));
            $query->where('club_location', 'like', "%{$location}%");
        }

        // Busca livre: uma caixa só para quem não sabe em qual campo o dado
        // caiu — e no fluxo do WhatsApp isso acontece o tempo todo (o nome vem
        // no campo da matrícula, a placa vem no campo do local...).
        if ($request->filled('q')) {
            $term = trim($request->input('q'));
            $digits = $this->onlyDigits($term);
            $alnum = $this->onlyAlphanumeric($term);

            $query->where(function ($q) use ($term, $digits, $alnum) {
                $q->where('requester_name', 'like', "%{$term}%")
                    ->orWhere('contact_name_whatsapp', 'like', "%{$term}%")
                    ->orWhere('club_location', 'like', "%{$term}%")
                    ->orWhere('matricula', 'like', "%{$term}%")
                    ->orWhere('member_validation_name', 'like', "%{$term}%");

                if ($alnum !== '') {
                    $q->orWhere('vehicle_plate', 'like', "%{$alnum}%");
                }

                if ($digits !== '') {
                    $q->orWhereRaw($this->unmasked('contact_phone') . ' like ?', ["%{$digits}%"])
                        ->orWhereRaw($this->unmasked('matricula') . ' like ?', ["%{$digits}%"]);
                }
            });
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
    }

    private function onlyDigits(?string $value): string
    {
        return preg_replace('/\D/', '', (string) $value);
    }

    private function onlyAlphanumeric(?string $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $value));
    }

    /**
     * A mesma coluna, sem os separadores de máscara, para comparar com um
     * termo já reduzido a dígitos.
     *
     * Sem isso a busca só acha quando a máscara do que está gravado bate com a
     * do que foi digitado — e aqui os dois lados são texto livre: a
     * matrícula/CPF vem do que o associado digitou no WhatsApp, e quem procura
     * digita como leu. Dispensa índice de propósito: a tabela é pequena e a
     * consulta já é toda em LIKE %...%.
     *
     * O nome da coluna nunca vem de entrada do usuário — é literal no
     * chamador, e assim precisa continuar.
     */
    private function unmasked(string $column): string
    {
        foreach (['.', '-', '/', ' ', '(', ')', '+'] as $separator) {
            $column = "replace({$column}, '{$separator}', '')";
        }

        return $column;
    }

    /**
     * Painel da portaria: os pedidos prontos, esperando o motorista chegar.
     *
     * Existe porque a consulta por placa do monitor é exata, e a placa é o
     * campo que mais chega errado do WhatsApp. Aqui o porteiro vê a fila
     * inteira, acha o pedido pelo nome/print/local, corrige a placa se for o
     * caso e libera — sem depender de o associado ter digitado certo.
     *
     * Sem paginação de propósito: a validade é de 30 minutos, a fila real é de
     * poucas linhas, e paginar uma tela de portaria esconderia justamente o
     * pedido que se está procurando. O teto é só uma trava de segurança.
     */
    public function uberWaiting(Request $request)
    {
        return view('companies.uber.waiting', $this->companyService->uberWaitingQueue());
    }

    /**
     * A mesma fila, em JSON, para o Monitor de Acesso (a aplicação Python que
     * roda na portaria e consome a Lara). É a metade de consulta do par: a de
     * registro é `registerUberRequestAccess`, que libera pelo `id` devolvido
     * aqui — e é assim que a placa errada digitada no WhatsApp deixa de
     * impedir a entrada.
     */
    public function uberWaitingList(Request $request)
    {
        return response()->json($this->companyService->uberWaitingPayload());
    }

    /**
     * Lista os acessos efetivamente realizados a partir do fluxo de Uber
     * (company_access_logs). Aba "Acessos Realizados" da seção de Uber.
     */
    public function uberAccesses(Request $request)
    {
        $query = CompanyAccessLog::uber()->with('uberRequest')->latest();

        if ($request->filled('status') && in_array($request->status, ['1', '0'])) {
            $query->where('allowed', (bool) $request->status);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $query->search($request->input('q'));

        $logs = $query->paginate(25)->withQueryString();

        $statsBase = fn () => CompanyAccessLog::uber()->whereDate('created_at', today());

        $stats = [
            'total'   => $statsBase()->count(),
            'allowed' => $statsBase()->where('allowed', true)->count(),
            'denied'  => $statsBase()->where('allowed', false)->count(),
        ];

        return view('companies.uber.accesses', compact('logs', 'stats'));
    }

    /**
     * Locais de acesso (24/12/2026): toda chamada da portaria pode mandar
     * `access_area` (o local escolhido pelo operador). Vazio = Clube, para o
     * app da guarita antigo seguir funcionando; código que não existe ou
     * inativo = 422. A resposta devolve o local em `access_area`.
     */
    private function atArea(Request $request): CompanyService
    {
        $request->validate([
            'access_area' => ['nullable', 'string', Rule::in(array_column(app(AccessAreas::class)->options(), 'code'))],
        ], ['access_area.in' => 'Local de acesso desconhecido.']);

        return $this->companyService->atArea($request->input('access_area'));
    }

    private function portariaJson(array $result, int $status)
    {
        $code = $this->companyService->area();

        return response()->json($result + [
            'access_area' => ['code' => $code, 'name' => app(AccessAreas::class)->name($code)],
        ], $status);
    }

    /** Os locais ativos, para o seletor do Monitor e do app da guarita. */
    public function accessAreas()
    {
        return response()->json(['areas' => app(AccessAreas::class)->options()]);
    }

    public function validateCompanyAccess(Request $request)
    {
        $request->validate(['target' => 'required|string']);

        $result = $this->atArea($request)->validateTryToAccess($request->all());

        return $this->portariaJson($result, $result['found'] ? 200 : 404);
    }

    public function registerAccess(Request $request)
    {
        $request->validate(['target' => 'required|string']);

        $result = $this->atArea($request)->registerAccess($request->all());

        return $this->portariaJson($result, $result['found'] ? 200 : 404);
    }

    public function registerWorkerAccess(Request $request)
    {
        $request->validate(['worker_id' => 'required|integer|exists:company_workers,id']);

        $result = $this->atArea($request)->registerWorkerAccess($request->integer('worker_id'));

        return $this->portariaJson($result, $result['found'] ? 200 : 404);
    }

    /**
     * Contraparte do registerWorkerAccess para o freelancer: o monitor já sabe
     * quem é (veio da consulta por CPF) e manda gravar o acesso daquela pessoa.
     */
    public function registerFreelancerAccess(Request $request)
    {
        $request->validate(['freelancer_id' => 'required|integer|exists:freelancers,id']);

        $result = $this->atArea($request)->registerFreelancerAccess($request->integer('freelancer_id'));

        return $this->portariaJson($result, $result['found'] ? 200 : 404);
    }

    /** O mesmo, para a linha de liberação pontual (vale o dia todo desde 24/12/2026). */
    public function registerOneOffAccess(Request $request)
    {
        $request->validate(['one_off_access_id' => 'required|integer|exists:one_off_accesses,id']);

        $result = $this->atArea($request)->registerOneOffAccess($request->integer('one_off_access_id'));

        return $this->portariaJson($result, $result['found'] ? 200 : 404);
    }

    /**
     * Registra a entrada de um ingresso já identificado (botão "Registrar" do
     * monitor): faz o check-in e grava no histórico.
     */
    public function registerTicketAccess(Request $request)
    {
        $request->validate(['ticket_id' => 'required|integer']);

        $result = $this->atArea($request)->registerTicketAccess($request->integer('ticket_id'));

        return $this->portariaJson($result, $result['found'] ? 200 : 404);
    }

    /**
     * Libera um pedido de Uber pelo id, a partir da tela "Aguardando acesso do
     * motorista". A placa não entra na conta: quem escolheu a linha foi o
     * porteiro, com o carro à vista.
     */
    public function registerUberRequestAccess(Request $request)
    {
        $request->validate([
            'uber_access_request_id' => 'required|integer|exists:uber_access_requests,id',
        ]);

        $result = $this->companyService->registerUberAccessById($request->integer('uber_access_request_id'));

        return response()->json($result, $result['found'] ? 200 : 409);
    }

    /** Correção da placa de um pedido que ainda aguarda o motorista. */
    public function updateUberRequestPlate(Request $request)
    {
        $request->validate([
            'uber_access_request_id' => 'required|integer|exists:uber_access_requests,id',
            'plate'                  => 'required|string|max:10',
        ]);

        $result = $this->companyService->updateUberRequestPlate(
            $request->integer('uber_access_request_id'),
            $request->input('plate')
        );

        return response()->json($result, $result['found'] ? 200 : 422);
    }
}
