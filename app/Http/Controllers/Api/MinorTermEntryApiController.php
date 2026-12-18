<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsToMinorTermApi;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureMinorTermEntryDevice;
use App\Models\SignatureKioskDevice;
use App\Services\Signature\MinorTerms\MinorTermEntryService;
use App\Services\Signature\MinorTerms\MinorTermException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * A entrada do evento no site Next.js (18/12/2026): o aparelho pareado por QR
 * gerado no Lara confere os termos de menores. O servidor do site chama com o
 * token de escopo `termo-menores` e repassa o segredo do aparelho em
 * `X-Entry-Device` (menos no `parear`, que é de onde ele vem).
 *
 * Fotos e anexos saem com `Cache-Control: no-store`: o site repassa ao
 * aparelho sem guardar, e nunca os publica como arquivo.
 *
 * Ver MinorTermEntryService.
 */
class MinorTermEntryApiController extends Controller
{
    use RespondsToMinorTermApi;

    public function __construct(private MinorTermEntryService $entry)
    {
    }

    /**
     * O aparelho leu o QR (ou digitou o código). Devolve o segredo do
     * aparelho — só nesta resposta; o site o guarda em cookie httpOnly.
     */
    public function pair(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'payload' => ['nullable', 'string', 'max:500'],
            'code' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $par = $this->entry->pair($dados['payload'] ?? null, $dados['code'] ?? null, $this->clientContext($request)['ip']);
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }

        return response()->json([
            'device_token' => $par['cookie'],
            'device' => ['name' => $par['device']->label(), 'expires_at' => $par['device']->expires_at?->toIso8601String()],
        ]);
    }

    /** O aparelho, o operador identificado e o evento de hoje. */
    public function state(Request $request): JsonResponse
    {
        $aparelho = $this->device($request);
        $termo = $this->entry->currentTerm();

        return response()->json([
            'device' => ['name' => $aparelho->label(), 'expires_at' => $aparelho->expires_at?->toIso8601String()],
            'operator' => $aparelho->operator_name ? ['name' => $aparelho->operator_name] : null,
            'event' => $termo ? ['name' => $termo->name, 'period_label' => $termo->periodLabel()] : null,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** Quem opera o aparelho: nome e CPF digitados, sem conferir com usuário do Lara. */
    public function operator(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'cpf' => ['required', 'string', 'max:20'],
        ]);

        try {
            $aparelho = $this->entry->identifyOperator($this->device($request), $dados['name'], $dados['cpf']);
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }

        return response()->json(['operator' => ['name' => $aparelho->operator_name]]);
    }

    public function search(Request $request): JsonResponse
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'max:150']])['q'];

        if (!$termo = $this->entry->currentTerm()) {
            return response()->json(['error' => 'Não há evento com Termo de Menores hoje.', 'reason' => 'no_event'], 409);
        }

        return response()->json([
            'event' => $termo->name,
            'results' => $this->entry->search($q)->map(fn($a) => $this->entry->row($a))->values()->all(),
        ]);
    }

    public function show(string $comprovante): JsonResponse
    {
        try {
            return response()->json($this->entry->card($this->entry->find($comprovante)));
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }
    }

    public function photo(string $comprovante, string $quem): Response
    {
        try {
            $caminho = $this->entry->photoPath($this->entry->find($comprovante), $quem);
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }

        $disco = Storage::disk(config('signature.disk'));

        abort_if(!$caminho || !$disco->exists($caminho), 404);

        return response($disco->get($caminho), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    public function attachment(string $comprovante, int $anexo): Response
    {
        try {
            $arquivo = $this->entry->attachment($this->entry->find($comprovante), $anexo);
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }

        return response(Storage::disk(config('signature.disk'))->get($arquivo->path), 200, [
            'Content-Type' => $arquivo->mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="anexo-' . $arquivo->id . '.' . $arquivo->extension() . '"',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    public function check(Request $request, string $comprovante): JsonResponse
    {
        try {
            $autorizacao = $this->entry->check(
                $this->entry->find($comprovante),
                $this->device($request),
                $this->clientContext($request),
            );
        } catch (MinorTermException $e) {
            return $this->operatorAware($e);
        }

        return response()->json($this->entry->card($autorizacao));
    }

    /**
     * Abre a assinatura do acompanhante: o site chama
     * `/api/assinatura/remota/abrir` com o `sign_token` e mostra a tela de
     * assinatura no próprio aparelho.
     */
    public function companion(Request $request, string $comprovante): JsonResponse
    {
        try {
            $link = $this->entry->startCompanion(
                $this->entry->find($comprovante),
                $this->device($request),
                $this->clientContext($request),
            );
        } catch (MinorTermException $e) {
            return $this->operatorAware($e);
        }

        return response()->json($link, 201);
    }

    /** Operador não identificado: `reason: operator_required`, e o site pede nome e CPF. */
    private function operatorAware(MinorTermException $e): JsonResponse
    {
        if (str_starts_with($e->getMessage(), 'Identifique-se')) {
            return response()->json(['error' => $e->getMessage(), 'reason' => 'operator_required'], $e->status);
        }

        return $this->fail($e);
    }

    private function device(Request $request): SignatureKioskDevice
    {
        return $request->attributes->get(EnsureMinorTermEntryDevice::ATTRIBUTE);
    }
}
