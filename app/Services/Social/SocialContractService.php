<?php

namespace App\Services\Social;

use App\Exceptions\SocialBookingException;
use App\Models\Place;
use App\Models\SignatureDirectorArea;
use App\Models\SignatureDocument;
use App\Models\SignatureTemplate;
use App\Models\Social\SocialBooking;
use App\Models\User;
use App\Services\Signature\Directors\DirectorAreaService;
use App\Services\Signature\Directors\DirectorException;
use App\Services\Signature\LaraUserSignerException;
use App\Services\Signature\LaraUserSignerService;
use App\Services\Signature\SignatureDocumentService;
use App\Services\Signature\SignatureFieldTypes;
use App\Services\Signature\SignatureSectors;
use App\Support\Cpf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * O contrato da reserva social assinado no Lara (01/12/2026).
 *
 * Decisões do usuário:
 * - O vínculo é por um **modelo de Assinaturas** (Assinaturas › Modelos), não
 *   da Biblioteca de Contratos: sem validação da Gerência, sem número CT-e.
 * - O modelo é escolhido no **grupo social**, e o espaço pode usar outro
 *   (`places.social_contract_template_id` vence o do grupo). Guarda-se a RAIZ
 *   do modelo: a versão usada é a ativa no momento de gerar.
 * - "Contrato ok" tem **dois caminhos**: o documento assinado por todos marca
 *   sozinho (`documentSigned`), e o botão manual continua (contrato em papel).
 *
 * O documento nasce em RASCUNHO, com os campos do modelo que têm a chave de
 * um dado da reserva (`DATA_FIELDS`) já preenchidos e o sócio como signatário.
 * Daí em diante é um documento como outro qualquer de Assinaturas: o
 * atendente confere, completa o que faltar, congela e colhe a assinatura
 * (tablet, link remoto pelo site, gov.br).
 */
class SocialContractService
{
    /**
     * Os dados da reserva que um modelo pode usar. A chave é a chave do campo
     * no modelo (`[[socio_nome]]`); o tipo é a forma natural do dado — o
     * modelo pode declarar o campo como texto e recebe o dado já escrito.
     *
     * Mudou a lista? Mude a tabela da doc (espacos-sociais.md › Contrato pelo
     * modelo) e o guia do usuário.
     *
     * @var array<string, array{label: string, type: string}>
     */
    public const DATA_FIELDS = [
        'reserva_numero' => ['label' => 'Número da reserva', 'type' => SignatureFieldTypes::TEXT],
        'socio_nome' => ['label' => 'Nome do sócio', 'type' => SignatureFieldTypes::TEXT],
        'socio_cpf' => ['label' => 'CPF do sócio', 'type' => SignatureFieldTypes::CPF],
        'socio_titulo' => ['label' => 'Título do sócio', 'type' => SignatureFieldTypes::TEXT],
        'socio_email' => ['label' => 'E-mail do sócio', 'type' => SignatureFieldTypes::EMAIL],
        'socio_telefone' => ['label' => 'Telefone do sócio', 'type' => SignatureFieldTypes::PHONE],
        'grupo' => ['label' => 'Grupo do espaço', 'type' => SignatureFieldTypes::TEXT],
        'espaco' => ['label' => 'Espaço', 'type' => SignatureFieldTypes::TEXT],
        'data_evento' => ['label' => 'Data do evento', 'type' => SignatureFieldTypes::DATE],
        'horario' => ['label' => 'Horário do evento', 'type' => SignatureFieldTypes::TEXT],
        'hora_inicio' => ['label' => 'Início do evento', 'type' => SignatureFieldTypes::TIME],
        'hora_fim' => ['label' => 'Fim do evento', 'type' => SignatureFieldTypes::TIME],
        'tipo_evento' => ['label' => 'Tipo de evento', 'type' => SignatureFieldTypes::TEXT],
        'pessoas' => ['label' => 'Pessoas (total)', 'type' => SignatureFieldTypes::NUMBER],
        'convidados_incluidos' => ['label' => 'Não sócios incluídos no preço', 'type' => SignatureFieldTypes::NUMBER],
        'convidados_extras' => ['label' => 'Não sócios extras', 'type' => SignatureFieldTypes::NUMBER],
        'mesas' => ['label' => 'Mesas', 'type' => SignatureFieldTypes::NUMBER],
        'cadeiras' => ['label' => 'Cadeiras', 'type' => SignatureFieldTypes::NUMBER],
        'itens' => ['label' => 'Bebidas e mobiliário', 'type' => SignatureFieldTypes::TEXTAREA],
        'valor_locacao' => ['label' => 'Valor da locação', 'type' => SignatureFieldTypes::MONEY],
        'valor_extras' => ['label' => 'Valor dos convidados extras', 'type' => SignatureFieldTypes::MONEY],
        'valor_itens' => ['label' => 'Valor de bebidas e mobiliário', 'type' => SignatureFieldTypes::MONEY],
        'desconto' => ['label' => 'Desconto', 'type' => SignatureFieldTypes::MONEY],
        'valor_total' => ['label' => 'Valor total', 'type' => SignatureFieldTypes::MONEY],
        'itens_fornecidos' => ['label' => 'Itens fornecidos pelo espaço', 'type' => SignatureFieldTypes::TEXTAREA],
        'regras' => ['label' => 'Regras do grupo', 'type' => SignatureFieldTypes::TEXTAREA],
        'observacoes' => ['label' => 'Observações da reserva', 'type' => SignatureFieldTypes::TEXTAREA],
    ];

    /** Parte do modelo em que o sócio assina, quando o modelo tem uma com esse nome. */
    public const MEMBER_PARTY_KEYS = ['socio', 'locatario', 'contratante'];

    public function __construct(
        private SignatureDocumentService $documents,
        private DirectorAreaService $directors,
        private LaraUserSignerService $laraUsers,
        private SocialBookingService $bookings,
        private SignatureSectors $sectors,
    ) {
    }

    /**
     * Os modelos que a tela do grupo/espaço oferece: os ativos que se usam
     * para criar documento (o de uso único é de um documento só), dos setores
     * de quem configura — mais o que já está escolhido (`$currentRoots`).
     *
     * @param  array<int, int|null>  $currentRoots
     * @return \Illuminate\Support\Collection<int, SignatureTemplate>
     */
    public function templateOptions(User $user, array $currentRoots = [])
    {
        return SignatureTemplate::where('active', true)
            ->where('single_use', false)
            ->where(fn ($q) => $q
                ->where(fn ($u) => $u->usableBy($user))
                ->orWhereIn('root_id', array_filter($currentRoots)))
            ->orderBy('name')
            ->get(['id', 'root_id', 'name', 'version']);
    }

    /**
     * Confere a escolha do formulário e devolve a raiz do modelo (ou null).
     * Trocar por um modelo de outro setor é recusado; manter o atual, não.
     *
     * @param  array<int, int|null>  $currentRoots
     *
     * @throws ValidationException
     */
    public function normalizeChoice(mixed $value, User $user, array $currentRoots = [], string $field = 'social_contract_template_id'): ?int
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return null;
        }

        $template = SignatureTemplate::where('root_id', (int) $value)
            ->where('active', true)
            ->where('single_use', false)
            ->first();

        if (! $template) {
            throw ValidationException::withMessages([
                $field => 'Escolha um modelo de contrato ativo de Assinaturas › Modelos.',
            ]);
        }

        if (! in_array((int) $template->root_id, array_map('intval', $currentRoots), true)
            && ! $this->sectors->usesTemplate($user, $template)) {
            throw ValidationException::withMessages([
                $field => 'Este modelo não é do seu setor. Em Assinaturas › Modelos, inclua o seu setor nele.',
            ]);
        }

        return (int) $template->root_id;
    }

    /** A raiz do modelo que vale para o espaço: a dele, ou a do grupo. */
    public function templateRootFor(Place $place): ?int
    {
        $place->loadMissing('group');

        return $place->social_contract_template_id
            ?: ($place->group?->social_contract_template_id ?: null);
    }

    /** O modelo (versão ativa de agora) do contrato do espaço; null sem modelo ou com o modelo desativado. */
    public function templateFor(Place $place): ?SignatureTemplate
    {
        $root = $this->templateRootFor($place);

        if (! $root) {
            return null;
        }

        return SignatureTemplate::where('root_id', $root)
            ->where('active', true)
            ->orderByDesc('version')
            ->first();
    }

    /** De onde vem o modelo do espaço — "do espaço", "do grupo" ou null. */
    public function templateSource(Place $place): ?string
    {
        $place->loadMissing('group');

        return match (true) {
            (bool) $place->social_contract_template_id => 'espaço',
            (bool) $place->group?->social_contract_template_id => 'grupo',
            default => null,
        };
    }

    /**
     * Gera o documento de contrato da reserva, em rascunho. O setor dele é o de
     * quem gera (`$user`), se usa o modelo; senão, o do modelo.
     *
     * @return array{document: SignatureDocument, warnings: array<int, string>}
     *
     * @throws SocialBookingException
     */
    public function generate(SocialBooking $booking, int $userId, ?string $userName = null, ?User $user = null): array
    {
        $booking->loadMissing(['place.group', 'member', 'items', 'contractDocument']);

        if (! $booking->isActive()) {
            throw $this->unavailable('Esta reserva já está encerrada.');
        }
        if ($booking->hasLiveContractDocument()) {
            throw $this->unavailable('Esta reserva já tem um documento de contrato em andamento. Cancele-o em Assinaturas para gerar outro.');
        }

        $template = $this->templateFor($booking->place);

        if (! $template) {
            throw $this->unavailable('Este espaço não tem modelo de contrato. Escolha um na edição do grupo ou do espaço (Locais e Grupos).');
        }

        $member = $booking->member;
        $cpf = Cpf::digits((string) $member?->cpf);

        if (! $member || ! Cpf::isValid($cpf)) {
            throw $this->unavailable('O sócio desta reserva está sem CPF válido no cadastro: o contrato precisa dele para a assinatura.');
        }

        $composed = $template->composed();
        $warnings = [];
        [$data, $fieldWarnings] = $this->fill($composed->declaredVariables(), $this->values($booking));
        $warnings = array_merge($warnings, $fieldWarnings);
        [$signers, $signerWarnings] = $this->signers($composed->declaredParties(), $booking, $cpf);
        $warnings = array_merge($warnings, $signerWarnings);

        $title = 'Contrato da reserva social #' . $booking->id
            . ' — ' . ($booking->place?->name ?? 'espaço')
            . ' — ' . $booking->event_date->format('d/m/Y')
            . ' — ' . trim((string) $member->name);

        $sector = $this->sectors->automatic($template, $user);

        $document = DB::transaction(function () use ($booking, $template, $data, $signers, $title, $userId, $userName, $sector) {
            // Trava a reserva: dois cliques em "Gerar" não geram dois documentos.
            $locked = SocialBooking::whereKey($booking->id)->lockForUpdate()->first();

            if ($locked->signature_document_id && $locked->signature_document_id !== $booking->signature_document_id) {
                throw $this->unavailable('Outro documento de contrato acabou de ser gerado para esta reserva. Recarregue a página.');
            }

            $document = $this->documents->create(
                $template,
                [
                    'title' => mb_substr($title, 0, 200),
                    'data' => $data,
                    'sector_id' => $sector?->id,
                    'sector_name' => $sector?->name,
                ],
                $signers,
                $userId,
                $userName,
            );

            $locked->forceFill(['signature_document_id' => $document->id])->save();

            return $document;
        });

        $booking->setRelation('contractDocument', $document);
        $booking->signature_document_id = $document->id;

        return ['document' => $document, 'warnings' => $warnings];
    }

    /**
     * Chamado pela SignatureStateMachine quando um documento vai para
     * "assinado" (depois do commit). Documento de contrato de reserva ativa
     * marca o "contrato ok" — o segundo caminho, sem ninguém clicar.
     */
    public function documentSigned(SignatureDocument $document): void
    {
        if (! self::tableReady()) {
            return;
        }

        $booking = SocialBooking::where('signature_document_id', $document->id)->first();

        if (! $booking || ! $booking->isActive() || $booking->contractOk()) {
            return;
        }

        $this->bookings->markContract($booking, null);
    }

    /**
     * Os valores dos dados da reserva, na forma que `SignatureFieldTypes::parse`
     * aceita para o tipo natural de cada um.
     *
     * @return array<string, ?string>
     */
    public function values(SocialBooking $booking): array
    {
        $booking->loadMissing(['place.group', 'member', 'items']);
        $member = $booking->member;
        $money = fn ($v) => number_format((float) $v, 2, ',', '');

        $items = $booking->items->map(fn ($item) => $item->quantity . '× ' . $item->name
            . ' — R$ ' . number_format((float) $item->subtotal, 2, ',', '.'))->implode("\n");

        return [
            'reserva_numero' => '#' . $booking->id,
            'socio_nome' => trim((string) $member?->name) ?: null,
            'socio_cpf' => Cpf::digits((string) $member?->cpf) ?: null,
            'socio_titulo' => trim((string) $member?->title) ?: null,
            'socio_email' => trim((string) $member?->email) ?: null,
            'socio_telefone' => trim((string) $member?->telephone) ?: null,
            'grupo' => $booking->place?->group?->name,
            'espaco' => $booking->place?->name,
            'data_evento' => $booking->event_date->toDateString(),
            'horario' => $booking->scheduleLabel(),
            'hora_inicio' => $booking->start_time ? substr($booking->start_time, 0, 5) : null,
            'hora_fim' => $booking->end_time ? substr($booking->end_time, 0, 5) : null,
            'tipo_evento' => $booking->event_type,
            'pessoas' => $booking->expected_guests !== null ? (string) $booking->expected_guests : null,
            'convidados_incluidos' => (string) (int) ($booking->place?->max_guests ?? 0),
            'convidados_extras' => (string) (int) $booking->extra_guests,
            'mesas' => (string) $booking->tablesTotal(),
            'cadeiras' => (string) $booking->chairsTotal(),
            'itens' => $items !== '' ? $items : 'Nenhum',
            'valor_locacao' => $money($booking->base_price),
            'valor_extras' => $money($booking->extras_total),
            'valor_itens' => $money($booking->items_total),
            'desconto' => $money($booking->discount),
            'valor_total' => $money($booking->total),
            'itens_fornecidos' => $booking->place?->amenities,
            'regras' => $booking->place?->group?->social_rules,
            'observacoes' => $booking->notes,
        ];
    }

    /**
     * Preenche os campos do modelo que têm a chave de um dado da reserva.
     * Campo de outro tipo recebe o dado se ele couber (texto recebe o dado já
     * escrito: "R$ 1.500,00", "20/12/2026"); não coube, fica em branco com
     * aviso — o atendente completa no rascunho.
     *
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, ?string>  $values
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    private function fill(array $fields, array $values): array
    {
        $data = [];
        $warnings = [];

        foreach ($fields as $field) {
            $key = $field['key'];

            if (! array_key_exists($key, self::DATA_FIELDS) || SignatureFieldTypes::isAutomatic($field['type'])) {
                continue;
            }

            $raw = $values[$key] ?? null;

            if (SignatureFieldTypes::isEmpty($raw)) {
                continue;
            }

            $natural = self::DATA_FIELDS[$key]['type'];

            if (in_array($field['type'], [SignatureFieldTypes::TEXT, SignatureFieldTypes::TEXTAREA], true) && $natural !== $field['type']) {
                [$canonical] = SignatureFieldTypes::parse(['type' => $natural], $raw);
                $raw = SignatureFieldTypes::format(['type' => $natural], $canonical ?? $raw);
            }

            [$value, $error] = SignatureFieldTypes::parse($field, $raw);

            if ($error !== null) {
                $warnings[] = '"' . $field['label'] . '" não foi preenchido (' . rtrim($error, '.') . '): complete no documento.';

                continue;
            }

            $data[$key] = $value;
        }

        return [$data, $warnings];
    }

    /**
     * Quem assina: o sócio, na parte dele, e as partes que o modelo já traz
     * preenchidas (área da diretoria → o titular; usuário do Lara). Parte que
     * sobra fica para o atendente escolher no rascunho (o congelamento cobra).
     *
     * A parte do sócio: a que se chama "socio", "locatario" ou "contratante";
     * sem nenhuma dessas, a primeira sem diretoria nem usuário do Lara. Modelo
     * sem partes: o sócio é o único signatário.
     *
     * @param  array<int, array{key: string, label: string, director_area_id: ?int, lara_user_id: ?int}>  $parties
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>}
     */
    private function signers(array $parties, SocialBooking $booking, string $cpf): array
    {
        $member = $booking->member;
        $socio = [
            'name' => trim((string) $member->name),
            'cpf' => $cpf,
            'email' => trim((string) $member->email) ?: null,
            'phone' => trim((string) $member->telephone) ?: null,
            'member_id' => $member->id,
        ];

        if ($parties === []) {
            return [[$socio + ['party' => null]], []];
        }

        $livres = array_values(array_filter($parties, fn ($p) => ! $p['director_area_id'] && ! $p['lara_user_id']));
        $parteDoSocio = collect($livres)->first(fn ($p) => in_array($p['key'], self::MEMBER_PARTY_KEYS, true))
            ?? ($livres[0] ?? null);

        $signers = [];
        $warnings = [];

        if ($parteDoSocio === null) {
            $warnings[] = 'O modelo não tem parte livre para o sócio (todas são da diretoria ou de usuário do Lara): escolha no documento onde ele assina.';
        }

        foreach ($parties as $party) {
            if ($parteDoSocio !== null && $party['key'] === $parteDoSocio['key']) {
                $signers[] = $socio + ['party' => $party['key']];

                continue;
            }

            try {
                if ($party['director_area_id']) {
                    $holder = SignatureDirectorArea::find($party['director_area_id'])?->primaryHolder();

                    if (! $holder) {
                        throw new DirectorException('a área da diretoria está sem titular.');
                    }

                    $signers[] = $this->directors->signerData($party['director_area_id'], (int) $holder->user_id) + ['party' => $party['key']];
                } elseif ($party['lara_user_id']) {
                    $signers[] = $this->laraUsers->signerData($party['lara_user_id']) + ['party' => $party['key']];
                } else {
                    $warnings[] = '"' . $party['label'] . '": escolha quem assina por essa parte no documento antes de congelar.';
                }
            } catch (DirectorException|LaraUserSignerException $e) {
                $warnings[] = '"' . $party['label'] . '": ' . $e->getMessage() . ' Escolha quem assina por essa parte no documento antes de congelar.';
            }
        }

        return [$signers, $warnings];
    }

    private function unavailable(string $message): SocialBookingException
    {
        return new SocialBookingException(SocialBookingException::CONTRACT_UNAVAILABLE, $message, 409);
    }

    /**
     * A suíte de Assinaturas roda sem as tabelas das reservas: o gancho da
     * máquina de estados não pode quebrar ali. Em produção, sempre existe.
     */
    private static function tableReady(): bool
    {
        // Sem memória estática: na suíte, um teste sem a tabela não pode
        // decidir pelos seguintes. É uma consulta por assinatura concluída.
        return Schema::hasTable('social_bookings') && Schema::hasColumn('social_bookings', 'signature_document_id');
    }
}
