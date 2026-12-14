<?php

namespace App\Http\Middleware;

use App\Models\SignatureDocument;
use App\Support\DocumentRoutes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * O inverso do EnsureContractDocument (14/12/2026): documento de contrato só
 * aparece no módulo Contratos. Aberto pelo endereço de Assinaturas
 * (`signature-documents.*` — e-mail, notificação, link antigo), vai para a
 * mesma rota na aba Assinaturas de Contratos (`contract-signatures.*`).
 *
 * 307, e não 302: o método e o corpo seguem iguais, então um formulário
 * antigo também chega ao destino. O QUEM continua da SignatureDocumentPolicy.
 */
class RedirectContractDocument
{
    public function handle(Request $request, Closure $next): Response
    {
        $document = $request->route('signatureDocument');

        $deContrato = $document instanceof SignatureDocument
            ? $document->isContract()
            : ($document !== null && SignatureDocument::whereKey($document)->fromContracts()->exists());

        $atual = (string) $request->route()?->getName();

        if ($deContrato && str_starts_with($atual, DocumentRoutes::DOCUMENTS)) {
            $destino = DocumentRoutes::CONTRACTS . substr($atual, strlen(DocumentRoutes::DOCUMENTS));

            if (Route::has($destino)) {
                $url = route($destino, $request->route()->parameters());
                $query = $request->getQueryString();

                return redirect()->to($query ? $url . '?' . $query : $url, 307);
            }
        }

        return $next($request);
    }
}
