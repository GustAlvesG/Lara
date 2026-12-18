<?php

namespace App\Http\Middleware;

use App\Models\SignatureKioskDevice;
use App\Services\Signature\MinorTerms\KioskDeviceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `minor_entry_device` (18/12/2026): a conferência do Termo de Menores
 * na entrada do evento só responde a um aparelho da ENTRADA pareado e dentro
 * do prazo. O servidor do site repassa o segredo do aparelho no header
 * `X-Entry-Device` (ele o guarda em cookie httpOnly do domínio do site).
 *
 * O cookie do tablet de autoatendimento não serve aqui, nem o contrário
 * (KioskDeviceService::fromCookie confere o `kind`).
 *
 * Recusa com 401 e `reason: device_unpaired`: o site volta à tela de pareamento.
 */
class EnsureMinorTermEntryDevice
{
    public const ATTRIBUTE = 'minor_entry_device';

    public function __construct(private KioskDeviceService $devices)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $ip = trim((string) $request->header('X-Signer-Ip'));

        $device = $this->devices->fromCookie(
            $request->header('X-Entry-Device'),
            filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
            SignatureKioskDevice::KIND_ENTRY,
        );

        if (!$device) {
            return response()->json([
                'error' => 'Este aparelho não está pareado (ou o pareamento venceu). Peça a um responsável do Lara um QR novo.',
                'reason' => 'device_unpaired',
            ], 401);
        }

        $request->attributes->set(self::ATTRIBUTE, $device);

        return $next($request);
    }
}
