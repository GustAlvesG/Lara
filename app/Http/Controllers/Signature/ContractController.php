<?php

namespace App\Http\Controllers\Signature;

use App\Exceptions\ClaudeException;
use App\Exceptions\ContractConflictException;
use App\Exceptions\ContractException;
use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\SignatureContract;
use App\Models\SignatureContractAttachment;
use App\Models\SignatureContractComment;
use App\Models\SignatureContractModel;
use App\Models\SignatureContractParty;
use App\Models\SignatureContractVersion;
use App\Models\SignatureDocument;
use App\Models\SignatureSigner;
use App\Models\User;
use App\Services\Signature\Contracts\ContractAiReviewer;
use App\Services\Signature\Contracts\ContractApprovalInitials;
use App\Services\Signature\Contracts\ContractClub;
use App\Services\Signature\Contracts\ContractContent;
use App\Services\Signature\Contracts\ContractDiff;
use App\Services\Signature\Contracts\ContractDocxExporter;
use App\Services\Signature\Contracts\ContractEditorOptions;
use App\Services\Signature\Contracts\ContractRenderer;
use App\Services\Signature\Contracts\ContractService;
use App\Services\Signature\Contracts\ContractVariables;
use App\Services\Signature\Directors\DirectorAreaService;
use App\Services\Signature\SignatureFieldTypes;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Assinaturas → Contratos: redigir, validar (Gerência) e gerar o documento
 * de assinatura. As regras de estado são do ContractService; quem pode, da
 * SignatureContractPolicy.
 */
class ContractController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private ContractService $contracts,
        private ContractRenderer $renderer,
    ) {
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', SignatureContract::class);

        $user = $request->user();
        $gerencia = $user->isManagementMember();
        $aba = match ($request->query('aba')) {
            'validar' => $gerencia ? 'validar' : 'todos',
            'assinatura' => 'assinatura',
            'arquivados' => 'arquivados',
            'vencendo' => 'vencendo',
            default => 'todos',
        };
        $status = $request->query('status');
        $busca = trim((string) $request->query('q', ''));

        // O presidente vê também os contratos que aguardam a assinatura dele (05/11/2026).
        $doPresidente = $this->awaitingPresident($user);

        $visiveis = fn($q) => $q->where(fn($w) => $w->visibleTo($user->sectorIds(), $gerencia)
            ->when($doPresidente !== [], fn($o) => $o->orWhereIn('id', $doPresidente)));

        $contratos = SignatureContract::query()
            ->tap($visiveis)
            ->with(['document.signers'])
            // Arquivados (05/11/2026) só na aba deles; nas outras, nunca.
            ->archived($aba === 'arquivados')
            ->when($aba === 'validar', fn($q) => $q->where('status', SignatureContract::STATUS_IN_REVIEW))
            ->when($aba === 'assinatura', fn($q) => $q->inSigning())
            // Vencendo (05/11/2026): término em até 60 dias ou já vencido, o mais perto primeiro.
            ->when($aba === 'vencendo', fn($q) => $q->expiring()->reorder()->orderBy('expires_on'))
            ->when(in_array($aba, ['todos', 'arquivados'], true) && isset(SignatureContract::STATUS_LABELS[$status]), fn($q) => $q->where('status', $status))
            // Cancelados (11/12/2026) saem da aba Todos por padrão; aparecem escolhendo "Cancelado" na situação.
            ->when($aba === 'todos' && !isset(SignatureContract::STATUS_LABELS[$status]), fn($q) => $q->where('status', '!=', SignatureContract::STATUS_CANCELED))
            ->search($busca)
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('signature.contracts.index', [
            'contracts' => $contratos,
            'aba' => $aba,
            'status' => $status,
            'busca' => $busca,
            'gerencia' => $gerencia,
            'aguardando' => $gerencia ? SignatureContract::where('status', SignatureContract::STATUS_IN_REVIEW)->archived(false)->count() : 0,
            'emAssinatura' => SignatureContract::query()->tap($visiveis)->archived(false)->inSigning()->count(),
            'vencendo' => SignatureContract::query()->tap($visiveis)->archived(false)->expiring()->count(),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', SignatureContract::class);

        $setores = $this->sectorsOf($request);

        return view('signature.contracts.create', [
            'sectors' => $setores,
            'models' => SignatureContractModel::whereIn('sector_id', $setores->pluck('id'))->orderBy('name')->get(),
            // Aditivo (05/11/2026): os contratos assinados que o usuário vê.
            'originals' => $this->addendumTargets($request),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', SignatureContract::class);

        $setores = $this->sectorsOf($request);

        // Aditivo (05/11/2026): nasce do contrato assinado escolhido, com as partes dele.
        if ($request->input('kind') === SignatureContract::KIND_ADDENDUM) {
            return $this->storeAddendum($request);
        }

        $dados = $request->validate([
            'sector_id' => ['required', 'integer', 'in:' . $setores->pluck('id')->join(',')],
            'title' => ['nullable', 'string', 'max:200'],
            'model_id' => ['nullable', 'integer'],
            // O clube contrata ou é contratado (18/12/2026). Em branco = o do modelo.
            'club_role' => ['nullable', 'in:' . implode(',', array_keys(ContractContent::CLUB_ROLES))],
            // Passo "Contratado" (04/11/2026): quem é a outra parte, antes das cláusulas.
            'party.kind' => ['required', 'in:pj,pf'],
            'party.gender' => ['nullable', 'in:m,f'],
            'party.name' => ['required', 'string', 'max:200'],
            'party.document' => ['required', 'string', 'max:20', function ($attr, $valor, $fail) use ($request) {
                $tipo = $request->input('party.kind') === 'pf' ? SignatureFieldTypes::CPF : SignatureFieldTypes::CNPJ;
                [, $erro] = SignatureFieldTypes::parse(['type' => $tipo], (string) $valor);

                if ($erro !== null) {
                    $fail(($tipo === SignatureFieldTypes::CPF ? 'CPF' : 'CNPJ') . ' inválido.');
                }
            }],
            'party.address' => ['required', 'string', 'max:300'],
            'party.details' => ['nullable', 'string', 'max:500'],
            'party.rep_name' => ['exclude_if:party.kind,pf', 'nullable', 'required_if:party.kind,pj', 'string', 'max:200'],
            'party.rep_cpf' => ['exclude_if:party.kind,pf', 'nullable', 'required_if:party.kind,pj', 'string', 'max:14', function ($attr, $valor, $fail) {
                [, $erro] = SignatureFieldTypes::parse(['type' => SignatureFieldTypes::CPF], (string) $valor);

                if ($erro !== null) {
                    $fail('CPF do representante inválido.');
                }
            }],
            'party.email' => ['nullable', 'email', 'max:150'],
            'party.phone' => ['nullable', 'string', 'max:30'],
        ], [
            'sector_id.in' => 'Escolha um dos seus setores.',
            'sector_id.required' => 'Você não está em nenhum setor: peça para ser incluído antes de redigir contratos.',
            'party.kind.required' => 'Diga se a outra parte é empresa (CNPJ) ou pessoa física (CPF).',
            'party.name.required' => 'Informe o nome ou a razão social da outra parte.',
            'party.document.required' => 'Informe o CNPJ ou o CPF da outra parte.',
            'party.address.required' => 'Informe o endereço da outra parte.',
            'party.rep_name.required_if' => 'Informe quem assina pela empresa.',
            'party.rep_cpf.required_if' => 'Informe o CPF de quem assina pela empresa.',
            'party.email.email' => 'E-mail da outra parte inválido.',
        ]);

        $modelo = !empty($dados['model_id'])
            ? SignatureContractModel::where('id', $dados['model_id'])->where('sector_id', $dados['sector_id'])->first()
            : null;

        $contrato = $this->contracts->create(
            (int) $dados['sector_id'],
            $setores->firstWhere('id', (int) $dados['sector_id'])?->name,
            $dados['title'] ?? null,
            $modelo,
            $request->user()->id,
            $request->user()->name,
            $dados['party'],
            $dados['club_role'] ?? null,
        );

        // Abre no passo "Variáveis": o contratado já foi dito.
        return redirect()->route('contracts.edit', ['signatureContract' => $contrato, 'passo' => 1])
            ->with('success', 'Contrato criado com a outra parte. Agora as variáveis, as cláusulas e quem assina.');
    }

    public function show(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('view', $signatureContract);

        $contrato = $signatureContract->load(['versions', 'comments', 'events', 'attachments', 'document.signers', 'parent', 'addenda']);
        $conteudo = $contrato->content ?? [];

        // A comparação é com a última versão DEVOLVIDA: é o que a Gerência viu por último.
        $devolvida = $contrato->versions->firstWhere('decision', SignatureContractVersion::DECISION_RETURNED);
        $diff = $devolvida && in_array($contrato->status, [SignatureContract::STATUS_IN_REVIEW, SignatureContract::STATUS_RETURNED, SignatureContract::STATUS_DRAFT], true)
            ? app(ContractDiff::class)->compare($devolvida->content ?? [], $conteudo)
            : null;

        return view('signature.contracts.show', $this->aiReviewData($request, $contrato) + [
            'contract' => $contrato,
            // "Substituir o modelo" (11/12/2026): os modelos do setor do contrato.
            'sectorModels' => $request->user()->can('manageLibrary', SignatureContract::class)
                ? SignatureContractModel::where('sector_id', $contrato->sector_id)->orderBy('name')->get(['id', 'name'])
                : collect(),
            // Marcar como aditivo (05/11/2026): os contratos assinados que ele pode completar.
            'addendumTargets' => $request->user()->can('changeKind', $contrato) && !$contrato->isAddendum()
                ? $this->addendumTargets($request)->reject(fn($c) => $c->id === $contrato->id)
                : collect(),
            'preview' => $this->renderer->html($conteudo, $contrato->number),
            'problems' => $this->renderer->problems($conteudo),
            'outline' => $this->renderer->outline($conteudo),
            'diff' => $diff,
            'diffVersion' => $devolvida,
        ]);
    }

    public function edit(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('update', $signatureContract);

        $conteudo = $signatureContract->content ?? ContractContent::blank();

        // Editor em tela cheia, "um Word com as ferramentas do Lara" (10/12/2026). O editor
        // anterior, em passos, continua em ?classico=1 enquanto o novo se firma.
        if (!$request->boolean('classico')) {
            return view('signature.contracts.editor', $this->editorData($request, $signatureContract, $conteudo));
        }

        return view('signature.contracts.edit', $this->aiReviewData($request, $signatureContract) + [
            'contract' => $signatureContract->load(['comments']),
            'content' => $conteudo,
            'preview' => $this->renderer->html($conteudo, $signatureContract->number),
            'problems' => $this->renderer->problems($conteudo),
            'outline' => $this->renderer->outline($conteudo),
            'tokens' => $this->renderer->availableTokens($conteudo),
            'establishments' => app(ContractClub::class)->establishmentOptions(),
            'president' => app(ContractClub::class)->president(),
            'variableTypes' => ContractVariables::LABELS,
            'commonVariables' => ContractVariables::COMMON,
            'variableUsage' => $this->renderer->variableUsage($conteudo)['usage'],
            'directors' => app(DirectorAreaService::class)->options(),
            'openComments' => $signatureContract->comments->whereNull('resolved_at'),
        ]);
    }

    public function update(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('update', $signatureContract);

        if ($request->input('next') === 'ai-review') {
            $this->authorize('aiReview', $signatureContract);
        }

        try {
            $this->contracts->save(
                $signatureContract,
                $this->contentInput($request),
                $request->user()->id,
                $request->user()->name,
                $request->filled('revision') ? (int) $request->input('revision') : null,
                $request->boolean('force'),
            );
        } catch (ContractException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($request->input('next') === 'submit') {
            return $this->submit($request, $signatureContract->fresh());
        }

        // "Salvar e analisar", no editor: a análise é sempre do texto salvo.
        if ($request->input('next') === 'ai-review') {
            return $this->runAiReview($request, $signatureContract->fresh(), 'contracts.edit');
        }

        // Volta no passo em que a pessoa estava (editor em passos) — e no editor
        // anterior, se foi dele que salvou (?classico=1, desde 10/12/2026).
        $passo = max(0, min(3, (int) $request->input('passo', 0)));

        return redirect()->route('contracts.edit', array_filter([
            'signatureContract' => $signatureContract,
            'passo' => $passo,
            'classico' => $request->boolean('classico') ? 1 : null,
        ]))
            ->with('success', 'Contrato salvo.');
    }

    /**
     * Salvar automático do editor (05/11/2026): grava o formulário inteiro
     * sem recarregar a tela. Leva a revisão do texto que a tela tem; se
     * alguém gravou depois, devolve 409 com quem e quando ("alguém salvou
     * antes de você") — `force` grava por cima, se a pessoa escolher.
     */
    public function autosave(Request $request, SignatureContract $signatureContract)
    {
        if (!$request->user()->can('update', $signatureContract)) {
            return response()->json([
                'error' => 'O contrato mudou de situação (' . mb_strtolower($signatureContract->statusLabel()) . ') e não pode mais ser editado aqui. Recarregue a página.',
                'reload' => true,
            ], 409);
        }

        $request->validate(['revision' => ['required', 'integer', 'min:0']]);

        try {
            $contrato = $this->contracts->save(
                $signatureContract,
                $this->contentInput($request),
                $request->user()->id,
                $request->user()->name,
                (int) $request->input('revision'),
                $request->boolean('force'),
            );
        } catch (ContractConflictException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'conflict' => true,
                'saved_by' => $e->savedBy,
                'revision' => $e->revision,
            ], 409);
        } catch (ContractException $e) {
            return response()->json(['error' => $e->getMessage(), 'reload' => true], 409);
        }

        return response()->json([
            'ok' => true,
            'revision' => $contrato->content_revision,
            'saved_at' => $contrato->content_saved_at?->format('H:i'),
            // As chaves das variáveis novas: o editor guarda para o nome mudar sem quebrar o [[marcador]].
            'variables' => array_column($contrato->content['variables'] ?? [], 'key'),
        ]);
    }

    /**
     * A prévia do que está no formulário, sem gravar: texto numerado e lista
     * de problemas. Mesmo renderizador do documento final. Desde 05/11/2026
     * diz também onde cada variável é usada e quais [[marcadores]] do texto
     * ainda não são variável (o editor cria sozinho).
     */
    public function preview(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('update', $signatureContract);

        // Aditivo: o retrato do original (cabeçalho e [[original:…]]) vem do serviço, não do formulário.
        $conteudo = $this->contracts->withAddendumContext($signatureContract, $this->contentInput($request));
        $uso = $this->renderer->variableUsage($conteudo);

        return response()->json([
            // Editor em tela cheia (10/12/2026): cabeçalho, qualificação, fecho e o valor de cada variável.
            'frame' => $this->renderer->editorFrame($conteudo, $signatureContract->number),
            'html' => $this->renderer->html($conteudo, $signatureContract->number),
            'problems' => $this->renderer->problems($conteudo),
            'outline' => collect($this->renderer->outline($conteudo))
                ->map(fn(array $o, string $uid) => ['uid' => $uid] + $o)
                ->values(),
            'tokens' => $this->renderer->availableTokens($conteudo),
            'variables' => array_column($conteudo['variables'] ?? [], 'key'),
            'usage' => (object) $uso['usage'],
            'unknown' => $uso['unknown'],
        ]);
    }

    /** Aditivo pelo Novo contrato (05/11/2026): só de contrato assinado que o usuário vê. */
    private function storeAddendum(Request $request)
    {
        $dados = $request->validate([
            'parent_id' => ['required', 'integer'],
            'title' => ['nullable', 'string', 'max:200'],
        ], ['parent_id.required' => 'Escolha o contrato assinado do qual este é aditivo.']);

        $original = $this->addendumTargets($request)->firstWhere('id', (int) $dados['parent_id']);

        if (!$original) {
            return back()->withInput()->withErrors(['parent_id' => 'Escolha um contrato já assinado.']);
        }

        $this->authorize('addendum', $original);

        try {
            $aditivo = $this->contracts->createAddendum($original, $request->user()->id, $request->user()->name, $dados['title'] ?? null);
        } catch (ContractException $e) {
            return back()->withInput()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.edit', ['signatureContract' => $aditivo, 'passo' => 2])
            ->with('success', 'Aditivo criado com as partes e as variáveis de ' . ($aditivo->content['addendum']['base_number'] ?? $original->number)
                . '. Escreva as cláusulas do aditivo e confira quem assina.');
    }

    /** Marca o contrato em redação como aditivo de um contrato assinado (só completa). */
    public function linkAddendum(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('changeKind', $signatureContract);

        $dados = $request->validate(
            ['parent_id' => ['required', 'integer']],
            ['parent_id.required' => 'Escolha o contrato assinado do qual este é aditivo.'],
        );

        $original = $this->addendumTargets($request)->firstWhere('id', (int) $dados['parent_id']);

        if (!$original) {
            return back()->with('warning', 'Escolha um contrato já assinado.');
        }

        try {
            $this->contracts->linkAddendum($signatureContract, $original, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', 'Agora é aditivo do contrato ' . $original->number
            . '. Entraram as partes, as variáveis e quem assina pela contratada que ainda faltavam; o que já estava aqui ficou.');
    }

    public function unlinkAddendum(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('changeKind', $signatureContract);

        try {
            $this->contracts->unlinkAddendum($signatureContract, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', 'O contrato deixou de ser aditivo. O que tinha vindo do original continua no texto.');
    }

    /**
     * Os contratos principais já assinados que o usuário vê — os que podem
     * receber aditivo (05/11/2026).
     */
    private function addendumTargets(Request $request)
    {
        $user = $request->user();

        return SignatureContract::query()
            ->visibleTo($user->sectorIds(), $user->isManagementMember())
            ->signedMain()
            ->orderByDesc('id')
            ->limit(300)
            ->get(['id', 'number', 'title', 'sector_id', 'sector_name', 'content', 'status', 'signature_document_id', 'kind']);
    }

    /** O presidente recusa a assinatura pela tela do contrato: o contrato volta para revisão. */
    public function refuseSignature(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('refuseSignature', $signatureContract);

        $dados = $request->validate(
            ['reason' => ['required', 'string', 'max:2000']],
            ['reason.required' => 'Escreva o motivo da recusa: é ele que orienta a revisão do contrato.'],
        );

        try {
            $this->contracts->refuseByPresident($signatureContract, $dados['reason'], $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.index')
            ->with('success', 'Assinatura recusada. O contrato voltou para quem redigiu, com o seu motivo como observação.');
    }

    public function submit(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('submit', $signatureContract);

        $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        try {
            $this->contracts->submit($signatureContract, $request->input('note'), $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return $this->refused($e, $signatureContract);
        }

        return redirect()->route('contracts.show', $signatureContract)
            ->with('success', 'Contrato enviado à Gerência para validação.');
    }

    /** Aprovar ou devolver (Gerência). */
    public function decide(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('decide', $signatureContract);

        $dados = $request->validate([
            'decision' => ['required', 'in:approve,return'],
            'note' => ['nullable', 'string', 'max:3000'],
            'comments' => ['nullable', 'array', 'max:' . ContractContent::MAX_CLAUSES],
            'comments.*' => ['nullable', 'string', 'max:3000'],
        ]);

        $user = $request->user();
        $visto = null;
        $vistos = app(ContractApprovalInitials::class);

        try {
            if ($dados['decision'] === 'return') {
                $this->contracts->returnToAuthor($signatureContract, $dados['note'] ?? null, $dados['comments'] ?? [], $user->id, $user->name);

                return redirect()->route('contracts.show', $signatureContract)
                    ->with('success', 'Contrato devolvido com as observações. Quem redigiu foi avisado por e-mail.');
            }

            // O visto é o PNG que o gerente enviou em "Meu visto" (11/12/2026).
            $visto = $vistos->forApproval($signatureContract, $user->id);
            $resultado = $this->contracts->approve($signatureContract, $dados['note'] ?? null, $user->id, $user->name, $visto);
        } catch (ContractException $e) {
            $vistos->discard($visto);

            return $this->refused($e, $signatureContract);
        }

        $redirect = redirect()->route('contracts.show', $signatureContract)
            ->with('success', 'Contrato aprovado: ' . $resultado['contract']->number . '. ' . $resultado['summary']);

        return $resultado['warnings'] !== [] ? $redirect->with('warning', implode(' ', $resultado['warnings'])) : $redirect;
    }

    /** Revisão automática pelo Claude: resumo das inconsistências e sugestões (quem redige e a Gerência). */
    public function aiReview(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('aiReview', $signatureContract);

        return $this->runAiReview($request, $signatureContract, 'contracts.show');
    }

    /** @param  string  $rota  a tela para onde voltar (a do contrato ou o editor) */
    private function runAiReview(Request $request, SignatureContract $signatureContract, string $rota)
    {
        $reviewer = app(ContractAiReviewer::class);

        if (!$reviewer->isAvailable()) {
            return redirect()->route($rota, $signatureContract)->with('error', 'A revisão automática não está configurada (falta a chave da API do Claude).');
        }

        // Os trechos sensíveis que a pessoa marcou para enviar; o resto deles fica de fora.
        // `extras`: trechos de texto anexados ao pedido (04/11/2026).
        $dados = $request->validate([
            'include' => ['nullable', 'array', 'max:200'],
            'include.*' => ['string', 'max:80'],
            'extras' => ['nullable', 'array', 'max:' . ContractAiReviewer::MAX_EXTRAS],
            'extras.*.title' => ['nullable', 'string', 'max:' . ContractAiReviewer::MAX_EXTRA_TITLE],
            'extras.*.text' => ['nullable', 'string', 'max:' . ContractAiReviewer::MAX_EXTRA_TEXT],
        ], [
            'extras.max' => 'Anexe no máximo ' . ContractAiReviewer::MAX_EXTRAS . ' trechos.',
            'extras.*.text.max' => 'Cada trecho anexado pode ter até ' . number_format(ContractAiReviewer::MAX_EXTRA_TEXT, 0, ',', '.') . ' caracteres.',
        ]);

        // O "Salvar e analisar" passa pela rota de salvar, sem o throttle da rota da revisão.
        $limite = 'contract-ai-review:' . $request->user()->id;

        if (RateLimiter::tooManyAttempts($limite, 6)) {
            return redirect()->route($rota, $signatureContract)->with('warning', 'Muitas análises seguidas. Espere um minuto e peça de novo.');
        }

        RateLimiter::hit($limite, 60);

        try {
            // A revisão jurídica vem junto quando quem pede é da Gerência (04/11/2026).
            $resultado = $reviewer->review(
                $signatureContract,
                $request->user()->id,
                $request->user()->name,
                $dados['include'] ?? [],
                $dados['extras'] ?? [],
                $request->user()->isManagementMember(),
            );
        } catch (ClaudeException $e) {
            return redirect()->route($rota, $signatureContract)->with('error', $e->getMessage());
        }

        return redirect()->to(route($rota, $signatureContract) . '#revisao-ia')
            ->with('success', $resultado['reused']
                ? 'O texto não mudou desde a última revisão automática: ela continua valendo.'
                : 'Revisão automática concluída. Confira os apontamentos antes de usar.');
    }

    public function reopen(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('manage', $signatureContract);

        try {
            $this->contracts->reopen($signatureContract, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.edit', $signatureContract)
            ->with('success', 'Contrato reaberto. Depois de alterar, envie de novo à Gerência.');
    }

    public function cancel(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('cancel', $signatureContract);

        // Motivo obrigatório (05/11/2026): histórico e e-mail para quem redigiu.
        $request->validate(['reason' => ['required', 'string', 'max:255']], [
            'reason.required' => 'Informe o motivo do cancelamento.',
        ]);

        try {
            $this->contracts->cancel($signatureContract, $request->input('reason'), $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.show', $signatureContract)->with('success', 'Contrato cancelado.');
    }

    /** Excluir de vez um contrato cancelado (11/12/2026). */
    public function destroy(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('delete', $signatureContract);

        $nome = $signatureContract->number ?: $signatureContract->title;

        try {
            $this->contracts->delete($signatureContract, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.index')->with('success', 'Contrato "' . $nome . '" excluído.');
    }

    /** Vigência de um contrato já assinado (05/11/2026): os antigos e a correção de prazo. */
    public function validity(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('manage', $signatureContract);

        $dados = $request->validate([
            'validity.months' => ['nullable', 'integer', 'min:1', 'max:' . ContractContent::MAX_VALIDITY_MONTHS],
            'validity.until' => ['nullable', 'date'],
        ], [
            'validity.months.integer' => 'O prazo é em meses (número inteiro).',
            'validity.until.date' => 'Data de término inválida.',
        ]);

        try {
            $this->contracts->setValidity($signatureContract, $dados['validity'] ?? [], $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.show', $signatureContract)->with('success', 'Vigência atualizada.');
    }

    /** Arquivar (05/11/2026): sai das abas do dia a dia e vai para "Arquivados". */
    public function archive(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('archive', $signatureContract);

        $request->validate(['reason' => ['required', 'string', 'max:255']], [
            'reason.required' => 'Informe o motivo para arquivar.',
        ]);

        try {
            $this->contracts->archive($signatureContract, $request->input('reason'), $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.show', $signatureContract)
            ->with('success', 'Contrato arquivado. Ele fica na aba Arquivados da lista.');
    }

    public function unarchive(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('archive', $signatureContract);

        try {
            $this->contracts->unarchive($signatureContract, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.show', $signatureContract)->with('success', 'Contrato desarquivado.');
    }

    public function addendum(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('addendum', $signatureContract);

        try {
            $aditivo = $this->contracts->createAddendum($signatureContract, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.edit', ['signatureContract' => $aditivo, 'passo' => 2])
            ->with('success', 'Aditivo criado com as partes e as variáveis do contrato e quem assina pela contratada. '
                . 'Escreva as cláusulas do aditivo e escolha de novo as testemunhas e o fiador, se houver.');
    }

    public function generateDocument(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('manage', $signatureContract);

        try {
            $resultado = $this->contracts->generateDocument($signatureContract, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        $redirect = redirect()->route('contracts.show', $signatureContract);

        if (!$resultado['document']) {
            return $redirect->with('warning', implode(' ', $resultado['warnings']));
        }

        $redirect->with('success', 'Documento de assinatura gerado em rascunho.');

        return $resultado['warnings'] !== [] ? $redirect->with('warning', implode(' ', $resultado['warnings'])) : $redirect;
    }

    /** O contrato em Word, para mandar ao fornecedor revisar. */
    public function docx(SignatureContract $signatureContract, ContractDocxExporter $exporter)
    {
        $this->authorize('view', $signatureContract);

        $nome = Str::slug(($signatureContract->number ?: 'contrato-' . $signatureContract->id) . ' ' . ($signatureContract->counterpartyName() ?? $signatureContract->title))
            . '.docx';

        return response($exporter->export($signatureContract), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="' . $nome . '"',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    public function saveModel(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('view', $signatureContract);
        $this->authorize('manageLibrary', SignatureContract::class);

        $dados = $request->validate([
            'replace_id' => ['nullable', 'integer'],
            'name' => ['required_without:replace_id', 'nullable', 'string', 'max:150'],
        ], ['name.required_without' => 'Dê um nome ao modelo novo, ou escolha qual modelo substituir.']);

        $doSetor = SignatureContractModel::where('sector_id', $signatureContract->sector_id);

        // Substituir (11/12/2026): só um modelo do mesmo setor do contrato.
        if (!empty($dados['replace_id'])) {
            $modelo = (clone $doSetor)->find((int) $dados['replace_id']);
            abort_unless($modelo, 404);

            $this->contracts->replaceModelFrom($modelo, $signatureContract, $dados['name'] ?? null, $request->user()->name);

            return back()->with('success', 'Modelo "' . $modelo->name . '" substituído pelo texto deste contrato. Quem assina e a vigência do modelo continuam; os contratos já feitos com ele não mudam.');
        }

        // Nome repetido no setor não cria um segundo modelo igual: pede para escolher.
        $nome = trim($dados['name']);
        $igual = (clone $doSetor)->get(['id', 'name'])
            ->first(fn(SignatureContractModel $m) => ContractEditorOptions::titleKey($m->name) === ContractEditorOptions::titleKey($nome));

        if ($igual) {
            return back()->withInput()->with('warning', 'O setor já tem o modelo "' . $igual->name . '". Para trocar o texto dele, escolha "Substituir" no cartão Salvar como modelo; para ter os dois, dê outro nome.');
        }

        $this->contracts->saveAsModel($signatureContract, $nome, $request->user()->id, $request->user()->name);

        return back()->with('success', 'Modelo "' . $nome . '" salvo para o setor ' . ($signatureContract->sector_name ?? '') . '.');
    }

    public function resolveComment(Request $request, SignatureContract $signatureContract, SignatureContractComment $signatureContractComment)
    {
        $this->authorize('manage', $signatureContract);

        abort_unless($signatureContractComment->signature_contract_id === $signatureContract->id, 404);

        $this->contracts->resolveComment(
            $signatureContractComment,
            $request->boolean('resolved', true),
            $request->user()->id,
            $request->user()->name,
        );

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    public function storeAttachment(Request $request, SignatureContract $signatureContract)
    {
        $this->authorize('manage', $signatureContract);

        $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'file' => ['required', 'file', 'max:' . (int) config('signature.contracts.attachments_max_kb', 10240)],
        ], ['label.required' => 'Diga o que é o anexo (ex.: Anexo I — Proposta nº 3653498).']);

        try {
            $this->contracts->addAttachment($signatureContract, $request->file('file'), $request->input('label'), $request->user()->id, $request->user()->name, $request->boolean('with_initials'));
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', 'Anexo incluído. Ele entra no documento de assinatura, depois do texto do contrato.');
    }

    /** O visto de página do anexo (16/12/2026): liga ou desliga. */
    public function updateAttachment(Request $request, SignatureContract $signatureContract, SignatureContractAttachment $signatureContractAttachment)
    {
        $this->authorize('manage', $signatureContract);

        abort_unless($signatureContractAttachment->signature_contract_id === $signatureContract->id, 404);

        try {
            $this->contracts->setAttachmentInitials($signatureContractAttachment, $request->boolean('with_initials'), $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', $request->boolean('with_initials')
            ? 'As páginas do anexo vão receber o visto.'
            : 'As páginas do anexo vão sem visto.');
    }

    public function showAttachment(SignatureContract $signatureContract, SignatureContractAttachment $signatureContractAttachment)
    {
        $this->authorize('view', $signatureContract);

        abort_unless($signatureContractAttachment->signature_contract_id === $signatureContract->id, 404);

        $disk = Storage::disk(config('signature.disk'));

        abort_unless($disk->exists($signatureContractAttachment->path), 404);

        return $disk->response($signatureContractAttachment->path, $signatureContractAttachment->original_name, [
            'Content-Type' => $signatureContractAttachment->mime,
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    public function destroyAttachment(Request $request, SignatureContract $signatureContract, SignatureContractAttachment $signatureContractAttachment)
    {
        $this->authorize('manage', $signatureContract);

        abort_unless($signatureContractAttachment->signature_contract_id === $signatureContract->id, 404);

        try {
            $this->contracts->removeAttachment($signatureContractAttachment, $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', 'Anexo removido.');
    }

    /** Contratadas e fiadores já usados, para preencher a parte (busca por nome ou documento). */
    public function parties(Request $request)
    {
        $this->authorize('create', SignatureContract::class);

        $termo = trim((string) $request->query('q', ''));

        if (mb_strlen($termo) < 2) {
            return response()->json([]);
        }

        // Prestador inativado (Contratos → Prestadores) não aparece (05/11/2026).
        return response()->json(
            SignatureContractParty::query()
                ->active()
                ->search($termo)
                ->orderBy('name')
                ->limit(10)
                ->get()
                ->map(fn(SignatureContractParty $p) => $p->toPartyArray()),
        );
    }

    /**
     * O cartão da revisão automática, para a tela do contrato e o editor. Quem
     * vê o contrato vê a revisão; só some sem a chave configurada.
     *
     * @return array<string, mixed>
     */
    private function aiReviewData(Request $request, SignatureContract $contrato): array
    {
        $revisor = app(ContractAiReviewer::class);
        $disponivel = $revisor->isAvailable();
        $revisao = $disponivel ? $contrato->aiReviews()->first() : null;

        return [
            'aiEnabled' => $disponivel,
            'aiReview' => $revisao,
            'aiReviewCurrent' => $revisao ? $revisor->isCurrent($revisao, $contrato) : false,
            // Os trechos com valores, CPF, documentos ou endereço: ficam de fora, a menos que a pessoa marque.
            'aiSensitive' => $disponivel && $request->user()->can('aiReview', $contrato) ? $revisor->sensitiveSections($contrato) : [],
        ];
    }

    /**
     * Os contratos que aguardam a assinatura do usuário como presidente — o
     * que ele vê na lista sem ser do setor nem da Gerência (05/11/2026).
     *
     * @return array<int, int>
     */
    private function awaitingPresident(User $user): array
    {
        $presidente = app(ContractClub::class)->president();

        if (!$presidente || (int) $presidente['user_id'] !== (int) $user->id) {
            return [];
        }

        return SignatureContract::query()
            ->where('status', SignatureContract::STATUS_APPROVED)
            ->whereHas('document', fn($d) => $d
                ->whereIn('status', [SignatureDocument::STATUS_DRAFT, SignatureDocument::STATUS_AWAITING_SIGNATURE])
                ->whereHas('signers', fn($s) => $s->where('user_id', $user->id)->where('status', SignatureSigner::STATUS_PENDING)))
            ->pluck('id')
            ->all();
    }

    /**
     * Tudo o que o editor em tela cheia precisa (10/12/2026): o conteúdo, a
     * moldura do documento (cabeçalho, qualificação, fecho), o valor de cada
     * variável, os problemas, as observações abertas, os diretores para quem
     * assina e, se o contrato nasceu de um Word, a importação.
     *
     * @return array<string, mixed>
     */
    private function editorData(Request $request, SignatureContract $contrato, array $conteudo): array
    {
        $user = $request->user();
        $conteudoComContexto = $this->contracts->withAddendumContext($contrato, $conteudo);
        $contrato->load(['comments', 'import']);
        $comentarios = $contrato->comments->whereNull('resolved_at')->values();
        $importacao = $contrato->import;
        $revisando = $contrato->status === SignatureContract::STATUS_IN_REVIEW;

        $config = [
            'csrf' => csrf_token(),
            // O mesmo editor abre o modelo do setor (11/12/2026): 'contract' ou 'model'.
            'mode' => 'contract',
            'contract' => [
                'id' => $contrato->id,
                'number' => $contrato->number,
                'title' => $contrato->title,
                'status' => $contrato->status,
                'statusLabel' => $contrato->statusLabel(),
                'sector' => $contrato->sector_name,
                'sectorId' => $contrato->sector_id,
                'addendumOf' => $contrato->isAddendum() ? $contrato->parent?->number : null,
                'reviewing' => $revisando,
                'canSubmit' => !$revisando && $user->can('submit', $contrato),
                'canLibrary' => $user->can('manageLibrary', SignatureContract::class),
                'savedAt' => $contrato->content_saved_at?->format('H:i'),
                'savedBy' => $contrato->content_saved_by_name,
            ],
            'content' => $conteudo,
            'revision' => (int) $contrato->content_revision,
            'frame' => $this->renderer->editorFrame($conteudoComContexto, $contrato->number),
            'problems' => $this->renderer->problems($conteudoComContexto),
            'tokens' => $this->renderer->availableTokens($conteudoComContexto),
            'usage' => (object) $this->renderer->variableUsage($conteudoComContexto)['usage'],
            // A janela "Salvar na biblioteca" (11/12/2026): setores, setor marcado e categorias.
            'library' => app(ContractEditorOptions::class)->library($user, $contrato->sector_id),
            'comments' => $comentarios->map(fn(SignatureContractComment $c) => [
                'id' => $c->id,
                'clause' => $c->clause_uid,
                'author' => $c->author_name,
                'body' => $c->body,
                'url' => route('contracts.comments.resolve', [$contrato, $c]),
            ])->values(),
            'import' => $importacao ? [
                'name' => $importacao->original_name,
                'mode' => $importacao->mode,
                'report' => $importacao->report ?? [],
                'paragraphs' => collect($importacao->paragraphs ?? [])->map(fn($p) => ['i' => $p['i'], 'html' => $p['html'], 'num' => $p['num'] ?? ''])->values(),
                'original' => $importacao->path ? route('contracts.import.original', $importacao) : null,
                'open' => $request->boolean('importacao'),
            ] : null,
            'urls' => [
                'autosave' => route('contracts.autosave', $contrato),
                'preview' => route('contracts.preview', $contrato),
                'library' => route('contracts.library', $contrato),
                'parties' => route('contracts.parties'),
                'show' => route('contracts.show', $contrato),
                'index' => route('contracts.index'),
                'docx' => route('contracts.docx', $contrato),
                'update' => route('contracts.update', $contrato),
                'classic' => route('contracts.edit', ['signatureContract' => $contrato, 'classico' => 1]),
                'create' => route('contracts.create'),
            ],
        ];

        // Tipos de variável, CNPJs, diretores, papéis e texto-base: os mesmos do editor de modelos.
        $config += app(ContractEditorOptions::class)->shared();

        return $this->aiReviewData($request, $contrato) + [
            'contract' => $contrato,
            'editorConfig' => $config,
            'flash' => session('success') ?? session('warning') ?? session('error'),
            'flashKind' => session('error') ? 'error' : (session('warning') ? 'warning' : 'success'),
            'contractProblems' => session('contractProblems'),
        ];
    }

    /** O que o formulário do editor manda, como entrada do ContractContent. */
    private function contentInput(Request $request): array
    {
        // Editor em tela cheia (10/12/2026): o envio por formulário (enviar à Gerência,
        // salvar e analisar) leva o conteúdo inteiro num campo só, em JSON.
        if ($request->filled('content_json')) {
            $json = json_decode((string) $request->input('content_json'), true);

            return is_array($json)
                ? array_intersect_key($json, array_flip(['title', 'establishment', 'club_role', 'contractor_term', 'qualification', 'parties', 'variables', 'considerations', 'clauses', 'signers', 'validity']))
                : [];
        }

        // `validity` (05/11/2026): prazo em meses a partir da assinatura ou data de término.
        return $request->only(['title', 'establishment', 'club_role', 'contractor_term', 'qualification', 'parties', 'variables', 'considerations', 'clauses', 'signers', 'validity']);
    }

    private function refused(ContractException $e, SignatureContract $contract)
    {
        return redirect()->route($contract->isEditableBySector() && request()->user()->can('update', $contract)
            ? 'contracts.edit'
            : 'contracts.show', $contract)
            ->with('warning', $e->getMessage())
            ->with('contractProblems', $e->problems);
    }

    /** Os setores do usuário, onde ele pode criar contrato. */
    private function sectorsOf(Request $request)
    {
        $ids = $request->user()->sectorIds();

        return $ids === [] ? collect() : Sector::whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }
}
