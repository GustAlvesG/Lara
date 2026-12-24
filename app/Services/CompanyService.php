<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Jobs\SendPoliTextMessage;
use App\Models\Company\Company;
use App\Models\Company\CompanyWorker;
use App\Models\Company\CompanyAccessRule;
use App\Models\Company\CompanyAccessLog;
use App\Models\Company\OneOffAccess;
use App\Models\AppDriver;
use App\Models\Freelancer;
use App\Models\FreelancerService;
use App\Models\UberAccessRequest;
use App\Services\RuleValidatorService;
use App\Exceptions\TicketException;
use App\Models\Ticket\Ticket;
use App\Services\Ticket\TicketCheckinService;
use Illuminate\Support\Facades\Schema;
use App\Support\Cpf;
use App\Models\Access\AccessArea;
use App\Services\Access\AccessAreas;


class CompanyService
{
    /**
     * Nome que aparece no lugar da empresa parceira quando quem foi consultado
     * é um freelancer. Ele não pertence a nenhuma empresa: o vínculo é o
     * contrato.
     */
    public const FREELANCER_LABEL = 'Freelancer';

    /** O mesmo, para quem entra por liberação pontual: não há empresa a nomear. */
    public const ONE_OFF_LABEL = 'Liberação Pontual';

    /** O mesmo, para quem entra com ingresso de evento (módulo Ingressos). */
    public const TICKET_LABEL = 'Ingresso';

    private OneOffAccessService $oneOffAccessService;

    // Opcional porque o CompanyController instancia o serviço com `new`.
    public function __construct(?OneOffAccessService $oneOffAccessService = null)
    {
        $this->oneOffAccessService = $oneOffAccessService ?? new OneOffAccessService();
    }

    /* ---------------------------------------------------------------------
     | Local de acesso (24/12/2026)
     |
     | A consulta e o registro respondem "entra AQUI?": cada linha volta com
     | `areas` (os locais que a pessoa tem agora) e `allowed` para o local da
     | consulta. Sem local, Clube — o app da guarita antigo não manda local.
     | Ver docs/funcionalidades/locais-de-acesso.md.
     |---------------------------------------------------------------------*/

    /** Motivo de quem tem liberação agora, mas não para o local da consulta. */
    public const REASON_AREA_NOT_ALLOWED = 'area_not_allowed';

    private string $area = AccessArea::CLUBE;

    private ?bool $logHasArea = null;

    /** O local da consulta (código já validado pelo chamador; vazio = Clube). */
    public function atArea(?string $code): static
    {
        $this->area = filled($code) ? (string) $code : AccessArea::CLUBE;

        return $this;
    }

    public function area(): string
    {
        return $this->area;
    }

    private function areas(): AccessAreas
    {
        return app(AccessAreas::class);
    }

    /**
     * Acrescenta os locais à linha e decide para o local da consulta. Quem
     * tem liberação, mas não aqui, sai negado com `area_not_allowed`.
     *
     * @param  list<string>  $areas  os locais que a liberação dá agora (vazio = nenhum)
     */
    private function applyArea(array $entry, array $areas): array
    {
        $entry['areas'] = $areas;
        $entry['areas_label'] = $areas === [] ? null : $this->areas()->label($areas);

        if ($entry['allowed'] && !in_array($this->area, $areas, true)) {
            $entry['allowed'] = false;
            $entry['reason'] = self::REASON_AREA_NOT_ALLOWED;
            $entry['area_message'] = 'Liberado só para: ' . $entry['areas_label'] . '.';
        }

        return $entry;
    }

    /** Toda linha do histórico passa por aqui: grava o local da consulta. */
    private function log(array $attributes): CompanyAccessLog
    {
        $this->logHasArea ??= Schema::hasColumn('company_access_logs', 'access_area_id');

        if ($this->logHasArea && !array_key_exists('access_area_id', $attributes)) {
            $attributes['access_area_id'] = $this->areas()->find($this->area)?->id;
        }

        return CompanyAccessLog::create($attributes);
    }

    public function getAllCompanies()
    {
        return Company::with(['workers', 'rules.weekdays'])->orderBy('name')->get();
    }

    public function getCompanyAccessStatus(Company $company): bool
    {
        return $this->validateRulesForAccess($company);
    }

    /**
     * Detalhes carregados sob demanda (accordion): funcionários com status de
     * acesso individual e regras da empresa. O cálculo de acesso por funcionário
     * fica fora do carregamento da listagem para não pesar a página.
     */
    public function getCompanyAccessDetails(Company $company): array
    {
        $company->load(['workers', 'rules.weekdays', 'rules.worker']);

        $workers = $company->workers->map(function (CompanyWorker $worker) use ($company) {
            return [
                'id'      => $worker->id,
                'name'    => $worker->name,
                'position'=> $worker->position,
                'allowed' => ($areas = $this->workerAreasNow($company, $worker)) !== [],
                'areas_label' => $areas === [] ? null : $this->areas()->label($areas),
                'url'     => route('company.worker.show', [$company->id, $worker->id]),
            ];
        })->values();

        $rules = $company->rules->map(function (CompanyAccessRule $rule) {
            return [
                'id'          => $rule->id,
                'type'        => $rule->type,
                'description' => $rule->description,
                'worker'      => $rule->worker?->name,
                'start_date'  => $rule->start_date ? date('d/m/Y', strtotime($rule->start_date)) : null,
                'end_date'    => $rule->end_date ? date('d/m/Y', strtotime($rule->end_date)) : null,
                'start_time'  => $rule->start_time ? date('H:i', strtotime($rule->start_time)) : null,
                'end_time'    => $rule->end_time ? date('H:i', strtotime($rule->end_time)) : null,
                'weekdays'    => $rule->weekdays->pluck('short_name_pt')->values(),
                'areas_label' => $rule->accessAreasLabel(),
            ];
        })->values();

        return [
            'workers' => $workers,
            'rules'   => $rules,
        ];
    }

    public function createCompany($request)
    {
        $data = $request->only(['name', 'telephone', 'email', 'address', 'description']);

        if ($request->hasFile('image')) {
            $data['image'] = $this->saveCompanyImage($request->file('image'));
        }

        $company = Company::create($data);
        return $company;
    }

    public function updateCompany($request, Company $company): Company
    {
        $data = $request->only(['name', 'telephone', 'email', 'address', 'description']);

        if ($request->hasFile('image')) {
            $data['image'] = $this->saveCompanyImage($request->file('image'));
        }

        $company->update($data);
        return $company;
    }

    private function saveCompanyImage($file): string
    {
        $imageName = 'company_' . time() . '.' . $file->getClientOriginalExtension();
        $file->move(public_path('images'), $imageName);
        return $imageName;
    }

    public function getCompanyDetails($company)
    {
        $company->load([
            'workers' => fn($q) => $q->with(['rules', 'latestAccessLog', 'creator', 'editor'])->orderBy('name'),
            'rules.weekdays',
            'rules.worker',
            'rules.creator',
            'rules.editor',
        ]);
        return $company;
    }

    public function storeWorker($data)
    {
        $company = Company::findOrFail($data['company_id']);

        $workerData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'position' => $data['position'] ?? $data['role'] ?? 'Funcionário',
            'telephone' => $data['telephone'] ?? null,
            'document' => isset($data['document']) ? (preg_replace('/\D/', '', $data['document']) ?: null) : null,
            'image' => $data['image'] ?? null,
            'created_by_user' => auth()->id(),
        ];

        if (isset($data['image']) && !empty($data['image'])) {
            $workerData['image'] = $this->saveBase64Image($data['image']);
        }

        $worker = $company->workers()->create($workerData);

        return $worker;
    }

    public function updateWorker(array $data, CompanyWorker $worker): CompanyWorker
    {
        $fields = array_intersect_key($data, array_flip(['name', 'email', 'position', 'telephone', 'document']));

        if (isset($fields['document'])) {
            $fields['document'] = preg_replace('/\D/', '', $fields['document']) ?: null;
        }

        if (!empty($data['image'])) {
            $fields['image'] = $this->saveBase64Image($data['image']);
        }

        $fields['updated_by_user'] = auth()->id();

        $worker->update($fields);
        return $worker;
    }

    public function storeAccessRule($data) {
        $company = Company::findOrFail($data['company_id']);

        $ruleData = [
            'company_worker_id' => $data['company_worker_id'] ?? null,
            'company_id' => $data['company_id'],
            'type' => $data['type'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? null,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'description' => $data['description'] ?? null,
            'created_by_user' => auth()->id(),
        ];

        $rule = $company->rules()->create($ruleData);

        if (isset($data['days']) && is_array($data['days'])) {
            $rule->weekdays()->sync($data['days']);
            $rule->load('weekdays');
        }

        // Locais (24/12/2026): nada marcado = Clube. A exclusão grava como veio.
        $rule->syncAccessAreas($data['access_areas'] ?? [], close: $rule->type !== 'exclude');

        return $rule;
    }

    /**
     * Liberação rápida de um funcionário (23/12/2026), pela lista de Empresas
     * ou pelo perfil da empresa, sem abrir o perfil do funcionário: uma regra
     * individual de inclusão, todos os dias da semana, no período escolhido.
     * Devolve a regra e se o funcionário entra agora.
     *
     * @param  array{start_date: string, end_date: string, start_time?: ?string, end_time?: ?string, description?: ?string, access_areas?: list<string>}  $data
     * @return array{rule: CompanyAccessRule, allowed: bool}
     */
    public function quickRelease(Company $company, CompanyWorker $worker, array $data): array
    {
        $rule = $this->storeAccessRule([
            'company_id' => $company->id,
            'company_worker_id' => $worker->id,
            'type' => 'include',
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'description' => filled($data['description'] ?? null) ? $data['description'] : 'Liberação rápida',
            'days' => [1, 2, 3, 4, 5, 6, 7],
            'access_areas' => $data['access_areas'] ?? [],
        ]);

        return ['rule' => $rule, 'allowed' => $this->validateRulesForAccess($company, $worker)];
    }

    /** O funcionário entra agora? (regras dele vigentes, senão as da empresa) */
    public function workerAllowedNow(Company $company, CompanyWorker $worker): bool
    {
        return $this->validateRulesForAccess($company, $worker);
    }

    public function updateAccessRule($data, CompanyAccessRule $rule): CompanyAccessRule
    {
        $fields = array_intersect_key($data, array_flip(['type', 'start_date', 'end_date', 'start_time', 'end_time', 'description']));
        $fields['updated_by_user'] = auth()->id();
        $rule->update($fields);

        if (isset($data['days']) && is_array($data['days'])) {
            $rule->weekdays()->sync($data['days']);
        } else {
            $rule->weekdays()->sync([]);
        }

        $rule->syncAccessAreas($data['access_areas'] ?? [], close: $rule->type !== 'exclude');

        return $rule;
    }

    /**
     * `$logTicketMiss`: código de ingresso que não acha nada vai para o
     * histórico também na consulta (23/11/2026) — era aí que a portaria
     * desistia sem deixar rastro. O `registerAccess` passa false: ele já grava
     * o "não encontrado" do jeito dele (sem duplicar a linha).
     */
    public function validateTryToAccess($data, bool $logTicketMiss = true)
    {
        $target = $data['target'];

        if ($this->isUberPlateTarget($target)) {
            return $this->validateUberAccess($target);
        }

        // Código de ingresso (o QR do ingresso, ou digitado: `CT-48291`,
        // `ct48291`, só `48291` ou o `ING-…` antigo): o ingresso daquele código.
        if (TicketCheckinService::looksLikeCode($target)) {
            $entries = $this->ticketsAvailable()
                ? app(TicketCheckinService::class)->find($target)->map(fn (Ticket $t) => $this->ticketAccessEntry($t))->values()->all()
                : [];

            if ($entries === []) {
                // O código digitado que não acha nada fica no histórico: no
                // primeiro evento não havia como contar as tentativas perdidas.
                if ($logTicketMiss && $this->ticketsAvailable()) {
                    $this->log([
                        'target'  => mb_substr(trim($target), 0, 40),
                        'allowed' => false,
                        'reason'  => TicketCheckinService::REASON_NOT_FOUND,
                    ]);
                }

                return ['found' => false, 'reason' => TicketCheckinService::REASON_NOT_FOUND, 'workers' => []];
            }

            return ['found' => true, 'type' => 'ticket', 'company_id' => null, 'company' => self::TICKET_LABEL, 'workers' => $entries];
        }

        $allWorkers = false;

        if (Str::startsWith($target, '*') || Str::endsWith($target, '*')) {
            $allWorkers = true;
            $target = str_replace('*', '', $target);
        }

        if ($this->isValidCPF($target)) {
            // Com e sem máscara: há prestador antigo gravado como 123.456.789-00.
            $matchedWorkers = CompanyWorker::with('company')
                ->whereIn('document', Cpf::variants($target))
                ->get();

            // O mesmo CPF pode responder por dois cadastros diferentes:
            // terceirizado de empresa parceira e freelancer com contrato. Quem
            // está na portaria digita um CPF e quer saber se AQUELA pessoa
            // entra — venha a autorização de onde vier —, então os dois
            // caminhos são consultados e o resultado é somado. A liberação
            // pontual é o terceiro caminho, e o ingresso de evento com a entrada
            // aberta agora (Ingressos) é o quarto; entram na mesma soma.
            $freelancerEntries = $this->freelancerAccessEntries($target);
            $oneOffEntries = $this->oneOffAccessEntries($target);
            $otherEntries = array_merge($freelancerEntries, $oneOffEntries, $this->ticketAccessEntries($target));

            if ($matchedWorkers->isEmpty() && $otherEntries === []) {
                return ['found' => false, 'reason' => 'worker_not_found', 'workers' => []];
            }

            $response = [];
            foreach ($matchedWorkers as $worker) {
                $response[] = $this->workerEntry($worker->company, $worker);
            }

            $first = $matchedWorkers->first();
            return [
                'found'      => true,
                // Sem terceirizado no resultado, o cabeçalho da consulta é o da
                // primeira outra linha (freelancer ou liberação pontual): não
                // há empresa parceira a nomear.
                'type'       => $first ? 'worker' : $otherEntries[0]['type'],
                'company_id' => $first?->company->id,
                'company'    => $first ? $first->company->name : $otherEntries[0]['company'],
                'workers'    => array_merge($response, $otherEntries),
            ];
        }

        $company = Company::where('name', 'like', '%' . $target . '%')->first();
        if (!$company) {
            return ['found' => false, 'reason' => 'company_not_found', 'workers' => []];
        }

        $response = [];
        foreach ($company->workers()->get() as $worker) {
            $response[] = $this->workerEntry($company, $worker);
        }

        return [
            'found'      => true,
            'company_id' => $company->id,
            'company'    => $company->name,
            'workers'    => $response,
        ];
    }

    /**
     * Endpoint único de registro de acesso. O tipo é definido pelo conteúdo do
     * target enviado no corpo:
     *   - CPF (terceirizado)          → funcionário da empresa parceira
     *   - PLACA.Nome.Obs              → motorista de aplicativo
     *   - texto livre (nome empresa)  → empresa parceira
     */
    public function registerAccess($data): array
    {
        $target = trim((string) ($data['target'] ?? ''));

        if ($this->isAppDriverTarget($target)) {
            return $this->registerAppDriverAccess($data);
        }

        if ($this->isUberPlateTarget($target)) {
            return $this->registerUberAccess($target);
        }

        $result = $this->validateTryToAccess($data, logTicketMiss: false);

        if (!$result['found']) {
            $this->log([
                'company_id'        => null,
                'company_worker_id' => null,
                'target'            => $data['target'],
                'allowed'           => false,
                'reason'            => $result['reason'],
            ]);

            return $result;
        }

        foreach ($result['workers'] as $index => $worker) {
            // O `id` de uma linha de freelancer é de outra tabela: gravá-lo em
            // company_worker_id apontaria para o terceirizado errado.
            if (($worker['type'] ?? 'worker') === 'freelancer') {
                $this->logFreelancerAccess($worker, $data['target']);
                continue;
            }

            // Registrar QUEIMA a liberação pontual. A linha volta atualizada:
            // se outro registro a queimou no meio do caminho, ela vira negada.
            if (($worker['type'] ?? 'worker') === 'one_off') {
                $result['workers'][$index] = $this->logOneOffAccess($worker, $data['target']);
                continue;
            }

            // Registrar USA o ingresso (check-in), como a liberação pontual.
            if (($worker['type'] ?? 'worker') === 'ticket') {
                $result['workers'][$index] = $this->logTicketAccess($worker, $data['target']);
                continue;
            }

            $this->log([
                'company_id'        => $worker['company_id'] ?? $result['company_id'],
                'company_worker_id' => $worker['id'],
                'target'            => $data['target'],
                'allowed'           => $worker['allowed'],
                'reason'            => $worker['reason'] ?? ($worker['allowed'] ? 'access_granted' : 'access_denied'),
            ]);
        }

        return $result;
    }

    /**
     * Registra o acesso de um motorista de aplicativo a partir de um target no
     * formato "PLACA.NomeMotorista.Obs" (Obs é opcional). O veículo é cadastrado
     * automaticamente caso ainda não exista e o acesso é gravado no histórico.
     */
    public function registerAppDriverAccess(array $data): array
    {
        $parts = explode('.', $data['target'], 3);

        $plate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $parts[0] ?? ''));
        $name  = trim($parts[1] ?? '');
        $obs   = isset($parts[2]) ? (trim($parts[2]) ?: null) : null;

        if ($plate === '' || $name === '') {
            return ['found' => false, 'reason' => 'invalid_target'];
        }

        $driver = AppDriver::firstOrCreate(
            ['plate' => $plate],
            ['name' => $name]
        );

        $this->log([
            'company_id'        => null,
            'company_worker_id' => null,
            'app_driver_id'     => $driver->id,
            'target'            => $plate,
            'obs'               => $obs,
            'allowed'           => true,
            'reason'            => 'app_driver_access',
        ]);

        return [
            'found'    => true,
            'created'  => $driver->wasRecentlyCreated,
            'driver'   => [
                'id'    => $driver->id,
                'plate' => $driver->plate,
                'name'  => $driver->name,
                'obs'   => $obs,
            ],
        ];
    }

    /**
     * Valida o acesso de um Uber a partir da placa informada. O acesso é
     * considerado válido quando existe um pedido de Uber com a exata placa
     * cadastrada, ainda aguardando o acesso do motorista e dentro da validade
     * (expires_at no futuro).
     *
     * O retorno segue o mesmo formato do fluxo de terceirizados para que o
     * monitor de acesso consiga renderizar o resultado sem alterações.
     */
    public function validateUberAccess(string $target): array
    {
        $plate = $this->normalizePlate($target);

        $request = UberAccessRequest::where('vehicle_plate', $plate)
            ->where('status', UberAccessRequest::STATUS_AGUARDANDO_ACESSO)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->latest('expires_at')
            ->first();

        if (!$request) {
            return [
                'found'   => false,
                'reason'  => 'uber_not_found',
                'type'    => 'uber',
                'plate'   => $plate,
                'workers' => [],
            ];
        }

        return $this->uberAccessPayload($request, $plate);
    }

    /**
     * Formato único de resposta de um pedido de Uber encontrado. Vive separado
     * porque duas portas chegam ao mesmo pedido: a placa digitada no monitor e
     * o clique na linha da tela de "aguardando acesso" — e o JS do monitor
     * renderiza as duas com o mesmo código.
     */
    private function uberAccessPayload(UberAccessRequest $request, ?string $plate = null): array
    {
        $plate = $plate ?: (string) $request->vehicle_plate;

        return [
            'found'      => true,
            'type'       => 'uber',
            'plate'      => $plate,
            'company_id' => null,
            'company'    => 'Uber · ' . $plate,
            'uber'       => [
                'id'             => $request->id,
                'matricula'      => $request->matricula,
                'requester_name' => $request->requester_name,
                'club_location'  => $request->club_location,
                'vehicle_plate'  => $request->vehicle_plate,
                'screenshot_url' => $request->screenshot_url,
                'expires_at'     => optional($request->expires_at)->toIso8601String(),
                'member_validation'       => $request->member_validation,
                'member_validation_label' => $request->memberValidationLabel(),
                'member_validation_name'  => $request->member_validation_name,
                'member_validation_type'  => $request->member_validation_type,
                'member_validation_detail' => $request->member_validation_detail,
                'employee_id'             => $request->employee_id,
            ],
            'workers'    => [[
                'id'        => $request->id,
                'name'      => $request->requester_name ?: $plate,
                'matricula' => $request->matricula,
                'allowed'   => true,
                'image'     => null,
            ]],
        ];
    }

    /**
     * Valida e registra no histórico o acesso de um Uber. Conclui o pedido,
     * marca accessed_at e vence o expires_at, gravando um CompanyAccessLog e
     * mantendo o histórico unificado com os demais tipos de acesso.
     */
    public function registerUberAccess(string $target): array
    {
        $result = $this->validateUberAccess($target);

        if ($result['found']) {
            // Acesso validado: conclui o pedido e vence a validade no mesmo
            // instante, impedindo que a mesma placa seja reutilizada.
            $request = UberAccessRequest::find($result['uber']['id']);

            if ($request) {
                $request->update([
                    'status'      => UberAccessRequest::STATUS_CONCLUIDO,
                    'accessed_at' => now(),
                    'expires_at'  => now(),
                ]);

                $this->notifyUberArrival($request);
            }
        }

        $this->log([
            'company_id'             => null,
            'company_worker_id'      => null,
            'uber_access_request_id' => $result['found'] ? $result['uber']['id'] : null,
            'target'                 => $result['plate'],
            // Anexa a imagem da solicitação ao log para consulta posterior.
            'screenshot_url'         => $result['found'] ? ($result['uber']['screenshot_url'] ?? null) : null,
            'allowed'                => $result['found'],
            'reason'                 => $result['found'] ? 'uber_access_granted' : 'uber_not_found',
        ]);

        return $result;
    }

    /**
     * A fila da portaria: todos os pedidos prontos, esperando o motorista.
     *
     * Sem filtro e sem paginação de propósito. A validade é de 30 minutos, a
     * fila real tem poucas linhas, e esconder linha atrás de busca ou de
     * página esconderia justamente o pedido que se procura — o Monitor mostra
     * a fila inteira e quem identifica o carro é a pessoa na portaria. O teto
     * é só uma trava de segurança.
     */
    public function uberWaitingQueue(int $limit = 200): array
    {
        $waiting = UberAccessRequest::where('status', UberAccessRequest::STATUS_AGUARDANDO_ACESSO)
            ->orderByRaw('expires_at is null')
            ->orderBy('expires_at')
            ->limit($limit)
            ->get();

        // Vencido continua na fila: o cron que expira roda depois, e o
        // motorista que chegou 30s atrasado não pode ficar sem saída.
        [$expirados, $validos] = $waiting->partition(
            fn (UberAccessRequest $req) => $req->expires_at !== null && $req->expires_at->isPast()
        );

        // Quem ainda está respondendo o WhatsApp agora. É o outro lado do
        // mesmo problema: o motorista chega antes de o associado terminar de
        // preencher, e a portaria precisa saber que o pedido existe.
        $emPreenchimento = UberAccessRequest::whereIn('status', UberAccessRequest::CAPTURE_STATUSES)
            ->where('last_message_at', '>=', now()->subMinutes(15))
            ->latest('last_message_at')
            ->limit(50)
            ->get();

        return [
            'validos'         => $validos->values(),
            'expirados'       => $expirados->values(),
            'emPreenchimento' => $emPreenchimento,
        ];
    }

    /**
     * A fila serializada para o Monitor de Acesso (aplicação Python).
     *
     * `expires_in_seconds` vai pronto, e negativo quando já venceu: o cliente
     * não precisa acertar fuso nem relógio com o servidor para mostrar quanto
     * falta — a conta é sempre a do servidor.
     */
    public function uberWaitingPayload(int $limit = 200): array
    {
        $queue = $this->uberWaitingQueue($limit);

        return [
            'generated_at' => now()->toIso8601String(),
            'counts' => [
                'waiting' => $queue['validos']->count(),
                'expired' => $queue['expirados']->count(),
                'filling' => $queue['emPreenchimento']->count(),
            ],
            // Válidos e vencidos na mesma lista, cada um com a sua marca: os
            // dois são liberáveis, e separá-los em dois campos só obrigaria o
            // cliente a percorrer duas vezes para montar uma tela só.
            'requests' => $queue['validos']->concat($queue['expirados'])
                ->map(fn (UberAccessRequest $req) => $this->uberWaitingItem($req))
                ->values()
                ->all(),
            'filling' => $queue['emPreenchimento']
                ->map(fn (UberAccessRequest $req) => [
                    'id'                    => $req->id,
                    'status'                => $req->status,
                    'status_label'          => $req->statusLabel(),
                    'requester_name'        => $req->requester_name,
                    'matricula'             => $req->matricula,
                    'contact_phone'         => $req->contact_phone,
                    'contact_name_whatsapp' => $req->contact_name_whatsapp,
                    'club_location'         => $req->club_location,
                    'vehicle_plate'         => $req->vehicle_plate,
                    'started_at'            => optional($req->created_at)->toIso8601String(),
                    'last_message_at'       => optional($req->last_message_at)->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }

    private function uberWaitingItem(UberAccessRequest $request): array
    {
        $expired = $request->expires_at !== null && $request->expires_at->isPast();

        return [
            'id'                    => $request->id,
            'status'                => $request->status,
            'expired'               => $expired,
            'expires_at'            => optional($request->expires_at)->toIso8601String(),
            'expires_in_seconds'    => $request->expires_at ? now()->diffInSeconds($request->expires_at, false) : null,
            'requester_name'        => $request->requester_name,
            'matricula'             => $request->matricula,
            'contact_phone'         => $request->contact_phone,
            'contact_name_whatsapp' => $request->contact_name_whatsapp,
            'club_location'         => $request->club_location,
            'vehicle_plate'         => $request->vehicle_plate,
            'screenshot_url'        => $request->screenshot_url,
            'member_validation'       => $request->member_validation,
            'member_validation_label' => $request->memberValidationLabel(),
            'member_validation_name'  => $request->member_validation_name,
            'member_validation_type'  => $request->member_validation_type,
            'member_validation_detail' => $request->member_validation_detail,
            'employee_id'             => $request->employee_id,
            'requested_at'         => optional($request->completed_at ?? $request->created_at)->toIso8601String(),
        ];
    }

    /**
     * Registra o acesso de um pedido escolhido na tela de "Aguardando acesso
     * do motorista" — pelo id do pedido, não pela placa.
     *
     * É a saída para o erro de preenchimento no WhatsApp: quando o associado
     * digita a placa errada, nenhuma consulta por placa acha o pedido, mas o
     * porteiro tem o carro na frente dele e o print da corrida na tela. Quem
     * confere aqui é a pessoa, e o que ela escolheu é um pedido específico.
     *
     * A validade vencida NÃO bloqueia: o pedido continua "aguardando acesso"
     * até o cron passar, e segurar o motorista por causa de um atraso de
     * minutos só empurraria o porteiro para fora do sistema. O log registra a
     * diferença no `reason`.
     */
    public function registerUberAccessById(int $requestId): array
    {
        $request = UberAccessRequest::find($requestId);

        if (!$request || $request->status !== UberAccessRequest::STATUS_AGUARDANDO_ACESSO) {
            return [
                'found'   => false,
                'reason'  => $request ? 'uber_request_not_waiting' : 'uber_request_not_found',
                'type'    => 'uber',
                'plate'   => (string) ($request->vehicle_plate ?? ''),
                'status'  => $request->status ?? null,
                'workers' => [],
            ];
        }

        $expired = $request->expires_at !== null && $request->expires_at->isPast();

        $request->update([
            'status'      => UberAccessRequest::STATUS_CONCLUIDO,
            'accessed_at' => now(),
            'expires_at'  => now(),
        ]);

        $this->notifyUberArrival($request);

        $result = $this->uberAccessPayload($request);

        $this->log([
            'company_id'             => null,
            'company_worker_id'      => null,
            'uber_access_request_id' => $request->id,
            'target'                 => $result['plate'],
            'screenshot_url'         => $request->screenshot_url,
            'allowed'                => true,
            // Liberado fora da validade continua sendo liberado, mas o
            // histórico precisa distinguir um do outro.
            'reason'                 => $expired ? 'uber_access_granted_expired' : 'uber_access_granted_manual',
        ]);

        return $result;
    }

    /**
     * Corrige a placa de um pedido ainda aguardando o motorista.
     *
     * A placa é o único campo do fluxo que o porteiro consegue conferir com o
     * carro à vista, e é o que mais chega errado. Corrigir aqui devolve o
     * pedido ao caminho normal (a consulta por placa volta a achá-lo) e evita
     * que o histórico guarde a placa de um carro que nunca entrou.
     */
    public function updateUberRequestPlate(int $requestId, string $plate): array
    {
        $request = UberAccessRequest::find($requestId);

        if (!$request || $request->status !== UberAccessRequest::STATUS_AGUARDANDO_ACESSO) {
            return [
                'found'  => false,
                'reason' => $request ? 'uber_request_not_waiting' : 'uber_request_not_found',
            ];
        }

        $normalized = $this->normalizePlate($plate);

        if (!$this->isPlate($normalized)) {
            return ['found' => false, 'reason' => 'invalid_plate', 'plate' => $normalized];
        }

        $previous = $request->vehicle_plate;
        $request->update(['vehicle_plate' => $normalized]);

        Log::info('Uber: placa corrigida na portaria', [
            'uber_access_request_id' => $request->id,
            'de'                     => $previous,
            'para'                   => $normalized,
            'user_id'                => auth()->id(),
        ]);

        return ['found' => true, 'plate' => $normalized, 'previous_plate' => $previous];
    }

    /**
     * Avisa o associado, pelo WhatsApp, que o carro dele chegou.
     *
     * Enfileira e volta: o porteiro não espera a Poli responder, e a Poli fora
     * do ar não segura a liberação do acesso — que a esta altura já está
     * gravada. O aviso é o último passo, e o mais dispensável dos três.
     *
     * Vai em TODO acesso concluído, inclusive quando o MultiClubes não
     * confirmou o par nome/matrícula: a mensagem informa a chegada do veículo,
     * não atesta a validação do sócio — e o carro chegou de qualquer forma.
     */
    private function notifyUberArrival(UberAccessRequest $request): void
    {
        if (blank($request->contact_phone)) {
            Log::info('Uber: acesso concluído sem telefone para avisar', [
                'uber_access_request_id' => $request->id,
            ]);

            return;
        }

        $encerrar = (bool) config('poli.messages.uber_arrival.close_after', true);

        SendPoliTextMessage::dispatch(
            phone: $request->contact_phone,
            text: $this->uberArrivalMessage($request),
            contactUuid: $request->contact_uuid,
            uberAccessRequestId: $request->id,
            closeAfter: $encerrar,
        );
    }

    /**
     * Os dados vêm de texto livre digitado no WhatsApp, então cada linha é
     * condicional: sem nome não há saudação, sem local a linha do destino não
     * entra. O primeiro nome basta — o WhatsApp costuma devolver o nome do
     * contato com sufixos ("Gustavo Coordenador de TI|Gustavo") —, e sai com
     * a inicial maiúscula mesmo quando foi digitado "GUSTAVO" ou "gustavo".
     *
     * Blocos separados por linha em branco: saudação, o aviso e os dados do
     * carro. O rodapé depende de para onde o atendimento vai depois do aviso,
     * e quem o põe é o SendPoliTextMessage, que decide isso na hora do envio.
     */
    private function uberArrivalMessage(UberAccessRequest $request): string
    {
        $textos = config('poli.messages.uber_arrival');
        $nome = Str::of((string) $request->requester_name)->trim()->before(' ')->before('|')->value();
        $placa = (string) $request->vehicle_plate;
        $blocos = [];

        if ($nome !== '') {
            $blocos[] = str_replace(':nome', mb_convert_case($nome, MB_CASE_TITLE, 'UTF-8'), $textos['saudacao']);
        }

        // :placa ainda vale no corpo, para quem personalizou o texto no .env
        // antes de a placa ganhar linha própria.
        $blocos[] = str_replace(':placa', $placa, $textos['corpo']);

        $dados = [];
        if ($placa !== '' && filled($textos['placa'] ?? null) && !str_contains($textos['corpo'], ':placa')) {
            $dados[] = str_replace(':placa', $placa, $textos['placa']);
        }
        if (filled($request->club_location)) {
            $dados[] = str_replace(':local', trim($request->club_location), $textos['local']);
        }
        if ($dados !== []) {
            $blocos[] = implode("\n", $dados);
        }

        return implode("\n\n", $blocos);
    }

    /* ---------------------------------------------------------------------
     | Freelancer
     |
     | O freelancer não tem regra de acesso cadastrada: quem autoriza a entrada
     | dele é o CONTRATO. Ter serviço registrado para agora — com a
     | antecedência de 30 min do model — é o que libera a portaria.
     |---------------------------------------------------------------------*/

    /**
     * Uma linha por freelancer cadastrado com este CPF: permitida quando existe
     * contrato liberando a portaria neste instante, negada quando o cadastro
     * existe mas não há serviço na janela. Lista vazia quando o CPF não é de
     * nenhum freelancer — aí a consulta segue sendo só de terceirizado.
     *
     * @return array<int, array>
     */
    private function freelancerAccessEntries(string $cpf): array
    {
        $freelancers = Freelancer::whereIn('cpf', Cpf::variants($cpf))->get();

        return $freelancers->map(fn(Freelancer $freelancer) => $this->freelancerAccessEntry($freelancer))
            ->values()
            ->all();
    }

    /**
     * O resultado da portaria para um freelancer: o primeiro contrato que
     * estiver liberando a entrada agora, ou a negativa quando não há nenhum.
     * O formato acompanha o das linhas de terceirizado para que o monitor
     * renderize os dois lado a lado.
     */
    private function freelancerAccessEntry(Freelancer $freelancer): array
    {
        $now = now();

        $services = $freelancer->freelancerServices()
            ->with('functionFreelancer')
            ->aroundAccessWindow($now)
            ->orderBy('start_date')
            ->orderBy('start_time')
            ->get()
            ->filter(fn(FreelancerService $service) => $service->allowsAccessAt($now));

        // Dois contratos na janela: vale o que libera o local da consulta
        // (24/12/2026); nenhum libera, fica o primeiro (negado pelo local).
        $service = $services->first(fn(FreelancerService $s) => in_array($this->area, $s->grantedAccessAreaCodes(), true))
            ?? $services->first();
        $areas = $service ? $this->areas()->closure($services->flatMap(fn(FreelancerService $s) => $s->grantedAccessAreaCodes())->all()) : [];

        return $this->applyArea([
            'id'         => $freelancer->id,
            'type'       => 'freelancer',
            'name'       => $freelancer->name,
            'allowed'    => $service !== null,
            'image'      => $freelancer->imageUrl(),
            'company_id' => null,
            'company'    => self::FREELANCER_LABEL,
            'reason'     => $service ? 'freelancer_access_granted' : 'freelancer_no_service',
            'service'    => $service ? [
                'id'       => $service->id,
                'location' => $service->location,
                'function' => $service->functionFreelancer?->name,
                'period'   => $service->formattedPeriod(),
                'window'   => $service->formattedAccessWindow(),
            ] : null,
        ], $areas);
    }

    /**
     * Registra no histórico o acesso de um freelancer já identificado — o
     * caminho do botão "Registrar" do monitor, equivalente ao
     * registerWorkerAccess() do terceirizado.
     */
    public function registerFreelancerAccess(int $freelancerId): array
    {
        $freelancer = Freelancer::find($freelancerId);

        if (!$freelancer) {
            return ['found' => false, 'reason' => 'freelancer_not_found', 'workers' => []];
        }

        $entry = $this->freelancerAccessEntry($freelancer);

        $this->logFreelancerAccess($entry, $freelancer->cpf ?? $freelancer->name);

        return [
            'found'      => true,
            'type'       => 'freelancer',
            'company_id' => null,
            'company'    => self::FREELANCER_LABEL,
            'workers'    => [$entry],
        ];
    }

    /**
     * Grava a linha do freelancer no MESMO histórico dos terceirizados: é a
     * mesma portaria, e separar as duas tabelas obrigaria o porteiro a olhar em
     * dois lugares para reconstituir um turno.
     */
    private function logFreelancerAccess(array $entry, string $target): void
    {
        $this->log([
            'company_id'            => null,
            'company_worker_id'     => null,
            'freelancer_id'         => $entry['id'],
            // Só há contrato a vincular quando foi ele que liberou a entrada.
            'freelancer_service_id' => $entry['allowed'] ? ($entry['service']['id'] ?? null) : null,
            'target'                => $target,
            'allowed'               => $entry['allowed'],
            'reason'                => $entry['reason'],
        ]);
    }

    /* ---------------------------------------------------------------------
     | Liberação pontual
     |
     | A exceção da portaria: alguém sem empresa, Uber ou contrato, liberado
     | para UMA entrada no dia em que a liberação foi criada. A chave é o CPF,
     | então a consulta da portaria não muda.
     |---------------------------------------------------------------------*/

    /**
     * No máximo uma linha: a liberação de hoje (vale o dia todo desde
     * 24/12/2026, entra e sai). Liberação cancelada ou de outro dia não
     * aparece: para a portaria, ela não existe.
     *
     * @return array<int, array>
     */
    private function oneOffAccessEntries(string $cpf): array
    {
        $access = OneOffAccess::forCpf($cpf)->onDate(today())->whereNull('canceled_at')->latest('id')->first();

        return $access ? [$this->oneOffAccessEntry($access)] : [];
    }

    private function oneOffAccessEntry(OneOffAccess $access): array
    {
        $status = $access->status();
        $available = $status === OneOffAccess::STATUS_AVAILABLE;

        return $this->applyArea([
            'id'         => $access->id,
            'type'       => 'one_off',
            'name'       => $access->name,
            'allowed'    => $status === OneOffAccess::STATUS_AVAILABLE,
            'image'      => $access->imageUrl(),
            'company_id' => null,
            'company'    => self::ONE_OFF_LABEL,
            'reason'     => 'one_off_access_' . match ($status) {
                OneOffAccess::STATUS_AVAILABLE => 'granted',
                default                        => $status,
            },
            'one_off'    => [
                'reason'        => $access->reason,
                // Lazy de propósito: sem autor gravado, o belongsTo nem
                // consulta a tabela de usuários.
                'authorized_by' => $access->creator?->name,
                'created_at'    => $access->created_at?->format('H:i'),
                // Hora da primeira entrada (não gasta mais nada desde 24/12/2026).
                'used_at'       => $access->used_at?->format('H:i'),
            ],
        ], $available ? $access->grantedAccessAreaCodes() : []);
    }

    /**
     * Registra o acesso de uma liberação pontual já identificada — o caminho
     * do botão "Registrar" do monitor.
     */
    public function registerOneOffAccess(int $oneOffAccessId): array
    {
        $access = OneOffAccess::find($oneOffAccessId);

        if (!$access) {
            return ['found' => false, 'reason' => 'one_off_access_not_found', 'workers' => []];
        }

        $entry = $this->logOneOffAccess($this->oneOffAccessEntry($access), $access->cpf);

        return [
            'found'      => true,
            'type'       => 'one_off',
            'company_id' => null,
            'company'    => self::ONE_OFF_LABEL,
            'workers'    => [$entry],
        ];
    }

    /**
     * Grava a entrada no histórico (e a hora da primeira, na liberação). Quem
     * valida e quem registra são dois momentos: se entre eles a liberação foi
     * cancelada, ou o dia virou, a linha é gravada — e devolvida — com o
     * estado real, negada. Não gasta nada desde 24/12/2026.
     */
    private function logOneOffAccess(array $entry, string $target): array
    {
        if ($entry['allowed']) {
            $access = OneOffAccess::find($entry['id']);

            if ($access && $this->oneOffAccessService->consume($access)) {
                $entry['one_off']['used_at'] = $access->used_at->format('H:i');
            } else {
                $entry = $access
                    ? $this->oneOffAccessEntry($access->fresh())
                    : array_merge($entry, ['allowed' => false, 'reason' => 'one_off_access_not_found']);
            }
        }

        $this->log([
            'company_id'        => null,
            'company_worker_id' => null,
            'one_off_access_id' => $entry['id'],
            'target'            => $target,
            'allowed'           => $entry['allowed'],
            'reason'            => $entry['reason'],
        ]);

        return $entry;
    }

    /**
     * Ingressos pagos do CPF em eventos com a entrada aberta agora. O já usado
     * também aparece (negado, com a hora), para a portaria saber por que não
     * entra de novo.
     *
     * @return array<int, array>
     */
    private function ticketAccessEntries(string $cpf): array
    {
        if (! $this->ticketsAvailable()) {
            return [];
        }

        return app(TicketCheckinService::class)->find($cpf)
            ->map(fn (Ticket $ticket) => $this->ticketAccessEntry($ticket))
            ->values()
            ->all();
    }

    private function ticketAccessEntry(Ticket $ticket): array
    {
        $checkins = app(TicketCheckinService::class);
        $state = $checkins->evaluate($ticket, null, $this->area);

        return [
            'id'         => $ticket->id,
            'type'       => 'ticket',
            'name'       => $ticket->holder_name,
            'allowed'    => $state['allowed'],
            'image'      => null,
            'company_id' => null,
            'company'    => self::TICKET_LABEL,
            'reason'     => $state['reason'],
            'ticket'     => [
                'code'      => $ticket->code,
                'event'     => $ticket->event?->title,
                'type'      => $ticket->typeLabel(),
                // Ingresso de mesa/lugar (nunca entra): o lugar; null nos de entrada.
                'seat'      => $ticket->seat?->label,
                'message'   => $state['message'],
                'window'    => $checkins->windowLabel($ticket),
                'used_at'   => $ticket->checked_in_at?->format('H:i'),
            ],
            // Locais do ingresso (tipo, senão evento; nenhum = Clube). A
            // decisão do local já vem do evaluate (ticket_area_not_allowed).
            'areas'       => $areas = $checkins->areasFor($ticket),
            'areas_label' => $this->areas()->label($areas),
        ];
    }

    /** Registro pelo botão do monitor: o ingresso já identificado. */
    public function registerTicketAccess(int $ticketId): array
    {
        $ticket = $this->ticketsAvailable() ? Ticket::with(['event.days', 'type.day', 'checkins'])->find($ticketId) : null;

        if (! $ticket) {
            return ['found' => false, 'reason' => 'ticket_not_found', 'workers' => []];
        }

        $entry = $this->logTicketAccess($this->ticketAccessEntry($ticket), $ticket->code);

        return [
            'found'      => true,
            'type'       => 'ticket',
            'company_id' => null,
            'company'    => self::TICKET_LABEL,
            'workers'    => [$entry],
        ];
    }

    /**
     * Faz o check-in e grava no histórico. Se entre a consulta e o registro o
     * ingresso foi usado (ou a entrada fechou), a linha é gravada — e
     * devolvida — negada, com o estado real.
     */
    private function logTicketAccess(array $entry, string $target): array
    {
        if ($entry['allowed']) {
            $ticket = Ticket::find($entry['id']);

            try {
                $ticket = app(TicketCheckinService::class)->checkIn($ticket, null, Ticket::CHECKIN_MONITOR, false, $this->area);
                $entry = $this->ticketAccessEntry($ticket);
                // Acabou de entrar: na portaria, a linha é a da entrada liberada.
                $entry['allowed'] = true;
                $entry['reason'] = TicketCheckinService::REASON_GRANTED;
                $entry['ticket']['message'] = 'Entrada registrada às ' . now()->format('H:i')
                    . ($this->area === AccessArea::CLUBE ? '' : ' (' . $this->areas()->name($this->area) . ')') . '.';
            } catch (TicketException) {
                $entry = $this->ticketAccessEntry($ticket->fresh(['event.days', 'type.day', 'checkins']));
            }
        }

        $this->log([
            'company_id'        => null,
            'company_worker_id' => null,
            'ticket_id'         => $entry['id'],
            'target'            => $target,
            'allowed'           => $entry['allowed'],
            'reason'            => $entry['reason'],
        ]);

        return $entry;
    }

    /**
     * A tabela dos ingressos existe? Os testes de Externos sobem um banco
     * mínimo sem ela; em produção, a migration a cria antes do monitor usar.
     */
    private function ticketsAvailable(): bool
    {
        return $this->ticketsAvailable ??= Schema::hasTable('tickets');
    }

    private ?bool $ticketsAvailable = null;

    public function registerWorkerAccess(int $workerId): array
    {
        $worker = CompanyWorker::with('company')->find($workerId);

        if (!$worker) {
            return ['found' => false, 'reason' => 'worker_not_found', 'workers' => []];
        }

        $company = $worker->company;
        $entry = $this->workerEntry($company, $worker);

        $this->log([
            'company_id'        => $company->id,
            'company_worker_id' => $worker->id,
            'target'            => $worker->document ?? $worker->name,
            'allowed'           => $entry['allowed'],
            'reason'            => $entry['reason'],
        ]);

        return [
            'found'      => true,
            'company_id' => $company->id,
            'company'    => $company->name,
            'workers'    => [$entry],
        ];
    }

    /**
     * A linha do terceirizado na portaria: os locais que as regras dão agora
     * e a decisão para o local da consulta.
     */
    private function workerEntry(Company $company, CompanyWorker $worker): array
    {
        $areas = $this->workerAreasNow($company, $worker);

        return $this->applyArea([
            'id'         => $worker->id,
            'type'       => 'worker',
            'name'       => $worker->name,
            'allowed'    => $areas !== [],
            'reason'     => $areas !== [] ? 'access_granted' : 'access_denied',
            'image'      => $worker->image ? asset('images/' . $worker->image) : null,
            'company_id' => $company->id,
            'company'    => $company->name,
        ], $areas);
    }

    /** Entra agora em algum local? (o selo das listas e dos perfis) */
    private function validateRulesForAccess(Company $company, ?CompanyWorker $worker = null): bool
    {
        return $this->workerAreasNow($company, $worker) !== [];
    }

    /**
     * Os locais que as regras liberam agora (vazio = nenhum): as regras
     * individuais vigentes, se houver, senão as da empresa.
     *
     * @return list<string>
     */
    public function workerAreasNow(Company $company, ?CompanyWorker $worker = null): array
    {
        $ctx = [
            'current_date' => now()->toDateString(),
            'current_time' => now()->toTimeString(),
        ];
        $rv = new RuleValidatorService();

        $companyRules = $company->rules()->with($this->ruleRelations())->whereNull('company_worker_id')->get();
        $baseline = $this->applyRuleSet($companyRules, $rv, $ctx);

        if (!$worker) {
            return $baseline;
        }

        // Só as regras individuais VIGENTES (pela data) substituem as da empresa
        // (23/12/2026). Antes, uma regra individual vencida — como a de uma
        // liberação rápida de um dia — deixava o funcionário bloqueado para
        // sempre, em vez de ele voltar às regras gerais, como dizem o perfil e o guia.
        $workerRules = $company->rules()->with($this->ruleRelations())->where('company_worker_id', $worker->id)->get()
            ->filter(fn (CompanyAccessRule $rule) => $rule->isWithinValidityPeriod($ctx['current_date']));

        if ($workerRules->isEmpty()) {
            return $baseline;
        }

        return $this->applyRuleSet($workerRules, $rv, $ctx);
    }

    /**
     * Locais que um conjunto de regras libera agora: a união dos locais das
     * inclusões que batem, menos os das exclusões que batem (excluir o Clube
     * derruba o Parque — `AccessAreas::subtract`). Regra sem local = Clube,
     * então a exclusão antiga continua barrando tudo.
     *
     * @return list<string>
     */
    private function applyRuleSet($rules, RuleValidatorService $rv, array $ctx): array
    {
        $areas = [];

        foreach ($rules->where('type', 'include') as $rule) {
            if ($rv->validate($rule, $ctx)) {
                $areas = array_merge($areas, $rule->grantedAccessAreaCodes());
            }
        }

        if ($areas === []) {
            return [];
        }

        $areas = $this->areas()->closure($areas);

        foreach ($rules->where('type', 'exclude') as $rule) {
            if ($rv->validate($rule, $ctx)) {
                $areas = $this->areas()->subtract($areas, $rule->excludedAccessAreaCodes());
            }
        }

        return $areas;
    }

    /** Os locais das regras vêm junto quando a tabela existe (testes sobem banco parcial). */
    private function ruleRelations(): array
    {
        return $this->areas()->available() ? ['weekdays', 'accessAreas'] : ['weekdays'];
    }

    private function saveBase64Image(string $base64): string
    {
        list($type, $imageData) = explode(';', $base64);
        list(, $imageData) = explode(',', $imageData);
        $imageName = 'worker_' . time() . '.jpg';
        file_put_contents(public_path('images/' . $imageName), base64_decode($imageData));
        return $imageName;
    }

    /**
     * Detecta o formato "PLACA.Nome.Obs": o primeiro segmento precisa ser uma
     * placa válida (Mercosul ABC1D23 ou antiga ABC1234) e precisa haver um nome.
     * CPF (que também contém pontos) não passa, pois "123" não é placa.
     */
    private function isAppDriverTarget(string $target): bool
    {
        $parts = explode('.', $target);

        if (count($parts) < 2 || trim($parts[1]) === '') {
            return false;
        }

        $plate = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $parts[0]));

        return (bool) preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $plate)
            || (bool) preg_match('/^[A-Z]{3}[0-9]{4}$/', $plate);
    }

    /**
     * Detecta um target que é apenas uma placa (Mercosul ABC1D23 ou antiga
     * ABC1234), sem nome nem observação. É o formato usado para consultar o
     * acesso de Uber. CPF e nome de empresa não passam nesse teste.
     */
    private function isUberPlateTarget(string $target): bool
    {
        return $this->isPlate($this->normalizePlate($target));
    }

    private function normalizePlate(string $target): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $target));
    }

    private function isPlate(string $plate): bool
    {
        return (bool) preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $plate)
            || (bool) preg_match('/^[A-Z]{3}[0-9]{4}$/', $plate);
    }

    private function isValidCPF($cpf)
    {
        $cpf = preg_replace('/\D/', '', $cpf);

        if (strlen($cpf) != 11) {
            return false;
        }

        if (preg_match('/^(\\d)\\1{10}$/', $cpf)) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $d = 0;
            for ($c = 0; $c < $t; $c++) {
                $d += $cpf[$c] * (($t + 1) - $c);
            }
            $d = ((10 * $d) % 11) % 10;
            if ($cpf[$c] != $d) {
                return false;
            }
        }

        return true;
    }
}
