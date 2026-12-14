<?php

namespace App\Http\Controllers\Signature;

use App\Exceptions\ContractException;
use App\Http\Controllers\Controller;
use App\Services\Signature\Contracts\ContractApprovalInitials;
use Illuminate\Http\Request;

/**
 * Contratos → Meu visto (11/12/2026): cada gerente envia uma vez o PNG do
 * próprio visto, que o Lara carimba em todas as páginas dos contratos que ele
 * aprovar (no computador e no tablet). Só quem é do setor Gerência; só no
 * computador, com o login do Lara (o tablet entra só pela matrícula).
 * Regras do arquivo: ContractApprovalInitials.
 */
class ContractInitialsController extends Controller
{
    public function __construct(private ContractApprovalInitials $initials)
    {
    }

    public function edit(Request $request)
    {
        $this->onlyManagement($request);

        return view('signature.contracts.initials', [
            'has' => $this->initials->has($request->user()->id),
            'updatedAt' => $this->initials->updatedAt($request->user()->id),
            'maxKb' => (int) config('signature.evidence.max_signature_kb', 2048),
        ]);
    }

    public function update(Request $request)
    {
        $this->onlyManagement($request);

        $request->validate([
            'initials' => ['required', 'file', 'mimes:png', 'max:' . (int) config('signature.evidence.max_signature_kb', 2048)],
        ], [
            'initials.required' => 'Escolha o arquivo PNG do seu visto.',
            'initials.mimes' => 'O visto precisa ser um arquivo PNG.',
            'initials.max' => 'O PNG do visto está grande demais. Reduza a imagem e envie de novo.',
        ]);

        try {
            $this->initials->upload($request->user()->id, $request->file('initials'));
        } catch (ContractException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('contracts.initials.edit')
            ->with('success', 'Visto salvo. Ele vai em todas as páginas dos contratos que você aprovar daqui em diante.');
    }

    public function destroy(Request $request)
    {
        $this->onlyManagement($request);

        $this->initials->remove($request->user()->id);

        return redirect()->route('contracts.initials.edit')
            ->with('success', 'Visto removido. Para aprovar contratos, envie outro.');
    }

    /** O PNG do próprio visto (a pré-visualização da tela). */
    public function image(Request $request)
    {
        $this->onlyManagement($request);

        $bytes = $this->initials->bytes($request->user()->id);

        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function onlyManagement(Request $request): void
    {
        abort_unless($request->user()?->isManagementMember(), 403, 'O visto é da Gerência: só quem é do setor envia.');
    }
}
