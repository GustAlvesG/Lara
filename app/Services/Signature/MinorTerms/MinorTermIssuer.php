<?php

namespace App\Services\Signature\MinorTerms;

use App\Models\SignatureAuditEvent;
use App\Models\SignatureDocument;
use App\Models\SignatureMinorAuthorization;
use App\Models\SignatureMinorTerm;
use App\Models\SignatureSigner;
use App\Models\SignatureTemplate;
use App\Services\Signature\SignatureDocumentService;
use App\Services\Signature\SignatureStateMachine;
use App\Support\Cpf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Gera o Termo de Menores FORA do tablet (18/12/2026): o balcão, o site com o
 * login do sócio e o formulário declarado do site. O tablet continua no
 * MinorTermService, que usa daqui só a chave do menor e a troca do termo em
 * aberto.
 *
 * As regras que valem para qualquer origem:
 *
 *  - quem assina pelo menor é o PAI ou a MÃE (declarado, `pai`/`mae`);
 *  - o menor tem menos de 18 anos hoje;
 *  - um menor autorizado no evento não ganha outro termo;
 *  - um termo do mesmo menor ainda em aberto (ninguém assinou, ou falta o
 *    acompanhante) é CANCELADO pelo novo: é assim que se troca o
 *    acompanhante — "um por termo; trocar cancela o que não assinou";
 *  - termo com acompanhante: duas assinaturas no mesmo documento, a do pai ou
 *    da mãe primeiro e a do acompanhante na entrada do evento. O documento só
 *    fica "assinado" — e o menor autorizado — com as duas.
 *
 * O formulário declarado pede o documento do responsável e o do menor como
 * ANEXOS OBRIGATÓRIOS do documento: a assinatura remota não deixa assinar
 * sem eles. O documento do acompanhante entra como anexo pedido só quando a
 * entrada abre a assinatura dele (MinorTermEntryService).
 */
class MinorTermIssuer
{
    public function __construct(
        private SignatureDocumentService $documents,
        private SignatureStateMachine $states,
    ) {
    }

    /**
     * A chave do menor no evento: o id do MultiClubes, senão o CPF, senão o
     * nome + nascimento (sem acento, sem caixa, sem espaço duplo).
     */
    public static function minorKey(?int $memberId, ?string $cpf, string $name, Carbon $birthDate): string
    {
        if ($memberId) {
            return 'mc:' . $memberId;
        }

        $cpf = Cpf::digits((string) $cpf);

        if ($cpf !== '') {
            return 'cpf:' . $cpf;
        }

        $nome = Str::of(Str::ascii($name))->lower()->squish()->value();

        return 'nb:' . substr(hash('sha256', $nome . '|' . $birthDate->toDateString()), 0, 40);
    }

    /**
     * O menor já está autorizado neste evento? Pela chave e, quando há, pelo
     * CPF — um sócio pode ter sido autorizado pelo tablet (chave do
     * MultiClubes) e aparecer de novo no balcão pelo CPF.
     */
    public function alreadyAuthorized(SignatureMinorTerm $term, string $key, ?string $cpf = null): bool
    {
        return $this->sameMinor($term, $key, $cpf)->authorized()->exists();
    }

    /**
     * Cancela os termos em aberto deste menor no evento — a pessoa saiu antes
     * de assinar, ou o acompanhante foi trocado.
     */
    public function cancelOpen(SignatureMinorTerm $term, string $key, ?string $cpf, string $reason): int
    {
        $abertos = $this->sameMinor($term, $key, $cpf)->open()->with('document')->get();

        foreach ($abertos as $autorizacao) {
            $this->documents->cancel($autorizacao->document, $reason);
        }

        return $abertos->count();
    }

    /**
     * Gera, congela e registra o termo. Quem chama leva a pessoa à assinatura
     * (o site, pelo link; o balcão, pelo tablet de assinatura comum).
     *
     * @param  array{
     *     term: SignatureMinorTerm,
     *     kind: string,
     *     origin: string,
     *     responsible: array{name: string, cpf: string, email?: ?string, rg?: ?string, address?: ?string, relationship: string, member_id?: ?int},
     *     minor: array{name: string, birth_date: Carbon, cpf?: ?string, rg?: ?string, member_id?: ?int},
     *     companion?: ?array{name: string, cpf: string},
     *     title_code?: ?string,
     *     attachments?: bool,
     *     issued_by?: ?int,
     *     issued_by_name: string,
     * }  $input
     *
     * @throws MinorTermException
     */
    public function issue(array $input): SignatureMinorAuthorization
    {
        /** @var SignatureMinorTerm $termo */
        $termo = $input['term'];
        $tipo = $input['kind'];
        $origem = $input['origin'];
        $responsavel = $this->responsible($input['responsible']);
        $menor = $this->minor($input['minor'], $responsavel['cpf']);
        $acompanhante = $tipo === SignatureMinorAuthorization::KIND_COMPANION
            ? $this->companion($input['companion'] ?? null, $responsavel['cpf'], $menor['cpf'])
            : null;

        if (!isset(SignatureMinorAuthorization::KIND_LABELS[$tipo]) || !isset(SignatureMinorAuthorization::ORIGIN_LABELS[$origem])) {
            throw new MinorTermException('Tipo ou origem do termo inválidos.');
        }

        if (!$termo->active || $termo->ends_on->lt(now()->startOfDay())) {
            throw new MinorTermException('O termo deste evento não está mais disponível.', 409);
        }

        $modelo = $this->template($termo, $tipo);
        $chave = self::minorKey($menor['member_id'], $menor['cpf'], $menor['name'], $menor['birth_date']);

        if ($this->alreadyAuthorized($termo, $chave, $menor['cpf'])) {
            throw new MinorTermException($menor['name'] . ' já está autorizado(a) neste evento: não é preciso outro termo.', 409);
        }

        $dados = MinorTermFields::data($modelo, [
            MinorTermFields::RESPONSIBLE_NAME => $responsavel['name'],
            MinorTermFields::RESPONSIBLE_RELATIONSHIP => MinorTermRules::RELATIONSHIPS[$responsavel['relationship']],
            MinorTermFields::RESPONSIBLE_EMAIL => $responsavel['email'],
            MinorTermFields::RESPONSIBLE_CPF => Cpf::format($responsavel['cpf']),
            MinorTermFields::RESPONSIBLE_RG => $responsavel['rg'],
            MinorTermFields::RESPONSIBLE_ADDRESS => $responsavel['address'],
            MinorTermFields::MINOR_NAME => $menor['name'],
            MinorTermFields::MINOR_AGE => (string) MinorTermRules::ageOn($menor['birth_date'], now()),
            MinorTermFields::MINOR_CPF => $menor['cpf'] !== null ? Cpf::format($menor['cpf']) : null,
            MinorTermFields::MINOR_RG => $menor['rg'],
            MinorTermFields::COMPANION_NAME => $acompanhante['name'] ?? null,
            MinorTermFields::COMPANION_CPF => $acompanhante !== null ? Cpf::format($acompanhante['cpf']) : null,
        ]);

        $emitente = mb_substr($input['issued_by_name'], 0, 150);
        $anexos = ($input['attachments'] ?? false) ? [
            ['key' => SignatureMinorAuthorization::ATTACHMENT_RESPONSIBLE, 'label' => 'Documento do pai ou da mãe (com foto)', 'required' => true],
            ['key' => SignatureMinorAuthorization::ATTACHMENT_MINOR, 'label' => 'Documento do menor (com a filiação)', 'required' => true],
        ] : [];

        return DB::transaction(function () use ($input, $termo, $tipo, $origem, $responsavel, $menor, $acompanhante, $modelo, $chave, $dados, $emitente, $anexos) {
            $trocados = $this->cancelOpen($termo, $chave, $menor['cpf'], 'Substituído por um novo termo do mesmo menor (' . SignatureMinorAuthorization::ORIGIN_LABELS[$origem] . ').');

            $signatarios = [[
                'name' => $responsavel['name'],
                'cpf' => $responsavel['cpf'],
                'email' => $responsavel['email'],
                'member_id' => null,
                'role' => SignatureSigner::ROLE_GUARDIAN,
            ]];

            if ($acompanhante !== null) {
                $signatarios[] = [
                    'name' => $acompanhante['name'],
                    'cpf' => $acompanhante['cpf'],
                    'email' => null,
                    'role' => SignatureSigner::ROLE_SIGNER,
                ];
            }

            $documento = $this->documents->create($modelo, [
                // Sem atendente de quem herdar: o setor é o do termo do evento.
                'sector_id' => $termo->sector_id,
                'sector_name' => $termo->sector_name,
                'title' => mb_substr($termo->name . ' - ' . $menor['name'] . ($acompanhante ? ' (acompanhante)' : ''), 0, 200),
                'data' => $dados,
                'attachment_requirements' => $anexos,
            ], $signatarios, $input['issued_by'] ?? null, $emitente);

            $documento = $this->documents->freeze($documento, $input['issued_by'] ?? null);

            $autorizacao = SignatureMinorAuthorization::create([
                'signature_minor_term_id' => $termo->id,
                'signature_document_id' => $documento->id,
                'kind' => $tipo,
                'origin' => $origem,
                'title_code' => $input['title_code'] ?? null,
                'minor_member_id' => $menor['member_id'],
                'minor_key' => $chave,
                'minor_cpf' => $menor['cpf'],
                'minor_name' => $menor['name'],
                'minor_birth_date' => $menor['birth_date']->toDateString(),
                'responsible_member_id' => $responsavel['member_id'],
                'responsible_name' => $responsavel['name'],
                'responsible_cpf' => $responsavel['cpf'],
                'responsible_email' => $responsavel['email'],
                'responsible_relationship' => $responsavel['relationship'],
                'companion_name' => $acompanhante['name'] ?? null,
                'companion_cpf' => $acompanhante['cpf'] ?? null,
                'receipt_code' => SignatureMinorAuthorization::generateReceiptCode(),
                'issued_by' => $input['issued_by'] ?? null,
                'issued_by_name' => $emitente,
            ]);

            // Sem nome nem CPF na trilha: os ids bastam para achar o resto.
            $this->states->note($documento, SignatureAuditEvent::EVENT_MINOR_TERM_ISSUED, [
                'actor_type' => ($input['issued_by'] ?? null) ? SignatureAuditEvent::ACTOR_USER : SignatureAuditEvent::ACTOR_SYSTEM,
                'actor_id' => $input['issued_by'] ?? null,
                'payload' => [
                    'termo' => $termo->id,
                    'origem' => SignatureMinorAuthorization::ORIGIN_LABELS[$origem],
                    'tipo' => SignatureMinorAuthorization::KIND_LABELS[$tipo],
                    'anexos_exigidos' => count($anexos),
                    'substituiu' => $trocados,
                    'gerado_por' => $emitente,
                ] + ($origem === SignatureMinorAuthorization::ORIGIN_COUNTER
                    // O balcão só emite depois de ver os originais (com a filiação).
                    ? ['documentos_originais_conferidos_por' => $emitente]
                    : []),
            ]);

            return $autorizacao->setRelation('document', $documento->fresh('signers'));
        });
    }

    /**
     * O modelo do tipo pedido, servindo. Mal configurado é erro do clube, não
     * de quem preenche: vai para o log com os problemas.
     *
     * @throws MinorTermException
     */
    public function template(SignatureMinorTerm $term, string $kind): SignatureTemplate
    {
        $acompanhante = $kind === SignatureMinorAuthorization::KIND_COMPANION;

        if ($acompanhante && !$term->offersCompanion()) {
            throw new MinorTermException('Este evento não aceita termo com acompanhante: o menor entra com o pai ou a mãe.');
        }

        $modelo = $acompanhante ? $term->currentCompanionTemplate() : $term->currentTemplate();
        $problemas = $modelo === null
            ? ['sem modelo']
            : ($acompanhante ? MinorTermFields::companionTemplateProblems($modelo) : MinorTermFields::templateProblems($modelo));

        if ($problemas !== []) {
            Log::error('Termo de Menores: modelo do termo não serve.', [
                'termo' => $term->id,
                'tipo' => $kind,
                'problemas' => $problemas,
            ]);

            throw new MinorTermException('O termo deste evento está mal configurado. Procure a organização do evento.', 409, true);
        }

        return $modelo;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, cpf: string, email: ?string, rg: ?string, address: ?string, relationship: string, member_id: ?int}
     *
     * @throws MinorTermException
     */
    private function responsible(array $data): array
    {
        $nome = $this->name($data['name'] ?? null, 'do pai ou da mãe');
        $cpf = Cpf::digits((string) ($data['cpf'] ?? ''));

        if (!Cpf::isValid($cpf)) {
            throw new MinorTermException('O CPF do pai ou da mãe não é válido.');
        }

        $relacao = (string) ($data['relationship'] ?? '');

        if (!isset(MinorTermRules::RELATIONSHIPS[$relacao])) {
            throw new MinorTermException('Diga se quem assina é o pai ou a mãe do menor.');
        }

        $email = $this->clean($data['email'] ?? null, 150);

        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new MinorTermException('O e-mail do pai ou da mãe não é válido.');
        }

        return [
            'name' => $nome,
            'cpf' => $cpf,
            'email' => $email === null ? null : mb_strtolower($email),
            'rg' => $this->clean($data['rg'] ?? null, 20),
            'address' => $this->clean($data['address'] ?? null, 255),
            'relationship' => $relacao,
            'member_id' => isset($data['member_id']) ? (int) $data['member_id'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, birth_date: Carbon, cpf: ?string, rg: ?string, member_id: ?int}
     *
     * @throws MinorTermException
     */
    private function minor(array $data, string $responsibleCpf): array
    {
        $nome = $this->name($data['name'] ?? null, 'do menor');
        $nascimento = $data['birth_date'] ?? null;

        if (!$nascimento instanceof Carbon) {
            throw new MinorTermException('Informe a data de nascimento do menor.');
        }

        $nascimento = $nascimento->copy()->startOfDay();

        if ($nascimento->isFuture()) {
            throw new MinorTermException('A data de nascimento do menor está no futuro.');
        }

        if (MinorTermRules::isAdult($nascimento, now())) {
            throw new MinorTermException($nome . ' já tem ' . MinorTermRules::adultAge() . ' anos ou mais: não precisa de termo.');
        }

        $cpf = Cpf::digits((string) ($data['cpf'] ?? ''));

        if ($cpf !== '' && !Cpf::isValid($cpf)) {
            throw new MinorTermException('O CPF do menor não é válido. Corrija ou deixe em branco.');
        }

        if ($cpf !== '' && $cpf === $responsibleCpf) {
            throw new MinorTermException('O CPF do menor é o mesmo do pai ou da mãe.');
        }

        return [
            'name' => $nome,
            'birth_date' => $nascimento,
            'cpf' => $cpf === '' ? null : $cpf,
            'rg' => $this->clean($data['rg'] ?? null, 20),
            'member_id' => isset($data['member_id']) ? (int) $data['member_id'] : null,
        ];
    }

    /**
     * @param  ?array<string, mixed>  $data
     * @return array{name: string, cpf: string}
     *
     * @throws MinorTermException
     */
    private function companion(?array $data, string $responsibleCpf, ?string $minorCpf): array
    {
        $nome = $this->name($data['name'] ?? null, 'do acompanhante');
        $cpf = Cpf::digits((string) ($data['cpf'] ?? ''));

        if (!Cpf::isValid($cpf)) {
            throw new MinorTermException('O CPF do acompanhante não é válido: ele confere o CPF completo para assinar na entrada.');
        }

        if ($cpf === $responsibleCpf) {
            throw new MinorTermException('O acompanhante não pode ser o próprio pai ou mãe: nesse caso, use o termo comum.');
        }

        if ($minorCpf !== null && $cpf === $minorCpf) {
            throw new MinorTermException('O CPF do acompanhante é o mesmo do menor.');
        }

        return ['name' => $nome, 'cpf' => $cpf];
    }

    /** @throws MinorTermException */
    private function name(mixed $value, string $whose): string
    {
        $nome = Str::of((string) $value)->squish()->value();

        if (mb_strlen($nome) < 5 || !str_contains($nome, ' ')) {
            throw new MinorTermException('Informe o nome completo ' . $whose . '.');
        }

        return mb_substr($nome, 0, 150);
    }

    private function clean(mixed $value, int $max): ?string
    {
        $valor = trim((string) $value);

        return $valor === '' ? null : mb_substr($valor, 0, $max);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<SignatureMinorAuthorization>
     */
    private function sameMinor(SignatureMinorTerm $term, string $key, ?string $cpf)
    {
        return SignatureMinorAuthorization::where('signature_minor_term_id', $term->id)
            ->where(function ($q) use ($key, $cpf) {
                $q->where('minor_key', $key);

                if ($cpf !== null && $cpf !== '') {
                    $q->orWhere('minor_cpf', $cpf);
                }
            });
    }
}
