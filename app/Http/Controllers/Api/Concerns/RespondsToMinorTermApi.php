<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Services\Signature\MinorTerms\MinorTermException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * O formato das respostas da API do Termo de Menores no site (link fixo e
 * entrada): toda recusa é `{error, reason}` — `error` vai pronto para a tela,
 * `reason` é estável para o site decidir o que mostrar.
 *
 * O IP e o navegador de quem usa vêm do site em `X-Signer-Ip` e
 * `X-Signer-User-Agent` (como na assinatura remota): `$request->ip()` aqui é
 * o do servidor do site.
 */
trait RespondsToMinorTermApi
{
    protected function fail(MinorTermException $e): JsonResponse
    {
        return response()->json([
            'error' => $e->getMessage(),
            'reason' => match ($e->status) {
                404 => 'not_found',
                403 => 'forbidden',
                429 => 'too_many_attempts',
                503 => 'unavailable',
                409 => 'conflict',
                default => 'invalid',
            },
        ], $e->status);
    }

    /** @return array{ip: ?string, user_agent: ?string} */
    protected function clientContext(Request $request): array
    {
        $ip = trim((string) $request->header('X-Signer-Ip'));
        $ua = trim((string) $request->header('X-Signer-User-Agent'));

        return [
            'ip' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
            'user_agent' => $ua === '' ? null : mb_substr($ua, 0, 255),
        ];
    }
}
