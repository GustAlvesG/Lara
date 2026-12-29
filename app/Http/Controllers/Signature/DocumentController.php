<?php

namespace App\Http\Controllers\Signature;

use App\Exceptions\SignatureDocumentLockedException;
use App\Http\Controllers\Controller;
use App\Exceptions\UnreadablePdfException;
use App\Http\Requests\StoreSignatureDocumentRequest;
use App\Http\Requests\StoreUploadedSignatureDocumentRequest;
use App\Models\Member;
use App\Models\SignatureDocument;
use App\Models\SignatureTemplate;
use App\Services\Signature\Directors\DirectorAreaService;
use App\Services\Signature\SignatureDocumentService;
use App\Services\Signature\SignatureMemberDirectory;
use App\Services\Signature\SignatureSectors;
use App\Support\Cpf;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A tela do ATENDENTE: prepara o documento, confere com a pessoa na frente,
 * congela e acompanha a assinatura.
 *
 * O congelamento é a fronteira. Antes dele o documento é rascunho e muda à
 * vontade; depois, nem o texto nem os dados mudam, e o PDF que o tablet exibe
 * é o mesmo arquivo cujo hash ficou gravado.
 */
class DocumentController extends Controller
{
    // O Controller base deste projeto é vazio; quem usa `authorize()` aplica a
    // trait, como em Cotacao\MapaController.
    use AuthorizesRequests;

    public function __construct(
        private SignatureDocumentService $documents,
        private SignatureSectors $sectors,
    ) {
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', SignatureDocument::class);

        return $this->listing($request, false);
    }

    /**
     * Aba Assinaturas do módulo Contratos (04/11/2026): a mesma lista, só com
     * os documentos gerados dos contratos que a pessoa enxerga (setor dela, ou
     * todos para a Gerência), sem "Novo documento" e sem o filtro de modelo.
     */
    public function contractIndex(Request $request)
    {
        $this->authorize('viewContractSignatures', SignatureDocument::class);

        return $this->listing($request, true);
    }

    private function listing(Request $request, bool $contratos)
    {
        $status = $request->query('status');
        $busca = trim((string) $request->query('q', ''));
        // Modelo: a raiz (todas as versões dele) ou "avulso" (PDF enviado pronto).
        $modelo = $contratos ? '' : (string) $request->query('modelo', '');
        $user = $request->user();
        $de = $this->queryDate($request, 'de');
        $ate = $this->queryDate($request, 'ate');
        $meus = $request->boolean('meus');
        // Arquivados saem da lista padrão; o filtro mostra só eles.
        $arquivados = $request->boolean('arquivados');
        // Setor (29/12/2026): o recorte é do visibleTo; o filtro só aparece a
        // quem alcança mais de um. "sem" = os sem setor, só no acesso total.
        $setores = $contratos ? collect() : $this->sectors->choices($user);
        $setor = $setores->count() > 1 ? (string) $request->query('setor', '') : '';

        $documentos = SignatureDocument::with(['template', 'signers', 'minorAuthorization', 'contract'])
            ->hidden($arquivados)
            ->search($busca)
            // O modelo do contrato também é de uso único, mas não é PDF enviado pronto.
            // Cada documento num módulo só (14/12/2026): o de contrato, só na
            // aba Assinaturas de Contratos; os demais, só em Assinaturas.
            ->when(
                $contratos,
                fn($query) => $query->contractsVisibleTo($user->sectorIds(), $user->isManagementMember()),
                fn($query) => $query->outsideContracts()->visibleTo($user),
            )
            ->when($setor === 'sem', fn($query) => $query->whereNull('sector_id'))
            ->when(ctype_digit($setor), fn($query) => $query->where('sector_id', (int) $setor))
            ->when($modelo === 'avulso', fn($query) => $query->whereHas('template', fn($t) => $t->where('single_use', true)))
            ->when(ctype_digit($modelo), fn($query) => $query->whereHas('template', fn($t) => $t->where('root_id', (int) $modelo)))
            ->when($de, fn($query) => $query->where('created_at', '>=', $de->startOfDay()))
            ->when($ate, fn($query) => $query->where('created_at', '<=', $ate->endOfDay()))
            ->when($meus, fn($query) => $query->where('created_by', $user->id))
            // "Aguardando diretoria": aguardando assinatura, com diretor pendente
            // e já sem ninguém de fora da diretoria por assinar — antes disso o
            // documento ainda não chegou à diretoria.
            ->when($status === 'diretoria', fn($query) => $query
                ->where('status', SignatureDocument::STATUS_AWAITING_SIGNATURE)
                ->whereHas('signers', fn($s) => $s
                    ->whereNotNull('director_area_id')
                    ->where('status', \App\Models\SignatureSigner::STATUS_PENDING))
                ->releasedToDirectors())
            // "Finalizado" e "Assinado*" são o mesmo status no banco: quem separa é a revisão.
            ->when($status === SignatureDocument::FILTER_AWAITING_REVIEW, fn($query) => $query->awaitingReview())
            ->when($status === SignatureDocument::STATUS_FINALIZED, fn($query) => $query->reviewSettled())
            ->when(
                $status && !in_array($status, ['diretoria', SignatureDocument::FILTER_AWAITING_REVIEW, SignatureDocument::STATUS_FINALIZED], true),
                fn($query) => $query->where('status', $status),
            )
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        // Um item por modelo (a versão mais nova dá o nome), ativos e inativos:
        // documento antigo também se procura pelo modelo que saiu de uso. Só os
        // do setor da pessoa e os que geraram documento que ela alcança.
        $modelos = $contratos ? collect() : SignatureTemplate::whereIn('id', fn($q) => $q->selectRaw('MAX(id)')
            ->from('signature_templates')
            ->groupBy('root_id'))
            ->where('single_use', false)
            ->when(!$this->sectors->seesAll($user), fn($q) => $q->where(fn($q) => $q
                ->where(fn($u) => $u->usableBy($user))
                ->orWhereIn('root_id', SignatureTemplate::whereHas('documents', fn($d) => $d->visibleTo($user))->select('root_id'))))
            ->orderBy('name')
            ->get(['id', 'root_id', 'name', 'active']);

        return view('signature.documents.index', [
            'documents' => $documentos,
            'status' => $status,
            'busca' => $busca,
            'modelos' => $modelos,
            'modelo' => $modelo,
            'setores' => $setores,
            'setor' => $setor,
            'semSetor' => $this->sectors->seesAll($user),
            'de' => $de?->toDateString(),
            'ate' => $ate?->toDateString(),
            'meus' => $meus,
            'arquivados' => $arquivados,
            'contractsTab' => $contratos,
        ]);
    }

    /** Data do filtro (AAAA-MM-DD do campo de data); inválida = sem filtro. */
    private function queryDate(Request $request, string $key): ?Carbon
    {
        $valor = (string) $request->query($key, '');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        try {
            $data = Carbon::createFromFormat('!Y-m-d', $valor);
        } catch (\Throwable) {
            return null;
        }

        // "2026-13-45" não lança: vira outra data. Só vale a que volta igual.
        return $data->format('Y-m-d') === $valor ? $data : null;
    }

    public function create(Request $request)
    {
        $this->authorize('create', SignatureDocument::class);

        $modelos = SignatureTemplate::where('active', true)->usableBy($request->user())->orderBy('name')->get();

        $escolhido = $request->filled('template')
            ? $modelos->firstWhere('id', (int) $request->query('template'))
            : null;

        return view('signature.documents.create', [
            'templates' => $modelos,
            // Com modelo vinculado, o formulário já traz os campos, as partes
            // e os anexos dos exigidos (o composto).
            'template' => $escolhido?->composed(),
            'diretoria' => $escolhido ? $this->directorOptions() : [],
            'setores' => $escolhido ? $this->sectors->documentChoices($request->user(), $escolhido) : collect(),
        ]);
    }

    public function store(StoreSignatureDocumentRequest $request)
    {
        $this->authorize('create', SignatureDocument::class);

        $dados = $request->validated();

        $modelo = SignatureTemplate::findOrFail($dados['signature_template_id']);

        $documento = $this->documents->create(
            $modelo,
            [
                'sector_id' => $request->sector()?->id,
                'sector_name' => $request->sector()?->name,
                'title' => $dados['title'] ?? null,
                'data' => $request->fieldData(),
                'signer_field_keys' => $request->signerFieldKeys(),
                'attachment_requirements' => $request->attachmentRequirements(),
            ],
            $dados['signers'],
            auth()->id(),
            auth()->user()?->name,
        );

        return redirect(\App\Support\DocumentRoutes::route('show', $documento))
            ->with('success', 'Documento criado. Confira o texto com a pessoa antes de congelar.');
    }

    /**
     * Formulário de envio de um documento PRONTO, em PDF.
     *
     * O modelo vazio é só para o formulário de signatários, que é o mesmo do
     * documento de modelo: sem campos e sem partes, ele pede título, local e
     * quem assina.
     */
    public function createUpload(Request $request)
    {
        $this->authorize('create', SignatureDocument::class);

        return view('signature.documents.upload', [
            'template' => new SignatureTemplate(['name' => '']),
            'diretoria' => $this->directorOptions(),
            'setores' => $this->sectors->choices($request->user()),
        ]);
    }

    public function storeUpload(StoreUploadedSignatureDocumentRequest $request)
    {
        $this->authorize('create', SignatureDocument::class);

        $dados = $request->validated();

        try {
            $documento = $this->documents->createFromUpload(
                (string) file_get_contents($request->file('file')->getRealPath()),
                [
                    'sector_id' => $request->sector()?->id,
                    'sector_name' => $request->sector()?->name,
                    'title' => $dados['title'],
                    'attachment_requirements' => $request->attachmentRequirements(),
                ],
                [
                    'identity_check' => $dados['identity_check'],
                    'requires_photo' => $dados['requires_photo'] ?? false,
                    'requires_initials' => $dados['requires_initials'] ?? false,
                ],
                $dados['signers'],
                auth()->id(),
                auth()->user()?->name,
            );
        } catch (UnreadablePdfException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }

        return redirect(\App\Support\DocumentRoutes::route('show', $documento))
            ->with('success', 'Documento enviado. Marque o lugar de cada assinatura e confira antes de congelar.');
    }

    /**
     * Grava onde cada pessoa assina no PDF enviado.
     */
    public function positions(Request $request, SignatureDocument $signatureDocument)
    {
        $this->authorize('update', $signatureDocument);

        abort_unless($signatureDocument->isUploaded(), 404);

        $dados = $request->validate([
            'positions' => ['present', 'array', 'max:10'],
            'positions.*' => ['nullable', 'array'],
            'positions.*.page' => ['required_with:positions.*', 'integer', 'min:1', 'max:2000'],
            'positions.*.x' => ['required_with:positions.*', 'numeric', 'between:0,1'],
            'positions.*.y' => ['required_with:positions.*', 'numeric', 'between:0,1'],
        ]);

        try {
            $this->documents->setSignaturePositions($signatureDocument, $dados['positions']);
        } catch (SignatureDocumentLockedException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }

        return response()->json(['ok' => true]);
    }

    public function show(Request $request, SignatureDocument $signatureDocument)
    {
        $this->authorize('view', $signatureDocument);

        $signatureDocument->load(['template', 'signers.requests', 'signers.evidence', 'signers.govbrCheck', 'signers.govbrInvites', 'govbrChecks', 'attachments', 'reviews']);

        $aba = in_array($request->query('aba'), ['govbr', 'revisao'], true) ? $request->query('aba') : 'documento';

        // Revisão: só de documento concluído. O motivo de não poder revisar
        // vai à tela — o prazo e "você acompanhou" são regra, não 403.
        $podeRevisar = $request->user()->can('review', $signatureDocument);

        return view('signature.documents.show', [
            'document' => $signatureDocument,
            'events' => $signatureDocument->auditEvents()->get(),
            // A aba vem pelo endereço: o envio do PDF do gov.br e a revisão
            // voltam direto para a aba deles, com o resultado na tela.
            'aba' => $aba === 'revisao' && $signatureDocument->status !== SignatureDocument::STATUS_FINALIZED ? 'documento' : $aba,
            'podeRevisar' => $podeRevisar,
            'setoresParaTrocar' => $request->user()->can('changeSector', $signatureDocument)
                ? $this->sectors->choices($request->user())
                : collect(),
            'bloqueioRevisao' => $podeRevisar
                ? app(\App\Services\Signature\SignatureReviewService::class)->blockReason(
                    $signatureDocument,
                    $request->user()->id,
                    $request->user()->can(\App\Authorization\Permissions::ASSINATURA_REVISAR_COORDENACAO),
                )
                : null,
        ]);
    }

    public function edit(SignatureDocument $signatureDocument)
    {
        $this->authorize('update', $signatureDocument);

        $signatureDocument->load(['template', 'signers']);

        return view('signature.documents.edit', [
            'document' => $signatureDocument,
            'template' => $signatureDocument->effectiveTemplate(),
            'diretoria' => $this->directorOptions(),
        ]);
    }

    /**
     * Os diretores que o atendente pode escolher, por área (Assinatura
     * Diretoria). Vazio quando não há área com titular ou substituto — e aí o
     * formulário nem mostra a escolha.
     *
     * @return array<int, array<string, mixed>>
     */
    private function directorOptions(): array
    {
        return app(DirectorAreaService::class)->options();
    }

    public function update(StoreSignatureDocumentRequest $request, SignatureDocument $signatureDocument)
    {
        $this->authorize('update', $signatureDocument);

        $dados = $request->validated();

        try {
            $this->documents->update(
                $signatureDocument,
                [
                    'title' => $dados['title'] ?? null,
                    'data' => $request->fieldData(),
                    'signer_field_keys' => $request->signerFieldKeys(),
                    'attachment_requirements' => $request->attachmentRequirements(),
                ],
                $dados['signers'],
            );
        } catch (SignatureDocumentLockedException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return redirect(\App\Support\DocumentRoutes::route('show', $signatureDocument))
            ->with('success', 'Documento atualizado.');
    }

    /** Passa o documento a outro setor: só o acesso total (29/12/2026). */
    public function changeSector(Request $request, SignatureDocument $signatureDocument)
    {
        $this->authorize('changeSector', $signatureDocument);

        $setor = $this->sectors->pick($this->sectors->choices($request->user()), $request->input('sector_id'));

        if (!$setor) {
            return back()->withErrors(['sector_id' => 'Escolha o setor do documento.']);
        }

        $this->documents->changeSector($signatureDocument, $setor, auth()->id(), auth()->user()?->name);

        return redirect()->route('signature-documents.show', $signatureDocument)
            ->with('success', 'O documento agora é do setor ' . $setor->name . '.');
    }

    /**
     * Congela: gera o PDF, grava o hash e libera para o tablet.
     *
     * É irreversível de propósito. A partir daqui, corrigir alguma coisa é
     * cancelar e emitir outro documento — que é o que um papel assinado também
     * exigiria.
     */
    public function freeze(SignatureDocument $signatureDocument)
    {
        $this->authorize('release', $signatureDocument);

        try {
            $this->documents->freeze($signatureDocument, auth()->id());
        } catch (SignatureDocumentLockedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect(\App\Support\DocumentRoutes::route('show', $signatureDocument))
            ->with('success', 'Documento congelado. Agora é possível liberar a assinatura no tablet.');
    }

    public function cancel(Request $request, SignatureDocument $signatureDocument)
    {
        $this->authorize('cancel', $signatureDocument);

        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $this->documents->cancel($signatureDocument, $request->input('reason'), auth()->id());
        } catch (SignatureDocumentLockedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect(\App\Support\DocumentRoutes::route('show', $signatureDocument))
            ->with('success', 'Documento cancelado. Qualquer sessão aberta no tablet foi encerrada.');
    }

    /**
     * Arquivar: tira o documento da lista padrão. Só exibição — não muda o
     * status nem cancela nada; documento aguardando assinatura continua
     * assinável. Por isso não passa pela máquina de estados nem pela trilha.
     */
    public function hide(SignatureDocument $signatureDocument)
    {
        $this->authorize('hide', $signatureDocument);

        if (!$signatureDocument->isHidden()) {
            $signatureDocument->forceFill([
                'hidden_at' => now(),
                'hidden_by' => auth()->id(),
                'hidden_by_name' => auth()->user()?->name,
            ])->save();
        }

        return redirect(\App\Support\DocumentRoutes::route('index'))
            ->with('success', "Documento \"{$signatureDocument->title}\" arquivado. Ele continua no filtro \"Arquivados\".");
    }

    /** Desarquivar: o documento volta à lista padrão. */
    public function unhide(SignatureDocument $signatureDocument)
    {
        $this->authorize('hide', $signatureDocument);

        $signatureDocument->forceFill([
            'hidden_at' => null,
            'hidden_by' => null,
            'hidden_by_name' => null,
        ])->save();

        return redirect(\App\Support\DocumentRoutes::route('show', $signatureDocument))
            ->with('success', 'Documento desarquivado: voltou à lista.');
    }

    /**
     * Entrega o PDF por ROTA, e nunca por URL de disco.
     *
     * Dois motivos, os mesmos do trait que serve as assinaturas dos contratos
     * de freelancer: é prova documental ligada ao CPF de uma pessoa e não deve
     * ficar adivinhável por URL; e este projeto não tem o link
     * `public/storage`, então uma URL de disco simplesmente não funcionaria.
     */
    public function pdf(Request $request, SignatureDocument $signatureDocument)
    {
        $this->authorize('download', $signatureDocument);

        $versao = $request->query('versao');

        // `atual` (15/12/2026): o documento na etapa em que está, com o visto
        // da Gerência e as assinaturas até agora. Concluído, é a via final.
        if ($versao === 'atual') {
            if (!$signatureDocument->final_path) {
                return $this->currentPdf($signatureDocument);
            }

            $versao = 'final';
        }

        $final = $versao === 'final';

        // `enviado` é o PDF como o atendente o mandou, antes de qualquer
        // carimbo — é o que a tela de marcar o lugar das assinaturas mostra.
        // `relatorio` é o relatório de validação do gov.br, à parte do final.
        $caminho = match ($versao) {
            'final' => $signatureDocument->final_path,
            'enviado' => $signatureDocument->source_path,
            'relatorio' => $signatureDocument->report_path,
            default => $signatureDocument->original_path,
        };

        abort_if(!$caminho, 404, 'Este documento ainda não tem PDF ' . ($final ? 'final' : 'original') . '.');

        $disk = Storage::disk(config('signature.disk'));

        abort_if(!$disk->exists($caminho), 404);

        return $disk->response($caminho, null, [
            'Content-Type' => 'application/pdf',
            // Documento pessoal: nunca em cache compartilhado.
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    /** O PDF montado na hora com as assinaturas até agora; nada é gravado. */
    private function currentPdf(SignatureDocument $document)
    {
        try {
            $bytes = app(\App\Services\Signature\SignatureDocumentRenderer::class)->currentPdf($document);
        } catch (\Throwable $e) {
            report($e);
            abort(500, 'Não foi possível montar o documento com as assinaturas. Tente de novo; o "PDF original" continua disponível.');
        }

        abort_if($bytes === null, 404, 'Este documento ainda não foi congelado: não há PDF.');

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="documento-' . $document->id . '-atual.pdf"',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    /**
     * Busca de associado para preencher o signatário.
     *
     * Aceita CPF (com ou sem máscara), título e nome. O CPF é comparado por
     * DÍGITOS dos dois lados: nos cadastros deste sistema o mesmo documento
     * aparece com e sem pontuação, e comparar texto cru já deixou passar gente
     * que estava cadastrada.
     *
     * A tabela local só tem quem se cadastrou no aplicativo. Por isso, quando
     * o termo tem cara de título, a família inteira — titular e dependentes —
     * vem do MultiClubes e entra na frente; quem dela também está na tabela
     * local aparece uma vez só, com o `id` local.
     */
    public function laraUsers(Request $request, \App\Services\Signature\LaraUserSignerService $users)
    {
        // Quem cria documento escolhe o signatário; quem mantém modelos põe o
        // usuário na parte. CPF só mascarado; cada opção diz se pode ser escolhida.
        abort_unless(
            $request->user()->can('create', SignatureDocument::class)
                || $request->user()->can(\App\Authorization\Permissions::ASSINATURA_MODELOS),
            403,
        );

        return response()->json($users->search((string) $request->query('q', '')));
    }

    public function members(Request $request, SignatureMemberDirectory $directory)
    {
        $this->authorize('create', SignatureDocument::class);

        $termo = trim((string) $request->query('q', ''));

        if (mb_strlen($termo) < 3) {
            return response()->json([]);
        }

        $digitos = Cpf::digits($termo);

        $associados = Member::query()
            ->where(function ($query) use ($termo, $digitos) {
                $query->where('Name', 'like', '%' . $termo . '%')
                    ->orWhere('title', $termo);

                if (strlen($digitos) >= 11) {
                    $query->orWhereRaw(
                        "REPLACE(REPLACE(REPLACE(cpf, '.', ''), '-', ''), ' ', '') = ?",
                        [$digitos],
                    );
                }
            })
            ->orderBy('Name')
            ->limit(10)
            ->get(['Id', 'Name', 'cpf', 'title', 'Email', 'telephone']);

        $locais = $associados->map(fn(Member $member) => [
            'id' => $member->Id,
            'name' => $member->Name,
            // Só dígitos para o formulário; a tela mostra mascarado.
            'cpf' => Cpf::digits($member->cpf),
            'cpf_masked' => Cpf::mask($member->cpf),
            'title' => $member->title,
            'email' => $member->Email,
            'phone' => $member->telephone,
            // Titular ou dependente: a tabela local não sabe dizer.
            'kind' => null,
        ]);

        $familia = collect($directory->looksLikeTitle($termo) ? $directory->byTitle($termo) : []);

        if ($familia->isEmpty()) {
            return response()->json($locais->values());
        }

        $locaisPorCpf = $locais->filter(fn(array $local) => $local['cpf'] !== '')->keyBy('cpf');

        $daFamilia = $familia->map(function (array $pessoa) use ($locaisPorCpf) {
            $local = $pessoa['cpf'] !== '' ? $locaisPorCpf->get($pessoa['cpf']) : null;

            return [
                'id' => $local['id'] ?? null,
                'name' => $pessoa['name'],
                'cpf' => $pessoa['cpf'],
                // Dependente menor muitas vezes não tem CPF no cadastro.
                'cpf_masked' => $pessoa['cpf'] !== '' ? Cpf::mask($pessoa['cpf']) : 'sem CPF no cadastro',
                'title' => $pessoa['title'],
                // O contato que a pessoa pôs no aplicativo é mais recente que o do cadastro do clube.
                'email' => ($local['email'] ?? null) ?: $pessoa['email'],
                'phone' => ($local['phone'] ?? null) ?: $pessoa['phone'],
                'kind' => $pessoa['titular'] ? 'titular' : 'dependente',
            ];
        });

        $cpfsDaFamilia = $daFamilia->pluck('cpf')->filter()->all();

        return response()->json(
            $daFamilia
                ->concat($locais->reject(fn(array $local) => in_array($local['cpf'], $cpfsDaFamilia, true)))
                ->values(),
        );
    }
}
