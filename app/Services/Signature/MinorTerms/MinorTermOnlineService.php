<?php

namespace App\Services\Signature\MinorTerms;

use App\Exceptions\SignatureDocumentLockedException;
use App\Mail\MinorTermEmailCodeMail;
use App\Models\Member;
use App\Models\SignatureMinorAuthorization;
use App\Models\SignatureMinorTerm;
use App\Services\Signature\RemoteSignatureService;
use App\Support\Cpf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * O link fixo do evento no site Next.js (18/12/2026): a pessoa, de casa,
 * preenche o Termo de Menores e assina pela tela da assinatura remota.
 *
 * Dois caminhos, os dois só para o PAI ou a MÃE:
 *
 *  - SÓCIO com login no site: a mesma regra do tablet — quem entrou é o
 *    titular ou o cônjuge do título, maior de idade, e escolhe um filho ou
 *    filha menor do título. Os dados vêm do MultiClubes.
 *  - DECLARADO (quem não é sócio, ou o sócio sem login): a pessoa digita
 *    os dados dela e do menor e declara ser o pai ou a mãe. O e-mail é
 *    conferido por código antes de qualquer termo existir, e o documento só
 *    é assinado com os ANEXOS do documento dela e do menor (a filiação) — que
 *    a entrada do evento confere, em páginas.
 *
 * Em ambos, o termo pode ser com ACOMPANHANTE (se o evento oferece): o
 * documento leva o nome e o CPF do adulto que vem com o menor, que assina na
 * entrada do evento.
 *
 * O que volta ao site é o token do link remoto — o site leva a pessoa direto
 * para `/assinar/{token}` — e o código do comprovante.
 */
class MinorTermOnlineService
{
    /** Validade do código do e-mail e da conferência feita com ele. */
    private const CODE_MINUTES = 15;

    private const VERIFIED_MINUTES = 60;

    private const MAX_CODE_ATTEMPTS = 5;

    public function __construct(
        private MinorTermIssuer $issuer,
        private MinorTermMemberDirectory $directory,
        private RemoteSignatureService $remote,
    ) {
    }

    /**
     * O termo do link fixo, aberto hoje.
     *
     * @throws MinorTermException  404 (não existe) ou 409 (fechado)
     */
    public function openTerm(?string $code): SignatureMinorTerm
    {
        $termo = SignatureMinorTerm::findByOnlineCode($code);

        if (!$termo || !$termo->online_enabled) {
            throw new MinorTermException('Link de termo não encontrado. Confira o endereço com a organização do evento.', 404);
        }

        if (!$termo->isOpenOnline()) {
            throw new MinorTermException(
                $termo->onlineStartsOn()->isFuture()
                    ? 'O termo deste evento abre no site em ' . $termo->onlineStartsOn()->format('d/m/Y') . '.'
                    : 'O termo deste evento não está mais aberto no site.',
                409,
            );
        }

        return $termo;
    }

    /**
     * O que a página do link mostra antes de começar. Responde também com o
     * termo fechado (`open: false`), para a página dizer quando abre.
     *
     * @return array<string, mixed>
     *
     * @throws MinorTermException  404
     */
    public function summary(?string $code): array
    {
        $termo = SignatureMinorTerm::findByOnlineCode($code);

        if (!$termo || !$termo->online_enabled) {
            throw new MinorTermException('Link de termo não encontrado. Confira o endereço com a organização do evento.', 404);
        }

        return [
            'event' => [
                'name' => $termo->name,
                'starts_on' => $termo->starts_on->toDateString(),
                'ends_on' => $termo->ends_on->toDateString(),
                'period_label' => $termo->periodLabel(),
            ],
            'open' => $termo->isOpenOnline(),
            'opens_on' => $termo->onlineStartsOn()->toDateString(),
            'companion_available' => $termo->offersCompanion(),
            'declared_attachments' => [
                ['key' => SignatureMinorAuthorization::ATTACHMENT_RESPONSIBLE, 'label' => 'Documento do pai ou da mãe (com foto)'],
                ['key' => SignatureMinorAuthorization::ATTACHMENT_MINOR, 'label' => 'Documento do menor (com a filiação)'],
            ],
            'adult_age' => MinorTermRules::adultAge(),
            'server_time' => now()->toIso8601String(),
        ];
    }

    /* ------------------------------------------------------------------
     | Declarado: código no e-mail
     |------------------------------------------------------------------*/

    /**
     * Manda o código de 6 dígitos para o e-mail informado. Devolve o
     * identificador da conferência — o site o guarda e o devolve com o código.
     *
     * @return array{verification: string, expires_in: int, email: string}
     *
     * @throws MinorTermException
     */
    public function sendEmailCode(SignatureMinorTerm $term, string $email, ?string $ip): array
    {
        $email = mb_strtolower(trim($email));

        if (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new MinorTermException('Informe um e-mail válido.');
        }

        $porEmail = 'minor-term-email:' . hash('sha256', $email);
        $porIp = 'minor-term-email-ip:' . ($ip ?? 'sem-ip');

        if (RateLimiter::tooManyAttempts($porEmail, 3) || RateLimiter::tooManyAttempts($porIp, 10)) {
            throw new MinorTermException('Muitos códigos pedidos. Aguarde alguns minutos e tente de novo.', 429);
        }

        RateLimiter::hit($porEmail, 15 * 60);
        RateLimiter::hit($porIp, 60 * 60);

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $conferencia = Str::random(40);

        try {
            Mail::to($email)->send(new MinorTermEmailCodeMail($term->name, $codigo, self::CODE_MINUTES));
        } catch (Throwable $e) {
            Log::warning('Termo de Menores: código por e-mail não enviado.', ['termo' => $term->id, 'erro' => $e->getMessage()]);

            throw new MinorTermException('Não conseguimos enviar o e-mail agora. Confira o endereço e tente de novo.', 503);
        }

        Cache::put($this->verificationKey($conferencia), [
            'term_id' => $term->id,
            'email' => $email,
            'code_hash' => hash('sha256', $conferencia . '|' . $codigo),
            'attempts' => 0,
            'verified' => false,
        ], now()->addMinutes(self::CODE_MINUTES));

        return [
            'verification' => $conferencia,
            'expires_in' => self::CODE_MINUTES * 60,
            'email' => \App\Support\EmailMask::of($email),
        ];
    }

    /**
     * Confere o código (ou aceita a conferência já feita, para o segundo
     * menor) e devolve o e-mail conferido.
     *
     * @throws MinorTermException
     */
    public function verifiedEmail(SignatureMinorTerm $term, ?string $verification, ?string $code): string
    {
        $chave = $this->verificationKey((string) $verification);
        $dados = is_string($verification) && preg_match('/^[A-Za-z0-9]{40}$/', $verification) === 1
            ? Cache::get($chave)
            : null;

        if (!is_array($dados) || (int) $dados['term_id'] !== $term->id) {
            throw new MinorTermException('O código venceu. Peça outro código para o seu e-mail.', 409);
        }

        if ($dados['verified']) {
            return $dados['email'];
        }

        $codigo = preg_replace('/\D/', '', (string) $code) ?? '';

        if (strlen($codigo) !== 6 || !hash_equals($dados['code_hash'], hash('sha256', $verification . '|' . $codigo))) {
            $dados['attempts']++;

            if ($dados['attempts'] >= self::MAX_CODE_ATTEMPTS) {
                Cache::forget($chave);

                throw new MinorTermException('Código errado várias vezes. Peça outro código para o seu e-mail.', 429);
            }

            Cache::put($chave, $dados, now()->addMinutes(self::CODE_MINUTES));

            throw new MinorTermException('Código errado. Confira o e-mail e tente de novo.');
        }

        // Conferido: vale por uma hora, para autorizar mais de um filho.
        $dados['verified'] = true;
        Cache::put($chave, $dados, now()->addMinutes(self::VERIFIED_MINUTES));

        return $dados['email'];
    }

    /**
     * Gera o termo declarado e o link da assinatura.
     *
     * @param  array<string, mixed>  $data  responsible{name, cpf, rg, address, relationship}, minor{name, birth_date, cpf, rg}, kind, companion{name, cpf}
     * @return array<string, mixed>
     *
     * @throws MinorTermException
     */
    public function declared(SignatureMinorTerm $term, string $email, array $data): array
    {
        $autorizacao = $this->issuer->issue([
            'term' => $term,
            'kind' => $this->kind($data['kind'] ?? null),
            'origin' => SignatureMinorAuthorization::ORIGIN_SITE_DECLARED,
            'responsible' => array_merge((array) ($data['responsible'] ?? []), ['email' => $email, 'member_id' => null]),
            'minor' => $this->minorInput((array) ($data['minor'] ?? []), null),
            'companion' => isset($data['companion']) ? (array) $data['companion'] : null,
            'attachments' => true,
            'issued_by_name' => 'Site — link do evento (declarado)',
        ]);

        return $this->signLink($autorizacao, $email);
    }

    /* ------------------------------------------------------------------
     | Sócio com login
     |------------------------------------------------------------------*/

    /**
     * Quem entrou no site e os filhos que pode autorizar.
     *
     * @return array<string, mixed>
     *
     * @throws MinorTermException
     */
    public function memberContext(SignatureMinorTerm $term, Member $member): array
    {
        [$titulo, $pessoa] = $this->memberParent($member);
        $hoje = now();

        $menores = collect($titulo['people'])
            ->filter(fn(array $p) => $p['id'] !== $pessoa['id'] && MinorTermRules::isChild($p, $hoje))
            ->values();

        $autorizados = SignatureMinorAuthorization::authorized()
            ->where('signature_minor_term_id', $term->id)
            ->whereIn('minor_key', $menores->map(fn($m) => 'mc:' . $m['id']))
            ->pluck('minor_key')
            ->all();

        return [
            'event' => ['name' => $term->name, 'period_label' => $term->periodLabel()],
            'companion_available' => $term->offersCompanion(),
            'responsible' => [
                'name' => $pessoa['name'],
                'relationship' => MinorTermRules::suggestedRelationship($pessoa['sex'] ?? null),
                'email' => $pessoa['email'] !== null ? \App\Support\EmailMask::of($pessoa['email']) : null,
                'missing' => array_values(array_filter([
                    $pessoa['email'] === null ? 'email' : null,
                    $pessoa['rg'] === null ? 'rg' : null,
                ])),
            ],
            'minors' => $menores->map(fn(array $m) => [
                'id' => $m['id'],
                'name' => $m['name'],
                'age' => MinorTermRules::ageOn($m['birth_date'], $hoje),
                'authorized' => in_array('mc:' . $m['id'], $autorizados, true),
                'missing' => array_values(array_filter([
                    $m['cpf'] === '' ? 'cpf' : null,
                    $m['rg'] === null ? 'rg' : null,
                ])),
            ])->all(),
        ];
    }

    /**
     * O sócio escolheu o filho: gera o termo e o link da assinatura.
     *
     * @param  array<string, mixed>  $data  minor_id, relationship, kind, companion{name, cpf}, email, rg, minor_cpf, minor_rg
     * @return array<string, mixed>
     *
     * @throws MinorTermException
     */
    public function memberIssue(SignatureMinorTerm $term, Member $member, array $data): array
    {
        [$titulo, $pessoa] = $this->memberParent($member);

        $menor = collect($titulo['people'])
            ->first(fn(array $p) => $p['id'] === (int) ($data['minor_id'] ?? 0) && $p['id'] !== $pessoa['id'] && MinorTermRules::isChild($p, now()));

        if (!$menor) {
            throw new MinorTermException('Escolha um filho ou filha menor do seu título.');
        }

        // O que o MultiClubes tem não é trocado pelo que a pessoa digita.
        $email = $pessoa['email'] ?? (trim((string) ($data['email'] ?? '')) ?: null);

        if ($email === null) {
            throw new MinorTermException('Informe o seu e-mail: é para ele que vai o comprovante.');
        }

        $autorizacao = $this->issuer->issue([
            'term' => $term,
            'kind' => $this->kind($data['kind'] ?? null),
            'origin' => SignatureMinorAuthorization::ORIGIN_SITE_MEMBER,
            'title_code' => $titulo['code'],
            'responsible' => [
                'name' => $pessoa['name'],
                'cpf' => $pessoa['cpf'],
                'email' => $email,
                'rg' => $pessoa['rg'] ?? ($data['rg'] ?? null),
                'address' => $titulo['address'],
                'relationship' => (string) ($data['relationship'] ?? ''),
                'member_id' => $pessoa['id'],
            ],
            'minor' => [
                'name' => $menor['name'],
                'birth_date' => $menor['birth_date'],
                'cpf' => $menor['cpf'] !== '' ? $menor['cpf'] : ($data['minor_cpf'] ?? null),
                'rg' => $menor['rg'] ?? ($data['minor_rg'] ?? null),
                'member_id' => $menor['id'],
            ],
            'companion' => isset($data['companion']) ? (array) $data['companion'] : null,
            'issued_by_name' => 'Site — link do evento (sócio com login)',
        ]);

        return $this->signLink($autorizacao, $email);
    }

    /**
     * O link da assinatura do pai ou da mãe, e o que o site precisa para a
     * tela seguinte.
     *
     * @return array<string, mixed>
     *
     * @throws MinorTermException
     */
    private function signLink(SignatureMinorAuthorization $authorization, string $email): array
    {
        $signatario = $authorization->responsibleSigner();

        try {
            $link = $this->remote->issueForMinorTerm($signatario, $email, $authorization->issued_by_name ?? 'Site', true);
        } catch (SignatureDocumentLockedException $e) {
            Log::error('Termo de Menores: link de assinatura não gerado.', [
                'autorizacao' => $authorization->id,
                'erro' => $e->getMessage(),
            ]);

            throw new MinorTermException('Não foi possível abrir a assinatura agora. Procure a organização do evento.', 409);
        }

        return [
            'receipt_code' => $authorization->receipt_code,
            'kind' => $authorization->kind,
            'minor_name' => $authorization->minor_name,
            'sign_token' => $link['token'],
            'sign_url' => $link['url'],
            'attachments_required' => collect($authorization->document->attachmentRequirements())
                ->where('required', true)->pluck('label')->values()->all(),
            'companion_signs_at_entry' => $authorization->isCompanion(),
        ];
    }

    /**
     * O título do sócio logado e a pessoa dele, se for pai ou mãe.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     *
     * @throws MinorTermException
     */
    private function memberParent(Member $member): array
    {
        $codigo = trim((string) $member->title);
        $cpf = Cpf::digits((string) $member->cpf);

        if ($codigo === '' || $cpf === '') {
            throw new MinorTermException('Sua conta do site não tem título ou CPF. Use o formulário sem login.', 409);
        }

        try {
            $titulo = $this->directory->title($codigo);
        } catch (MinorTermDirectoryUnavailable) {
            throw new MinorTermException('O cadastro de sócios não respondeu. Tente de novo em instantes.', 503);
        }

        $pessoa = $titulo ? collect($titulo['people'])->first(fn(array $p) => $p['cpf'] === $cpf) : null;

        if (!$pessoa || !MinorTermRules::isParent($pessoa, now())) {
            throw new MinorTermException(
                'Pelo login do sócio, só o titular ou o cônjuge do título (pai ou mãe, maior de idade) preenche o termo. '
                . 'Use o formulário sem login, com os documentos.',
                403,
            );
        }

        return [$titulo, $pessoa];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws MinorTermException
     */
    private function minorInput(array $data, ?int $memberId): array
    {
        $nascimento = null;

        try {
            $nascimento = !empty($data['birth_date']) ? Carbon::createFromFormat('Y-m-d', (string) $data['birth_date'])->startOfDay() : null;
        } catch (Throwable) {
            $nascimento = null;
        }

        if ($nascimento === null) {
            throw new MinorTermException('Informe a data de nascimento do menor.');
        }

        return [
            'name' => $data['name'] ?? null,
            'birth_date' => $nascimento,
            'cpf' => $data['cpf'] ?? null,
            'rg' => $data['rg'] ?? null,
            'member_id' => $memberId,
        ];
    }

    private function kind(mixed $kind): string
    {
        return $kind === SignatureMinorAuthorization::KIND_COMPANION
            ? SignatureMinorAuthorization::KIND_COMPANION
            : SignatureMinorAuthorization::KIND_RESPONSIBLE;
    }

    private function verificationKey(string $verification): string
    {
        return 'minor-term-online-email:' . hash('sha256', $verification);
    }
}
