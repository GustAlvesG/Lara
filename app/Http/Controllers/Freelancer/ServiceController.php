<?php

namespace App\Http\Controllers\Freelancer;

use App\Authorization\Permissions;
use App\Exceptions\CoordinatorAuthorizationException;
use App\Exceptions\FreelancerServiceLockedException;
use App\Exceptions\SpreadsheetImportException;
use App\Http\Controllers\Concerns\AuthorizesCommercialCoordinator;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Freelancer\Concerns\ServesSignatureImages;
use App\Http\Requests\ImportSpreadsheetRequest;
use App\Http\Requests\StoreFreelancerServiceRequest;
use App\Http\Requests\StoreFreelancerServicesBulkRequest;
use App\Http\Requests\UpdateFreelancerServiceRequest;
use App\Imports\FreelancerServiceImport;
use App\Models\Freelancer;
use App\Models\FreelancerService;
use App\Models\FunctionFreelancer;
use App\Models\Status;
use App\Services\FreelancerService as FreelancerServiceManager;
use App\Services\WeeklyLimitCodeService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ServiceController extends Controller
{
    use AuthorizesCommercialCoordinator;
    use ServesSignatureImages;

    public function __construct(private FreelancerServiceManager $freelancerService)
    {
    }

    /** Imagem da assinatura, protegida pela sessão do painel. */
    public function signatureImage(FreelancerService $freelancerService, string $party)
    {
        return $this->signatureImageResponse($freelancerService, $party);
    }

    /** Ordenações aceitas na listagem; qualquer outra volta para a padrão. */
    private const SORTS = ['date', 'name'];

    /** Contratos por página na listagem. */
    private const PER_PAGE = 20;

    public function index(Request $request)
    {
        $filters = $this->indexFilters($request);

        $query = FreelancerService::with(['freelancer', 'functionFreelancer', 'status'])
            ->search($filters['q'])
            ->signatureStatus($filters['signature'])
            ->contractVersionFilter($filters['contract_version'])
            ->when($filters['freelancer_id'], fn($q, $id) => $q->where('freelancer_id', $id))
            ->when($filters['function_id'], fn($q, $id) => $q->where('function_freelancer_id', $id))
            // O período filtra pelo DIA do turno, que é como se procura um
            // contrato ("os do dia 22"), e não pela data de cadastro.
            ->when($filters['from'], fn($q, $date) => $q->whereDate('start_date', '>=', $date))
            ->when($filters['to'], fn($q, $date) => $q->whereDate('start_date', '<=', $date))
            ->sortedBy($filters['sort'], $filters['dir']);

        if ($filters['issue']) {
            // O filtro de falhas roda em PHP, então precisa do conjunto inteiro
            // em mãos antes de paginar: paginar no banco e peneirar depois
            // devolveria páginas de tamanhos aleatórios.
            $all = $query->get();
            $excessFlags = $this->excessFlagsFor($all);
            $services = $this->paginateCollection(
                $this->onlyWithIssue($all, $excessFlags, $filters['issue']),
                $request
            );
        } else {
            $services = $query->paginate(self::PER_PAGE)->withQueryString();
            // Só os freelancers desta página: o selo olha a semana inteira de
            // cada um deles, mas não precisa varrer a tabela toda.
            $excessFlags = $this->excessFlagsFor($services->getCollection());
        }

        return view('freelancer.services.index', array_merge($this->formOptions(), [
            // Sem esta permissão a lista sai sem valores e sem ações — ver a view.
            'canManage' => $request->user()->can(Permissions::FREELANCERS_SERVICOS_GERENCIAR),
            'services' => $services,
            'excessFlags' => $excessFlags,
            'filters' => $filters,
            'signatureFilters' => FreelancerService::SIGNATURE_FILTERS,
            'issueFilters' => FreelancerService::ISSUE_FILTERS,
            'contractVersionFilters' => FreelancerService::contractVersionFilters(),
        ]));
    }

    /**
     * Peneira os registros com falha. Feito em memória, e não em SQL, porque as
     * duas regras já existem em PHP: o limite semanal por semana de calendário
     * (`flagExcessWithinCollection`) e o prazo da assinatura com tolerância
     * (`isSignedAfterStart`). Reescrevê-las em SQL criaria uma segunda versão
     * das mesmas regras, fadada a divergir da que a tela mostra.
     *
     * @param  \Illuminate\Support\Collection  $services
     * @param  \Illuminate\Support\Collection  $excessFlags
     */
    private function onlyWithIssue($services, $excessFlags, string $issue)
    {
        return $services->filter(function (FreelancerService $service) use ($excessFlags, $issue) {
            $exceeds = $excessFlags[$service->id] ?? false;
            $anyIssue = $exceeds || $service->isSignedAfterStart() || $service->isUnsignedAfterStart();

            return match ($issue) {
                'weekly' => $exceeds,
                'late' => $service->isSignedAfterStart(),
                'unsigned_late' => $service->isUnsignedAfterStart(),
                // "Sem falhas" é o complemento exato de "qualquer falha": as
                // duas opções somadas devolvem a lista inteira.
                'none' => !$anyIssue,
                default => $anyIssue,
            };
        })->values();
    }

    /**
     * Pagina uma coleção já filtrada em memória, mantendo os filtros na URL das
     * páginas seguintes.
     *
     * @param  \Illuminate\Support\Collection  $items
     */
    private function paginateCollection($items, Request $request): LengthAwarePaginator
    {
        $page = Paginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $items->forPage($page, self::PER_PAGE)->values(),
            $items->count(),
            self::PER_PAGE,
            $page,
            [
                'path' => Paginator::resolveCurrentPath(),
                'query' => $request->query(),
            ]
        );
    }

    /**
     * Filtros da listagem já normalizados — a view lê daqui, e não de
     * `request()`, para o estado da tela ser sempre o mesmo que o da consulta.
     *
     * @return array<string, string|null>
     */
    private function indexFilters(Request $request): array
    {
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'date';
        $dir = $request->query('dir');

        return [
            'q' => trim((string) $request->query('q', '')) ?: null,
            'freelancer_id' => $request->query('freelancer_id') ?: null,
            'function_id' => $request->query('function_id') ?: null,
            'from' => $request->query('from') ?: null,
            'to' => $request->query('to') ?: null,
            'signature' => $request->query('signature') ?: null,
            'issue' => array_key_exists((string) $request->query('issue'), FreelancerService::ISSUE_FILTERS)
                ? $request->query('issue')
                : null,
            // A redação das cláusulas que o contrato firmou — a varredura de
            // quem foi assinado sob o texto antigo.
            'contract_version' => array_key_exists(
                (string) $request->query('contract_version'),
                FreelancerService::contractVersionFilters()
            ) ? (string) $request->query('contract_version') : null,
            'sort' => $sort,
            // Sem direção escolhida, cada ordenação tem a sua natural: data do
            // mais recente para o mais antigo, nome de A a Z.
            'dir' => in_array($dir, ['asc', 'desc'], true) ? $dir : ($sort === 'name' ? 'asc' : 'desc'),
        ];
    }

    /**
     * Selo de limite semanal das linhas exibidas. A conta é feita sobre TODOS os
     * serviços dos freelancers listados, não só sobre o que passou pelo filtro:
     * filtrar por uma data esconderia justamente os outros contratos da semana
     * que fazem o selo existir.
     */
    private function excessFlagsFor($services)
    {
        $freelancerIds = $services->pluck('freelancer_id')->unique();

        if ($freelancerIds->isEmpty()) {
            return collect();
        }

        return FreelancerService::flagExcessWithinCollection(
            FreelancerService::whereIn('freelancer_id', $freelancerIds)
                ->get(['id', 'freelancer_id', 'start_date', 'status_id', 'parent_service_id'])
        );
    }

    public function create(FreelancerServiceImport $import)
    {
        return view('freelancer.services.create', array_merge($this->formOptions(), [
            'importColumns' => $import->columns(),
        ]));
    }

    public function store(StoreFreelancerServiceRequest $request)
    {
        $data = $request->validated();

        // Contrato não é gerado enquanto o cadastro do freelancer estiver
        // incompleto: o formulário volta preenchido apontando os dados que faltam.
        $freelancer = Freelancer::find($data['freelancer_id']);

        if ($freelancer && !$freelancer->hasCompleteContractData()) {
            return back()
                ->withInput()
                ->with('error', $this->incompleteFreelancerMessage($freelancer));
        }

        // O aviso de limite semanal vem antes de gravar: o formulário volta
        // preenchido pedindo confirmação e, junto com ela, a matrícula e o PIN
        // do coordenador do Comercial — quem registra o contrato não se
        // autoriza sozinho a passar do limite.
        if (FreelancerService::wouldExceedWeeklyLimit($data['freelancer_id'], $data['start_date'])) {
            if (!$request->boolean('confirm_weekly_limit')) {
                return $this->backToWeeklyLimitConfirmation($request, $data);
            }

            try {
                $coordinator = $this->authorizeCommercialCoordinator(
                    $request->input('coordinator_matricula'),
                    $request->input('coordinator_pin'),
                    (int) $data['freelancer_id'],
                    $data['start_date'],
                );
            } catch (CoordinatorAuthorizationException $e) {
                return $this->backToWeeklyLimitConfirmation($request, $data)
                    ->with('error', $e->getMessage());
            }

            // Null quando a liberação veio do código: o mesmo número foi para
            // todos os coordenadores e não há a quem atribuir.
            $data['weekly_limit_authorized_by'] = $coordinator?->id;
            $data['weekly_limit_authorized_at'] = now();
        }

        $service = $this->freelancerService->createService($data);

        return redirect()->route('freelancer-services.show', $service)
            ->with('success', 'Serviço registrado com sucesso.');
    }

    /* ---------------------------------------------------------------------
     | Registro em massa (pelo painel, sem planilha)
     |---------------------------------------------------------------------*/

    public function bulkCreate()
    {
        return view('freelancer.services.bulk', array_merge($this->formOptions(), [
            'maxRows' => StoreFreelancerServicesBulkRequest::MAX_ROWS,
        ]));
    }

    /**
     * Grava o lote inteiro ou nenhum. É a mesma escolha da importação por
     * planilha: no meio-termo, metade entra e o reenvio duplica o resto.
     *
     * As linhas que passam do limite de 7 dias contam umas com as outras — três
     * linhas do mesmo freelancer na mesma semana estouram, ainda que ele não
     * tenha nada no banco. Passando do limite, o lote todo só grava com a
     * liberação do coordenador do Comercial (PIN ou código de e-mail), pedida
     * uma vez para o envio.
     */
    public function bulkStore(StoreFreelancerServicesBulkRequest $request)
    {
        $rows = array_values($request->validated()['services']);
        // Locais de acesso (24/12/2026): um campo para o lote todo.
        $areas = $request->validated()['access_areas'] ?? [];
        $rows = array_map(fn (array $row) => $row + ['access_areas' => $areas], $rows);
        $exceeding = FreelancerService::rowsExceedingWeeklyLimit($rows);

        $authorization = [];

        if ($exceeding) {
            if (!$request->boolean('confirm_weekly_limit')) {
                return $this->backToBulkConfirmation($request, $exceeding);
            }

            try {
                // PIN do coordenador, ou o código do lote pedido por e-mail
                // (sendBulkWeeklyLimitCode), que cobre todas as linhas que
                // passam do limite.
                $coordinator = $this->authorizeCommercialCoordinatorFor(
                    $request->input('coordinator_matricula'),
                    $request->input('coordinator_pin'),
                    $this->exceedingContracts($rows, $exceeding),
                );
            } catch (CoordinatorAuthorizationException $e) {
                return $this->backToBulkConfirmation($request, $exceeding)
                    ->with('error', $e->getMessage());
            }

            $authorization = [
                'weekly_limit_authorized_by' => $coordinator?->id,
                'weekly_limit_authorized_at' => now(),
            ];
        }

        $exceedingRows = array_flip($exceeding);

        $created = DB::transaction(function () use ($rows, $exceedingRows, $authorization) {
            foreach ($rows as $index => $row) {
                // A autorização fica gravada só nas linhas que a exigiram.
                $this->freelancerService->createService(
                    isset($exceedingRows[$index]) ? $row + $authorization : $row
                );
            }

            return count($rows);
        });

        return redirect()->route('freelancer-services.index')
            ->with('success', $created . ' serviço(s) registrado(s) com sucesso.');
    }

    /**
     * Pede por e-mail UM código para o lote inteiro: o mesmo número libera
     * todas as linhas que passam do limite. Como no registro individual, o
     * botão é do próprio formulário (`formaction`), então as linhas voltam
     * intactas.
     */
    public function sendBulkWeeklyLimitCode(StoreFreelancerServicesBulkRequest $request, WeeklyLimitCodeService $codes)
    {
        $rows = array_values($request->validated()['services']);
        $exceeding = FreelancerService::rowsExceedingWeeklyLimit($rows);

        if (!$exceeding) {
            return back()
                ->withInput($request->except('coordinator_pin'))
                ->with('success', 'Nenhuma linha passa do limite: o lote pode ser registrado sem liberação.');
        }

        try {
            $issued = $codes->issueForContracts($this->exceedingContracts($rows, $exceeding), auth()->user());
        } catch (CoordinatorAuthorizationException $e) {
            return $this->backToBulkConfirmation($request, $exceeding)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return $this->backToBulkConfirmation($request, $exceeding)
                ->with('error', 'Não foi possível enviar o e-mail com o código. Verifique o servidor de e-mail e tente novamente.');
        }

        $first = $issued->first();

        return $this->backToBulkConfirmation($request, $exceeding)->with(
            'success',
            'Código enviado aos coordenadores do setor ' . self::COORDINATOR_SECTOR . ' ('
                . WeeklyLimitCodeService::maskEmails($first->sent_to) . '). Ele libera todas as linhas '
                . 'acima do limite e vale até ' . WeeklyLimitCodeService::formatExpiry($first->expires_at)
                . '. Peça a qualquer um deles que dite o número.'
        );
    }

    /**
     * Volta ao formulário em massa com o bloco de liberação aberto e tudo o
     * que foi digitado — menos o PIN.
     *
     * @param  array<int, int>  $exceeding
     */
    private function backToBulkConfirmation(Request $request, array $exceeding)
    {
        return back()
            ->withInput($request->except('coordinator_pin'))
            ->with('confirm_weekly_limit', $this->bulkWeeklyLimitMessage($exceeding));
    }

    /**
     * Contratos (freelancer + data) das linhas que passam do limite — é a
     * eles que o código do lote fica preso.
     *
     * @param  array<int, int>  $exceeding  índices das linhas
     * @return array<int, array{0: int, 1: string}>
     */
    private function exceedingContracts(array $rows, array $exceeding): array
    {
        return WeeklyLimitCodeService::distinctContracts(array_map(
            fn(int $index) => [(int) $rows[$index]['freelancer_id'], $rows[$index]['start_date']],
            $exceeding,
        ));
    }

    /** @param  array<int, int>  $exceeding  índices das linhas */
    private function bulkWeeklyLimitMessage(array $exceeding): string
    {
        $lines = implode(', ', array_map(fn(int $index) => $index + 1, $exceeding));

        return count($exceeding) === 1
            ? 'A linha ' . $lines . ' passa do limite de ' . FreelancerService::WEEKLY_LIMIT
                . ' serviços por semana (segunda a domingo). Para gravar o lote, o '
                . 'coordenador do setor ' . self::COORDINATOR_SECTOR . ' precisa liberar.'
            : 'As linhas ' . $lines . ' passam do limite de ' . FreelancerService::WEEKLY_LIMIT
                . ' serviços por semana (segunda a domingo). Para gravar o lote, o '
                . 'coordenador do setor ' . self::COORDINATOR_SECTOR . ' precisa liberar.';
    }

    /**
     * Manda por e-mail o código de liberação ao coordenador do Comercial, para
     * quando ele não pode vir digitar o PIN. O botão fica no próprio formulário
     * (via `formaction`), então tudo que já foi preenchido volta intacto — só
     * muda a mensagem no topo do bloco de liberação.
     */
    public function sendWeeklyLimitCode(Request $request, WeeklyLimitCodeService $codes)
    {
        $data = $request->validate([
            'freelancer_id' => ['required', 'integer', 'exists:freelancers,id'],
            'start_date' => ['required', 'date'],
        ]);

        try {
            $code = $codes->issue(
                (int) $data['freelancer_id'],
                Carbon::parse($data['start_date'])->toDateString(),
                auth()->user(),
            );
        } catch (CoordinatorAuthorizationException $e) {
            return $this->backToWeeklyLimitConfirmation($request, $data)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            // Falha de SMTP não pode passar por "código enviado": quem está no
            // balcão ficaria esperando um e-mail que não saiu.
            report($e);

            return $this->backToWeeklyLimitConfirmation($request, $data)
                ->with('error', 'Não foi possível enviar o e-mail com o código. Verifique o servidor de e-mail e tente novamente.');
        }

        return $this->backToWeeklyLimitConfirmation($request, $data)->with(
            'success',
            'Código enviado aos coordenadores do setor ' . self::COORDINATOR_SECTOR . ' ('
                . WeeklyLimitCodeService::maskEmails($code->sent_to) . '). Vale até '
                . WeeklyLimitCodeService::formatExpiry($code->expires_at)
                . '. Peça a qualquer um deles que dite o número.'
        );
    }

    /** Arquivo .xlsx em branco, no formato aceito pela importação. */
    public function importTemplate(FreelancerServiceImport $import)
    {
        return $import->downloadTemplate();
    }

    public function import(ImportSpreadsheetRequest $request, FreelancerServiceImport $import)
    {
        try {
            $result = $import->import($request->file('spreadsheet')->getRealPath());
        } catch (SpreadsheetImportException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($result['errors']) {
            return back()
                ->with('error', 'Nenhum serviço foi importado. Corrija a planilha e envie novamente.')
                ->with('import_errors', $result['errors']);
        }

        $redirect = redirect()->route('freelancer-services.index')
            ->with('success', $result['imported'] . ' serviço(s) importado(s) com sucesso.');

        // O mesmo alerta do cadastro individual, resumido para o lote.
        $exceeding = $result['records']
            ->filter(fn(FreelancerService $service) => $service->exceedsWeeklyLimit())
            ->map(fn(FreelancerService $service) => $service->freelancer->name)
            ->unique()
            ->values();

        if ($exceeding->isNotEmpty()) {
            $redirect->with('warning', 'Acima do limite recomendado de '
                . FreelancerService::WEEKLY_LIMIT . ' serviços na mesma semana (segunda a domingo): ' . $exceeding->implode(', ') . '.');
        }

        return $redirect;
    }

    public function show(FreelancerService $freelancerService)
    {
        $freelancerService->load([
            'freelancer',
            'functionFreelancer',
            'status',
            'freelancerSignedBy',
            'coordinatorSignedBy',
            'paidBy',
            'cancelledBy',
            'createdBy',
            'updatedBy',
            'weeklyLimitAuthorizedBy',
            'baseService.functionFreelancer',
            'activeAmendment',
            'director',
        ]);

        return view('freelancer.services.show', array_merge($this->formOptions(), [
            'service' => $freelancerService,
            'exceedsWeeklyLimit' => $freelancerService->exceedsWeeklyLimit(),
            // Assinar como coordenador não é mais atribuição do painel: só o
            // traço desenhado no tablet vale (ver KioskController).
            'canCancel' => $this->isCoordinator() && $freelancerService->canBeCancelled(),
        ]));
    }

    /**
     * Documento do contrato (modelo do Clube dos Funcionários) preenchido com
     * os dados do serviço e com a imagem da assinatura do freelancer, quando
     * houver. Página imprimível/salvável em PDF pelo navegador.
     */
    public function document(FreelancerService $freelancerService)
    {
        $freelancerService->load([
            'freelancer',
            'functionFreelancer',
            'freelancerSignedBy',
            'coordinatorSignedBy',
            // Redação 2: a assinatura da diretoria aplicada ao documento.
            'director',
            // O documento do aditivo cita o contrato que ele altera.
            'baseService.functionFreelancer',
        ]);

        // Barra a geração do documento para cadastros incompletos — cobre também
        // contratos legados, criados antes desta trava.
        if ($freelancerService->freelancer && !$freelancerService->freelancer->hasCompleteContractData()) {
            return redirect()->route('freelancer-services.show', $freelancerService)
                ->with('error', $this->incompleteFreelancerMessage($freelancerService->freelancer));
        }

        return view('freelancer.services.document', ['service' => $freelancerService]);
    }

    public function update(UpdateFreelancerServiceRequest $request, FreelancerService $freelancerService)
    {
        try {
            $this->freelancerService->updateService($freelancerService, $request->validated());
        } catch (FreelancerServiceLockedException $e) {
            return redirect()->route('freelancer-services.show', $freelancerService)
                ->with('error', $e->getMessage());
        }

        $redirect = redirect()->route('freelancer-services.show', $freelancerService)
            ->with('success', 'Serviço atualizado com sucesso.');

        if ($freelancerService->exceedsWeeklyLimit()) {
            $redirect->with('warning', $this->weeklyLimitMessage($freelancerService));
        }

        return $redirect;
    }

    /**
     * Cancela o contrato — permitido apenas enquanto não houver assinaturas.
     */
    public function cancel(FreelancerService $freelancerService)
    {
        abort_unless($this->isCoordinator(), 403);

        try {
            $this->freelancerService->cancelService($freelancerService, auth()->user());
        } catch (FreelancerServiceLockedException $e) {
            return redirect()->route('freelancer-services.show', $freelancerService)
                ->with('error', $e->getMessage());
        }

        return redirect()->route('freelancer-services.show', $freelancerService)
            ->with('success', 'Contrato cancelado.');
    }

    public function destroy(FreelancerService $freelancerService)
    {
        try {
            // Pelo serviço, e não pelo model: excluir um aditivo também precisa
            // devolver o contrato base à vida.
            $this->freelancerService->deleteService($freelancerService);
        } catch (FreelancerServiceLockedException $e) {
            return redirect()->route('freelancer-services.show', $freelancerService)
                ->with('error', $e->getMessage());
        }

        return redirect()->route('freelancer-services.index')
            ->with('success', 'Serviço excluído com sucesso.');
    }

    private function formOptions(): array
    {
        return [
            // Os campos do contrato vêm junto para o formulário sinalizar (e
            // desabilitar) freelancers com cadastro incompleto no seletor.
            'freelancers' => Freelancer::orderBy('name')
                ->get(array_merge(['id', 'name'], Freelancer::CONTRACT_REQUIRED_FIELDS)),
            'functions' => FunctionFreelancer::orderBy('name')->get(['id', 'name', 'price']),
            'statuses' => Status::orderBy('status')->get(),
        ];
    }

    private function isCoordinator(): bool
    {
        return auth()->user()?->isCoordinator() ?? false;
    }

    /**
     * Devolve o formulário no estado "aguardando a liberação do coordenador".
     * O PIN digitado NÃO volta para a tela: sai do input reenviado, para não
     * ficar guardado na sessão nem repopular o campo.
     */
    private function backToWeeklyLimitConfirmation(Request $request, array $data)
    {
        return back()
            ->withInput($request->except('coordinator_pin'))
            ->with('confirm_weekly_limit', $this->weeklyLimitConfirmMessage($data));
    }

    /**
     * Mensagem do aviso exibido antes da gravação, contando o serviço que está
     * prestes a ser criado.
     */
    private function weeklyLimitConfirmMessage(array $data): string
    {
        $freelancer = Freelancer::find($data['freelancer_id']);
        $total = FreelancerService::countInWeeklyWindow($data['freelancer_id'], $data['start_date']) + 1;
        [$weekStart, $weekEnd] = FreelancerService::weekBoundsFor($data['start_date']);

        return 'Com este registro, ' . ($freelancer?->name ?? 'o freelancer') . ' passa a ter ' . $total
            . ' serviços na semana de ' . $weekStart->format('d/m') . ' a ' . $weekEnd->format('d/m')
            . ' (segunda a domingo; limite: ' . FreelancerService::WEEKLY_LIMIT . '). Para prosseguir, o coordenador do setor '
            . self::COORDINATOR_SECTOR . ' precisa liberar com a matrícula e o PIN dele.';
    }

    /** Mensagem padrão quando o cadastro do freelancer impede gerar o contrato. */
    private function incompleteFreelancerMessage(Freelancer $freelancer): string
    {
        return 'Cadastro de ' . $freelancer->name . ' incompleto: faltam '
            . implode(', ', $freelancer->missingContractFieldLabels())
            . '. Complete o cadastro do freelancer antes de gerar o contrato.';
    }

    private function weeklyLimitMessage(FreelancerService $service): string
    {
        return 'Atenção: ' . $service->freelancer->name . ' já possui mais de '
            . FreelancerService::WEEKLY_LIMIT . ' serviços registrados na mesma semana (segunda a domingo) '
            . '(limite recomendado: ' . FreelancerService::WEEKLY_LIMIT . ').';
    }
}
