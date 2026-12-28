<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Sso\SsoBroker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API do login integrado para o servidor da Plataforma (Django), escopo
 * `sso` (28/12/2026). Só servidor a servidor: o token da integração nunca vai
 * ao navegador. Contrato em docs/funcionalidades/sso-plataforma.md.
 */
class SsoApiController extends Controller
{
    public function __construct(private SsoBroker $broker)
    {
    }

    /** POST /api/sso/exchange {code} → {sid, user} */
    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:128'],
        ]);

        $result = $this->broker->exchange($data['code']);

        if ($result === null) {
            return response()->json(['message' => 'Código inválido, vencido ou já usado.'], 422);
        }

        return response()->json($result);
    }

    /** GET /api/sso/sessions/{sid} → {active, reason?, user?} */
    public function session(string $sid): JsonResponse
    {
        if (strlen($sid) > 64) {
            return response()->json(['active' => false, 'reason' => 'desconhecida']);
        }

        return response()->json($this->broker->status($sid));
    }
}
