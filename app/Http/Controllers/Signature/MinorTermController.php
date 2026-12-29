<?php

namespace App\Http\Controllers\Signature;

use App\Authorization\Permissions as P;
use App\Http\Controllers\Controller;
use App\Models\SignatureKioskDevice;
use App\Models\SignatureMinorAuthorization;
use App\Models\SignatureMinorTerm;
use App\Models\SignatureTemplate;
use App\Services\Signature\MinorTerms\KioskDeviceService;
use App\Services\Signature\MinorTerms\MinorTermException;
use App\Services\Signature\MinorTerms\MinorTermFields;
use App\Services\Signature\MinorTerms\MinorTermIssuer;
use App\Services\Signature\SignatureQrCode;
use App\Services\Signature\SignatureSectors;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Assinaturas → Termo de Menores, no computador: o termo de cada evento
 * (modelo + vigência), o pareamento do tablet de autoatendimento e o histórico
 * de autorizações — a tela de quem põe a pulseira, para quando a tela verde
 * do tablet já saiu.
 *
 * Cada tela tem a sua permissão (ver routes/web.php); o menu abre para quem
 * tem qualquer uma (Gate `acessar-termo-menores`).
 */
class MinorTermController extends Controller
{
    public function __construct(
        private KioskDeviceService $devices,
        private MinorTermIssuer $issuer,
        private SignatureSectors $sectors,
    ) {
    }

    /** O item do menu: cai na primeira tela que a pessoa alcança. */
    public function index(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        return match (true) {
            $usuario->can(P::ASSINATURA_TERMO_MENORES_HISTORICO) => redirect()->route('minor-terms.history'),
            $usuario->can(P::ASSINATURA_TERMO_MENORES_EMITIR) => redirect()->route('minor-terms.counter'),
            $usuario->can(P::ASSINATURA_TERMO_MENORES_GERENCIAR) => redirect()->route('minor-terms.terms'),
            $usuario->can(P::ASSINATURA_TERMO_MENORES_PAREAR) => redirect()->route('minor-terms.devices'),
            default => redirect()->route('minor-terms.entry-devices'),
        };
    }

    /* ------------------------------------------------------------------
     | Termos (um por evento)
     |------------------------------------------------------------------*/

    public function terms()
    {
        $termos = SignatureMinorTerm::with('template')
            ->withCount(['authorizations as authorized_count' => fn($q) => $q->authorized()])
            ->orderByDesc('starts_on')
            ->paginate(20);

        return view('signature.minor-terms.terms', [
            'terms' => $termos,
            'templates' => $this->templateOptions(),
            'setores' => $this->sectorChoices(),
            'current' => SignatureMinorTerm::current(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $this->validated($request);

        SignatureMinorTerm::create($dados + [
            'created_by' => $request->user()->id,
            'created_by_name' => $request->user()->name,
        ]);

        return redirect()->route('minor-terms.terms')->with('success', 'Termo cadastrado.');
    }

    public function edit(SignatureMinorTerm $signatureMinorTerm)
    {
        return view('signature.minor-terms.edit', [
            'term' => $signatureMinorTerm,
            'templates' => $this->templateOptions($signatureMinorTerm),
            'setores' => $this->sectorChoices($signatureMinorTerm),
        ]);
    }

    public function update(Request $request, SignatureMinorTerm $signatureMinorTerm): RedirectResponse
    {
        $dados = $this->validated($request, $signatureMinorTerm);

        $signatureMinorTerm->update($dados);

        return redirect()->route('minor-terms.terms')->with('success', 'Termo atualizado.');
    }

    /**
     * Nome, modelo e vigência. O modelo precisa servir ao autoatendimento
     * (MinorTermFields::templateProblems) e a vigência não pode cruzar a de
     * outro termo ativo — um vigente por vez é o que dispensa o tablet de
     * perguntar "qual evento".
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validated(Request $request, ?SignatureMinorTerm $term = null): array
    {
        $dados = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'signature_template_id' => ['required', 'integer', 'exists:signature_templates,id'],
            'companion_template_id' => ['nullable', 'integer', 'exists:signature_templates,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'active' => ['nullable', 'boolean'],
            'online_enabled' => ['nullable', 'boolean'],
            'online_opens_on' => ['nullable', 'date', 'before_or_equal:ends_on'],
        ], [
            'ends_on.after_or_equal' => 'O fim da vigência não pode ser antes do início.',
            'online_opens_on.before_or_equal' => 'O link do site precisa abrir até o último dia do evento.',
        ], [
            'name' => 'nome do evento',
            'signature_template_id' => 'modelo',
            'companion_template_id' => 'modelo com acompanhante',
            'starts_on' => 'início da vigência',
            'ends_on' => 'fim da vigência',
            'online_opens_on' => 'abertura do link no site',
        ]);

        $setor = $this->sectors->pick($this->sectorChoices($term), $request->input('sector_id'));

        if (!$setor) {
            throw ValidationException::withMessages(['sector_id' => 'Escolha o setor que cuida dos termos deste evento.']);
        }

        $acompanhante = null;

        if (!empty($dados['companion_template_id'])) {
            $acompanhante = SignatureTemplate::findOrFail($dados['companion_template_id']);

            if ($acompanhante->single_use) {
                throw ValidationException::withMessages(['companion_template_id' => 'Escolha um modelo da lista de Modelos.']);
            }

            $this->ensureTemplateReach($acompanhante, $term, 'companion_template_id');

            $problemas = MinorTermFields::companionTemplateProblems($acompanhante->currentVersion());

            if ($problemas !== []) {
                throw ValidationException::withMessages(['companion_template_id' => $problemas]);
            }
        }

        $online = $request->boolean('online_enabled');

        if ($online && config('signature.remote.site_url', '') === '') {
            throw ValidationException::withMessages([
                'online_enabled' => 'O link do site precisa do endereço do site configurado (SIGNATURE_REMOTE_SITE_URL).',
            ]);
        }

        $modelo = SignatureTemplate::findOrFail($dados['signature_template_id']);

        if ($modelo->single_use) {
            throw ValidationException::withMessages(['signature_template_id' => 'Escolha um modelo da lista de Modelos.']);
        }

        $this->ensureTemplateReach($modelo, $term, 'signature_template_id');

        $problemas = MinorTermFields::templateProblems($modelo->currentVersion());

        if ($problemas !== []) {
            throw ValidationException::withMessages(['signature_template_id' => $problemas]);
        }

        $ativo = $term === null ? true : $request->boolean('active');

        if ($ativo) {
            $cruza = SignatureMinorTerm::overlapping($dados['starts_on'], $dados['ends_on'], $term?->id)->first();

            if ($cruza) {
                throw ValidationException::withMessages([
                    'starts_on' => 'A vigência cruza a do termo "' . $cruza->name . '" (' . $cruza->periodLabel() . '). '
                        . 'Só um termo pode estar disponível por vez.',
                ]);
            }
        }

        return [
            'name' => trim($dados['name']),
            'sector_id' => $setor->id,
            'sector_name' => $setor->name,
            // A raiz das versões: o documento sai sempre da versão vigente.
            'signature_template_id' => $modelo->root_id ?? $modelo->id,
            'companion_template_id' => $acompanhante ? ($acompanhante->root_id ?? $acompanhante->id) : null,
            'starts_on' => $dados['starts_on'],
            'ends_on' => $dados['ends_on'],
            'active' => $ativo,
            'online_enabled' => $online,
            'online_opens_on' => $dados['online_opens_on'] ?? null,
            // O link fixo nasce na primeira vez que o online é ligado e não
            // muda mais: já pode estar impresso em cartaz.
            'online_code' => $term?->online_code ?? ($online ? SignatureMinorTerm::generateOnlineCode() : null),
        ];
    }

    /** @return array<int, int> */
    private function templateRootsOf(?SignatureMinorTerm $term): array
    {
        return array_values(array_filter([$term?->signature_template_id, $term?->companion_template_id]));
    }

    /** @throws ValidationException */
    private function ensureTemplateReach(SignatureTemplate $template, ?SignatureMinorTerm $term, string $field): void
    {
        if (!in_array((int) $template->root_id, $this->templateRootsOf($term), true)
            && !$this->sectors->usesTemplate(auth()->user(), $template)) {
            throw ValidationException::withMessages([$field => 'Este modelo não é do seu setor.']);
        }
    }

    /**
     * Os setores que podem cuidar dos documentos do termo: os da pessoa e, na
     * edição, o que ele já tem.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Sector>
     */
    private function sectorChoices(?SignatureMinorTerm $term = null)
    {
        $opcoes = $this->sectors->choices(auth()->user());

        if ($term?->sector_id && !$opcoes->contains('id', $term->sector_id)
            && $atual = \App\Models\Sector::find($term->sector_id, ['id', 'name'])) {
            $opcoes = $opcoes->push($atual);
        }

        return $opcoes;
    }

    /**
     * Os modelos que o cadastro oferece: a versão vigente de cada um, com o
     * que impede o uso no autoatendimento (vazio = serve).
     *
     * @return \Illuminate\Support\Collection<int, array{template: SignatureTemplate, problems: array<int, string>}>
     */
    private function templateOptions(?SignatureMinorTerm $term = null)
    {
        return SignatureTemplate::where('active', true)
            ->where('single_use', false)
            // Os do setor da pessoa e os que o termo já usa (29/12/2026).
            ->where(fn($q) => $q
                ->where(fn($u) => $u->usableBy(auth()->user()))
                ->orWhereIn('root_id', $this->templateRootsOf($term)))
            ->orderBy('name')
            ->get()
            ->map(fn(SignatureTemplate $t) => [
                'template' => $t,
                'problems' => MinorTermFields::templateProblems($t),
                'companion_problems' => MinorTermFields::companionTemplateProblems($t),
            ]);
    }

    /* ------------------------------------------------------------------
     | Tablets
     |------------------------------------------------------------------*/

    public function devices()
    {
        $tablets = SignatureKioskDevice::whereNotNull('paired_at')
            ->where('kind', SignatureKioskDevice::KIND_TABLET)
            ->orderByDesc('paired_at')
            ->limit(30)
            ->get();

        return view('signature.minor-terms.devices', [
            'devices' => $tablets,
            'ttlHours' => $this->devices->ttlHours(),
            'pairingSeconds' => (int) config('signature.minor_terms.pairing_ttl_seconds', 300),
            'tabletUrl' => route('quiosque.menores.index'),
        ]);
    }

    /**
     * Gera o QR de pareamento. O conteúdo em claro só existe nesta resposta;
     * o QR é desenhado no servidor.
     */
    public function startPairing(Request $request, SignatureQrCode $qr): JsonResponse
    {
        $dados = $request->validate(['name' => ['nullable', 'string', 'max:80']]);

        $pareamento = $this->devices->startPairing($dados['name'] ?? null, $request->user()->id, $request->user()->name);

        return response()->json([
            'device' => $pareamento['device']->id,
            // Fundo branco e módulos pretos fixos (SignatureQrCode): legível
            // pela câmera também no tema escuro.
            'qr_src' => $qr->dataUri($pareamento['payload'], 260),
            'manual_code' => $pareamento['manual_code'],
            'expires_in' => (int) config('signature.minor_terms.pairing_ttl_seconds', 300),
            'status_url' => route('minor-terms.devices.status', $pareamento['device']),
        ]);
    }

    public function deviceStatus(SignatureKioskDevice $signatureKioskDevice): JsonResponse
    {
        return response()->json([
            'paired' => $signatureKioskDevice->isActive(),
            'awaiting' => $signatureKioskDevice->isAwaitingPairing(),
            'status' => $signatureKioskDevice->statusLabel(),
        ]);
    }

    public function revoke(Request $request, SignatureKioskDevice $signatureKioskDevice): RedirectResponse
    {
        abort_if($signatureKioskDevice->isEntry(), 404);

        $this->devices->revoke($signatureKioskDevice, $request->user()->name);

        return redirect()->route('minor-terms.devices')
            ->with('success', $signatureKioskDevice->label() . ' despareado: ele para de gerar termos na próxima tela.');
    }

    /* ------------------------------------------------------------------
     | Aparelhos da entrada (conferência pelo site, 18/12/2026)
     |------------------------------------------------------------------*/

    public function entryDevices()
    {
        $aparelhos = SignatureKioskDevice::whereNotNull('paired_at')
            ->where('kind', SignatureKioskDevice::KIND_ENTRY)
            ->orderByDesc('paired_at')
            ->limit(30)
            ->get();

        return view('signature.minor-terms.entry-devices', [
            'devices' => $aparelhos,
            'ttlHours' => $this->devices->ttlHours(),
            'pairingSeconds' => (int) config('signature.minor_terms.pairing_ttl_seconds', 300),
            'siteConfigured' => config('signature.remote.site_url', '') !== '',
            'entryUrl' => rtrim((string) config('signature.remote.site_url', ''), '/') . '/termo-menores/entrada',
        ]);
    }

    /**
     * O QR de pareamento da entrada: o endereço da página de pareamento do
     * site, com o segredo depois do `#`. O código digitado vale sempre.
     */
    public function startEntryPairing(Request $request, SignatureQrCode $qr): JsonResponse
    {
        abort_if(config('signature.remote.site_url', '') === '', 409, 'Falta o endereço do site (SIGNATURE_REMOTE_SITE_URL).');

        $dados = $request->validate(['name' => ['nullable', 'string', 'max:80']]);

        $pareamento = $this->devices->startPairing(
            $dados['name'] ?? null,
            $request->user()->id,
            $request->user()->name,
            SignatureKioskDevice::KIND_ENTRY,
        );

        return response()->json([
            'device' => $pareamento['device']->id,
            'qr_src' => $qr->dataUri($pareamento['payload'], 260),
            'manual_code' => $pareamento['manual_code'],
            'expires_in' => (int) config('signature.minor_terms.pairing_ttl_seconds', 300),
            'status_url' => route('minor-terms.entry-devices.status', $pareamento['device']),
        ]);
    }

    public function entryDeviceStatus(SignatureKioskDevice $signatureKioskDevice): JsonResponse
    {
        abort_unless($signatureKioskDevice->isEntry(), 404);

        return $this->deviceStatus($signatureKioskDevice);
    }

    public function revokeEntry(Request $request, SignatureKioskDevice $signatureKioskDevice): RedirectResponse
    {
        abort_unless($signatureKioskDevice->isEntry(), 404);

        $this->devices->revoke($signatureKioskDevice, $request->user()->name);

        return redirect()->route('minor-terms.entry-devices')
            ->with('success', $signatureKioskDevice->label() . ' despareado: a conferência para nele na próxima consulta.');
    }

    /* ------------------------------------------------------------------
     | Balcão (18/12/2026)
     |------------------------------------------------------------------*/

    /**
     * Emitir no balcão: o atendente confere os documentos ORIGINAIS (do pai
     * ou da mãe e do menor, com a filiação), digita os dados e gera o termo.
     * A assinatura é no tablet de assinatura comum, pela tela do documento.
     */
    public function counter()
    {
        return view('signature.minor-terms.counter', [
            'terms' => $this->counterTerms(),
            'current' => SignatureMinorTerm::current(),
        ]);
    }

    public function issueCounter(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'signature_minor_term_id' => ['required', 'integer'],
            'kind' => ['required', 'in:responsavel,acompanhante'],
            'title_code' => ['nullable', 'string', 'max:20'],
            'responsible_name' => ['required', 'string', 'max:150'],
            'responsible_cpf' => ['required', 'string', 'max:20'],
            'responsible_email' => ['nullable', 'email', 'max:150'],
            'responsible_rg' => ['nullable', 'string', 'max:20'],
            'responsible_address' => ['nullable', 'string', 'max:255'],
            'responsible_relationship' => ['required', 'in:pai,mae'],
            'minor_name' => ['required', 'string', 'max:150'],
            'minor_birth_date' => ['required', 'date', 'before_or_equal:today'],
            'minor_cpf' => ['nullable', 'string', 'max:20'],
            'minor_rg' => ['nullable', 'string', 'max:20'],
            'companion_name' => ['nullable', 'required_if:kind,acompanhante', 'string', 'max:150'],
            'companion_cpf' => ['nullable', 'required_if:kind,acompanhante', 'string', 'max:20'],
            'originals_checked' => ['accepted'],
        ], [
            'originals_checked.accepted' => 'Confira os documentos originais (do pai ou da mãe e do menor, com a filiação) antes de emitir.',
            'companion_name.required_if' => 'Informe o nome do acompanhante.',
            'companion_cpf.required_if' => 'Informe o CPF do acompanhante.',
        ]);

        $termo = $this->counterTerms()->firstWhere('id', (int) $dados['signature_minor_term_id']);

        if (!$termo) {
            throw ValidationException::withMessages(['signature_minor_term_id' => 'Escolha um termo ativo.']);
        }

        try {
            $autorizacao = $this->issuer->issue([
                'term' => $termo,
                'kind' => $dados['kind'],
                'origin' => SignatureMinorAuthorization::ORIGIN_COUNTER,
                'title_code' => $dados['title_code'] ?? null,
                'responsible' => [
                    'name' => $dados['responsible_name'],
                    'cpf' => $dados['responsible_cpf'],
                    'email' => $dados['responsible_email'] ?? null,
                    'rg' => $dados['responsible_rg'] ?? null,
                    'address' => $dados['responsible_address'] ?? null,
                    'relationship' => $dados['responsible_relationship'],
                ],
                'minor' => [
                    'name' => $dados['minor_name'],
                    'birth_date' => \Illuminate\Support\Carbon::parse($dados['minor_birth_date']),
                    'cpf' => $dados['minor_cpf'] ?? null,
                    'rg' => $dados['minor_rg'] ?? null,
                ],
                'companion' => $dados['kind'] === SignatureMinorAuthorization::KIND_COMPANION
                    ? ['name' => $dados['companion_name'] ?? '', 'cpf' => $dados['companion_cpf'] ?? '']
                    : null,
                'issued_by' => $request->user()->id,
                'issued_by_name' => $request->user()->name,
            ]);
        } catch (MinorTermException $e) {
            return back()->withInput()->withErrors(['minor_term' => $e->getMessage()]);
        }

        $mensagem = 'Termo de ' . $autorizacao->minor_name . ' gerado (comprovante ' . $autorizacao->receipt_code . '). '
            . 'Libere a assinatura do pai ou da mãe no tablet do balcão.'
            . ($autorizacao->isCompanion() ? ' O acompanhante assina na entrada do evento.' : '');

        return $request->user()->can('view', $autorizacao->document)
            ? redirect()->route('signature-documents.show', $autorizacao->signature_document_id)->with('success', $mensagem)
            : redirect()->route('minor-terms.counter')->with('success', $mensagem);
    }

    /**
     * Os termos que o balcão emite: ativos e ainda não encerrados (o balcão
     * pode adiantar o termo de um evento que começa depois).
     *
     * @return \Illuminate\Support\Collection<int, SignatureMinorTerm>
     */
    private function counterTerms()
    {
        return SignatureMinorTerm::where('active', true)
            ->whereDate('ends_on', '>=', now()->toDateString())
            ->orderBy('starts_on')
            ->get();
    }

    /* ------------------------------------------------------------------
     | Histórico
     |------------------------------------------------------------------*/

    /**
     * Quem foi autorizado, para conferir na entrada. Por padrão, o termo
     * vigente (ou o mais recente) e só os assinados.
     */
    public function history(Request $request)
    {
        $termos = SignatureMinorTerm::orderByDesc('starts_on')->get(['id', 'name', 'starts_on', 'ends_on', 'active']);

        $padrao = SignatureMinorTerm::current()?->id ?? $termos->first()?->id;
        $termoId = $request->filled('termo') ? (int) $request->query('termo') : $padrao;
        $situacao = $request->query('situacao') === 'todos' ? 'todos' : 'autorizados';
        $busca = trim((string) $request->query('q', ''));

        $autorizacoes = SignatureMinorAuthorization::with(['term', 'document.signers.evidence', 'document.contract', 'document.originContract'])
            ->when($termoId, fn($q) => $q->where('signature_minor_term_id', $termoId))
            ->when($situacao === 'autorizados', fn($q) => $q->authorized())
            ->when($busca !== '', function ($q) use ($busca) {
                $q->where(function ($q) use ($busca) {
                    $q->where('minor_name', 'like', '%' . $busca . '%')
                        ->orWhere('responsible_name', 'like', '%' . $busca . '%')
                        ->orWhere('companion_name', 'like', '%' . $busca . '%')
                        ->orWhere('title_code', $busca);

                    if ($codigo = SignatureMinorAuthorization::receiptCodeFrom($busca)) {
                        $q->orWhere('receipt_code', $codigo);
                    }
                });
            })
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('signature.minor-terms.history', [
            'authorizations' => $autorizacoes,
            'terms' => $termos,
            'termId' => $termoId,
            'situacao' => $situacao,
        ]);
    }

    /**
     * A foto do responsável, tirada na assinatura — é o que a entrada confere.
     * Servida por rota (disco privado), só para quem vê o histórico.
     */
    public function photo(SignatureMinorAuthorization $signatureMinorAuthorization)
    {
        $caminho = $signatureMinorAuthorization->document?->signers()->first()?->evidence?->photo_path;

        abort_if(!$caminho, 404);

        $disco = Storage::disk(config('signature.disk'));

        abort_if(!$disco->exists($caminho), 404);

        return $disco->response($caminho, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }
}
