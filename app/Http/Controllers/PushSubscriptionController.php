<?php

namespace App\Http\Controllers;

use App\Services\Notifications\BrowserPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Inscrição do computador na notificação push (28/12/2026): o navegador
 * manda o endereço que o serviço de push (Google/Microsoft) lhe deu. Sem
 * permissão: cada um inscreve o próprio computador, para os próprios avisos.
 * Ver docs/funcionalidades/notificacoes-push.md.
 */
class PushSubscriptionController extends Controller
{
    public function __construct(private readonly BrowserPush $push)
    {
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->push->enabled(), 404);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
            'test' => ['nullable', 'boolean'],
        ]);

        if (!BrowserPush::allowsEndpoint($data['endpoint'])) {
            return response()->json(['message' => 'Este navegador usa um serviço de avisos que O Lara não conhece. Use o Chrome ou o Edge.'], 422);
        }

        // Endpoint de outro usuário (computador compartilhado) passa para quem está logado.
        $request->user()->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['contentEncoding'] ?? 'aes128gcm',
        );

        $request->session()->put(BrowserPush::SESSION_KEY, $data['endpoint']);

        if ($request->boolean('test')) {
            $this->push->sendTest($request->user(), $data['endpoint']);
        }

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:500']]);

        $request->user()->deletePushSubscription($data['endpoint']);
        $request->session()->forget(BrowserPush::SESSION_KEY);

        return response()->json(['ok' => true]);
    }
}
