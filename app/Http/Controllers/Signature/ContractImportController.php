<?php

namespace App\Http\Controllers\Signature;

use App\Exceptions\ContractException;
use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\SignatureContract;
use App\Models\SignatureContractImport;
use App\Services\Signature\Contracts\Import\ContractImporter;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Novo contrato a partir de um Word (10/12/2026): enviar o .docx, deixar o
 * Lara organizar ou marcar à mão onde começa e termina cada parte, e abrir o
 * contrato no editor. Quem pode: quem cria contrato (SignatureContractPolicy
 * `create`), no próprio setor; a marcação é só de quem enviou o arquivo.
 */
class ContractImportController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private ContractImporter $importer)
    {
    }

    public function store(Request $request)
    {
        $this->authorize('create', SignatureContract::class);

        $setores = $this->sectorsOf($request);

        $dados = $request->validate([
            'sector_id' => ['required', 'integer', 'in:' . $setores->pluck('id')->join(',')],
            'file' => ['required', 'file', 'max:' . ContractImporter::MAX_KB],
            'mode' => ['required', 'in:auto,manual'],
        ], [
            'sector_id.in' => 'Escolha um dos seus setores.',
            'sector_id.required' => 'Você não está em nenhum setor: peça para ser incluído antes de redigir contratos.',
            'file.required' => 'Escolha o arquivo do Word (.docx).',
            'file.max' => 'O arquivo passa de ' . (ContractImporter::MAX_KB / 1024) . ' MB.',
        ]);

        try {
            $importacao = $this->importer->upload(
                $request->file('file'),
                (int) $dados['sector_id'],
                $setores->firstWhere('id', (int) $dados['sector_id'])?->name,
                $request->user()->id,
                $request->user()->name,
                $dados['mode'],
            );
        } catch (ContractException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput(['tipo_novo' => 'word', 'sector_id' => $dados['sector_id'], 'mode' => $dados['mode']]);
        }

        if ($dados['mode'] === SignatureContractImport::MODE_MANUAL) {
            return redirect()->route('contracts.import.show', $importacao);
        }

        $contrato = $this->importer->buildAuto($importacao, $request->user()->id, $request->user()->name);

        if (!$contrato) {
            return redirect()->route('contracts.import.show', $importacao)
                ->with('warning', 'Não consegui reconhecer as cláusulas deste Word sozinho. Marque onde começa e termina cada parte: é rápido.');
        }

        return redirect()->route('contracts.edit', ['signatureContract' => $contrato, 'importacao' => 1])
            ->with('success', 'Contrato criado a partir do Word. Confira a aba Importação: ela lista o que ficou em dúvida.');
    }

    /** A marcação manual: os parágrafos do Word, para apontar onde começa e termina cada parte. */
    public function show(Request $request, SignatureContractImport $signatureContractImport)
    {
        $importacao = $this->owned($request, $signatureContractImport);

        if ($importacao->isUsed()) {
            return redirect()->route('contracts.edit', $importacao->signature_contract_id);
        }

        return view('signature.contracts.import', [
            'import' => $importacao,
            'suggestion' => $this->importer->suggestSegments($importacao),
        ]);
    }

    /** Como fica com a marcação atual (sem gravar). */
    public function preview(Request $request, SignatureContractImport $signatureContractImport)
    {
        $importacao = $this->owned($request, $signatureContractImport);

        return response()->json($this->importer->preview($importacao, $this->segments($request)));
    }

    public function build(Request $request, SignatureContractImport $signatureContractImport)
    {
        $importacao = $this->owned($request, $signatureContractImport);

        if ($importacao->isUsed()) {
            return redirect()->route('contracts.edit', $importacao->signature_contract_id);
        }

        try {
            $contrato = $this->importer->buildManual($importacao, $this->segments($request), $request->user()->id, $request->user()->name);
        } catch (ContractException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()->route('contracts.edit', ['signatureContract' => $contrato, 'importacao' => 1])
            ->with('success', 'Contrato criado com a sua marcação. Os números, o fecho e a qualificação agora são do Lara.');
    }

    /** O .docx como foi enviado. */
    public function original(Request $request, SignatureContractImport $signatureContractImport)
    {
        if ($signatureContractImport->contract) {
            $this->authorize('view', $signatureContractImport->contract);
        } else {
            $this->owned($request, $signatureContractImport);
        }

        $disco = Storage::disk(config('signature.disk'));

        abort_unless($signatureContractImport->path && $disco->exists($signatureContractImport->path), 404);

        return $disco->download($signatureContractImport->path, $signatureContractImport->original_name, [
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    private function owned(Request $request, SignatureContractImport $importacao): SignatureContractImport
    {
        $this->authorize('create', SignatureContract::class);

        abort_unless((int) $importacao->user_id === (int) $request->user()->id, 403, 'Só quem enviou o Word marca as partes dele.');

        return $importacao;
    }

    /** @return array<int, array<string, mixed>> */
    private function segments(Request $request): array
    {
        $bruto = $request->input('segments');

        if (is_string($bruto)) {
            $bruto = json_decode($bruto, true);
        }

        return is_array($bruto) ? array_values($bruto) : [];
    }

    private function sectorsOf(Request $request)
    {
        $ids = $request->user()->sectorIds();

        return $ids === [] ? collect() : Sector::whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }
}
