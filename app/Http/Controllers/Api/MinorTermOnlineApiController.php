<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\RespondsToMinorTermApi;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Signature\MinorTerms\MinorTermException;
use App\Services\Signature\MinorTerms\MinorTermOnlineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * O link fixo do Termo de Menores no site Next.js (18/12/2026), consumido pelo
 * SERVIDOR do site com o token de escopo `termo-menores`.
 *
 *  - `GET  eventos/{codigo}`            — a página do link (aberto ou não, se oferece acompanhante);
 *  - `POST eventos/{codigo}/codigo`     — formulário declarado: manda o código ao e-mail;
 *  - `POST eventos/{codigo}/declarado`  — formulário declarado: confere o código e gera o termo;
 *  - `GET/POST eventos/{codigo}/socio`  — sócio com login do site (header `Session`).
 *
 * Gerado o termo, a resposta traz `sign_token`: o site leva a pessoa para
 * `/assinar/{sign_token}` — a tela da assinatura remota de sempre, onde ela
 * envia os anexos pedidos, confere o CPF, tira a foto e assina.
 *
 * Ver MinorTermOnlineService e docs/funcionalidades/termo-de-menores.md.
 */
class MinorTermOnlineApiController extends Controller
{
    use RespondsToMinorTermApi;

    public function __construct(private MinorTermOnlineService $online)
    {
    }

    public function show(string $codigo): JsonResponse
    {
        try {
            return response()->json($this->online->summary($codigo));
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }
    }

    public function sendCode(Request $request, string $codigo): JsonResponse
    {
        $dados = $request->validate(['email' => ['required', 'string', 'max:150']]);

        try {
            $termo = $this->online->openTerm($codigo);

            return response()->json($this->online->sendEmailCode($termo, $dados['email'], $this->clientContext($request)['ip']));
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }
    }

    public function declared(Request $request, string $codigo): JsonResponse
    {
        $dados = $request->validate([
            'verification' => ['required', 'string', 'max:60'],
            'code' => ['nullable', 'string', 'max:10'],
            'kind' => ['required', 'in:responsavel,acompanhante'],
            'responsible' => ['required', 'array'],
            'responsible.name' => ['required', 'string', 'max:150'],
            'responsible.cpf' => ['required', 'string', 'max:20'],
            'responsible.rg' => ['nullable', 'string', 'max:20'],
            'responsible.address' => ['nullable', 'string', 'max:255'],
            'responsible.relationship' => ['required', 'in:pai,mae'],
            'minor' => ['required', 'array'],
            'minor.name' => ['required', 'string', 'max:150'],
            'minor.birth_date' => ['required', 'date_format:Y-m-d'],
            'minor.cpf' => ['nullable', 'string', 'max:20'],
            'minor.rg' => ['nullable', 'string', 'max:20'],
            'companion' => ['nullable', 'required_if:kind,acompanhante', 'array'],
            'companion.name' => ['required_if:kind,acompanhante', 'nullable', 'string', 'max:150'],
            'companion.cpf' => ['required_if:kind,acompanhante', 'nullable', 'string', 'max:20'],
        ]);

        try {
            $termo = $this->online->openTerm($codigo);
            $email = $this->online->verifiedEmail($termo, $dados['verification'], $dados['code'] ?? null);

            return response()->json($this->online->declared($termo, $email, $dados), 201);
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }
    }

    public function member(Request $request, string $codigo): JsonResponse
    {
        if (!$socio = $this->loggedMember($request)) {
            return response()->json(['error' => 'Entre de novo no site.', 'reason' => 'no_session'], 401);
        }

        try {
            $termo = $this->online->openTerm($codigo);

            return response()->json($this->online->memberContext($termo, $socio));
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }
    }

    public function memberIssue(Request $request, string $codigo): JsonResponse
    {
        if (!$socio = $this->loggedMember($request)) {
            return response()->json(['error' => 'Entre de novo no site.', 'reason' => 'no_session'], 401);
        }

        $dados = $request->validate([
            'minor_id' => ['required', 'integer'],
            'relationship' => ['required', 'in:pai,mae'],
            'kind' => ['required', 'in:responsavel,acompanhante'],
            'email' => ['nullable', 'string', 'max:150'],
            'rg' => ['nullable', 'string', 'max:20'],
            'minor_cpf' => ['nullable', 'string', 'max:20'],
            'minor_rg' => ['nullable', 'string', 'max:20'],
            'companion' => ['nullable', 'required_if:kind,acompanhante', 'array'],
            'companion.name' => ['required_if:kind,acompanhante', 'nullable', 'string', 'max:150'],
            'companion.cpf' => ['required_if:kind,acompanhante', 'nullable', 'string', 'max:20'],
        ]);

        try {
            $termo = $this->online->openTerm($codigo);

            return response()->json($this->online->memberIssue($termo, $socio, $dados), 201);
        } catch (MinorTermException $e) {
            return $this->fail($e);
        }
    }

    /** A conta do site do login (`login_token` põe o payload do JWT em `user`). */
    private function loggedMember(Request $request): ?Member
    {
        return Member::loginAccount(data_get($request->input('user'), 'username'));
    }
}
