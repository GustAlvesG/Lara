<?php

namespace App\Models;

use App\Services\Signature\SignatureFieldTypes;
use App\Support\Cpf;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * O documento de um atendimento: um modelo preenchido, congelado e assinado.
 *
 * Ciclo: `draft` (ainda editável) → `awaiting_signature` (congelado, com PDF e
 * hash) → `signed` (todos assinaram) → `finalized` (PDF final com manifesto).
 * Saídas: `refused`, `canceled`, `expired`. Em `finalized`, a tela mostra
 * `Assinado*` até a revisão interna em ordem (ver `statusLabel`).
 *
 * Quem move o documento de um estado a outro é SignatureStateMachine — nunca
 * um `update(['status' => ...])` solto, que passaria por fora da auditoria.
 *
 * @property int $id
 * @property string $status
 * @property ?string $original_sha256
 * @property ?string $final_sha256
 * @property ?string $report_path    relatório de validação do gov.br (PDF à parte)
 */
class SignatureDocument extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_AWAITING_SIGNATURE = 'awaiting_signature';
    public const STATUS_SIGNED = 'signed';
    public const STATUS_FINALIZED = 'finalized';
    public const STATUS_REFUSED = 'refused';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_EXPIRED = 'expired';

    /** Rótulos das telas — o banco guarda a chave, a tela mostra isto. */
    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Rascunho',
        self::STATUS_AWAITING_SIGNATURE => 'Aguardando assinatura',
        self::STATUS_SIGNED => 'Assinado',
        self::STATUS_FINALIZED => 'Finalizado',
        self::STATUS_REFUSED => 'Recusado',
        self::STATUS_CANCELED => 'Cancelado',
        self::STATUS_EXPIRED => 'Expirado',
    ];

    /**
     * O que a tela mostra para `finalized` enquanto a revisão interna não dá
     * "Tudo em ordem" (ver `statusLabel`). Não é um status do banco: o PDF final
     * já existe, e a via e o arquivamento seguem valendo.
     */
    public const LABEL_AWAITING_REVIEW = 'Assinado*';

    /**
     * O que a tela mostra para `signed` quando falta anexo obrigatório: o PDF
     * final só sai depois dele (ver `awaitsAttachments`). Também não é status
     * do banco.
     */
    public const LABEL_AWAITING_ATTACHMENTS = 'Pendente envio de anexo';

    /** Valor do filtro "Situação" da lista para os documentos em `Assinado*`. */
    public const FILTER_AWAITING_REVIEW = 'aguardando-revisao';

    /** Estados em que o documento ainda espera alguma coisa de alguém. */
    public const STATUS_OPEN = [
        self::STATUS_DRAFT,
        self::STATUS_AWAITING_SIGNATURE,
    ];

    protected $fillable = [
        'signature_template_id',
        'template_version',
        'linked_templates',
        'signature_layout_id',
        // Setor do documento (29/12/2026); de contrato fica vazio: vale o do contrato.
        'sector_id',
        'sector_name',
        'title',
        'data',
        'attachment_requirements',
        'signer_field_keys',
        'review_status',
        'reviewed_at',
        'signing_data',
        'signing_answered_at',
        'body_snapshot',
        'source_path',
        'source_sha256',
        'status',
        'original_path',
        'original_sha256',
        'frozen_at',
        'final_path',
        'final_sha256',
        'report_path',
        'report_sha256',
        'finalized_at',
        'archive_path',
        'archived_at',
        'validation_code',
        'created_by',
        'created_by_name',
        'canceled_reason',
        'expires_at',
        'govbr_sent_at',
        'govbr_check_id',
        'initials_waived_at',
        // Visto da Gerência na aprovação do contrato (04/11/2026): sai em todas as páginas.
        'approval_initials_path',
        'approval_initials_label',
        'hidden_at',
        'hidden_by',
        'hidden_by_name',
    ];

    /**
     * Default no MODEL, e não só no schema: o documento é consultado pelo
     * status logo depois de criado (a máquina de estados parte dele), e um
     * default que só existe no banco chegaria como null.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $casts = [
        'signature_template_id' => 'integer',
        'sector_id' => 'integer',
        // Origem no módulo Contratos (14/12/2026): nunca apagada.
        'signature_contract_id' => 'integer',
        'template_version' => 'integer',
        'linked_templates' => 'array',
        'signature_layout_id' => 'integer',
        'data' => 'array',
        'attachment_requirements' => 'array',
        'signer_field_keys' => 'array',
        'reviewed_at' => 'datetime',
        'signing_data' => 'array',
        'signing_answered_at' => 'datetime',
        'frozen_at' => 'datetime',
        'finalized_at' => 'datetime',
        'archived_at' => 'datetime',
        'expires_at' => 'datetime',
        'created_by' => 'integer',
        'govbr_sent_at' => 'datetime',
        'govbr_check_id' => 'integer',
        'initials_waived_at' => 'datetime',
        'hidden_at' => 'datetime',
        'hidden_by' => 'integer',
    ];

    /**
     * @return BelongsTo<SignatureTemplate, SignatureDocument>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SignatureTemplate::class, 'signature_template_id');
    }

    /** O composto já montado (ver `effectiveTemplate`). */
    private ?SignatureTemplate $effectiveTemplateCache = null;

    /**
     * O modelo que vale para ESTE documento: o próprio modelo, ou — quando ele
     * exige outros (modelo vinculado) — o composto com os textos, campos,
     * partes e regras de todos, nas versões gravadas na criação
     * (`linked_templates`: raiz => versão).
     *
     * Toda regra do documento (campos, partes, foto, visto, identidade,
     * anexos, revisão, texto) é lida daqui — nunca de `template` direto.
     * Só o nome e a versão "do documento" continuam sendo os de X.
     */
    public function effectiveTemplate(): ?SignatureTemplate
    {
        $modelo = $this->template;

        if (!$modelo || empty($this->linked_templates)) {
            return $modelo;
        }

        if ($this->effectiveTemplateCache?->id !== $modelo->id) {
            $this->effectiveTemplateCache = $modelo->composed(array_map('intval', $this->linked_templates));
        }

        return $this->effectiveTemplateCache;
    }

    /**
     * Os modelos vinculados que entraram neste documento, para as telas e o
     * manifesto: "Termo de uso (versão 2)".
     *
     * @return array<int, string>
     */
    public function linkedTemplateLabels(): array
    {
        return array_map(
            fn(array $p) => $p['name'] . ' (versão ' . $p['version'] . ')',
            $this->effectiveTemplate()?->composedParts ?? [],
        );
    }

    /**
     * O papel timbrado vigente quando o documento foi congelado. Null para
     * documento congelado sem papel timbrado — sai com o cabeçalho padrão,
     * para sempre, mesmo que a empresa cadastre um depois.
     *
     * @return BelongsTo<SignatureLayout, SignatureDocument>
     */
    public function layout(): BelongsTo
    {
        return $this->belongsTo(SignatureLayout::class, 'signature_layout_id');
    }

    /**
     * @return HasMany<SignatureSigner>
     */
    public function signers(): HasMany
    {
        return $this->hasMany(SignatureSigner::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Arquivado da lista ("Arquivar" na tela do documento). É só exibição:
     * não mexe no status nem na trilha. Não confundir com `archived_at`, que é
     * a cópia no FTP.
     */
    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /** Lista padrão sem os arquivados; `$arquivados` = só os arquivados. */
    public function scopeHidden($query, bool $arquivados = true)
    {
        return $arquivados ? $query->whereNotNull('hidden_at') : $query->whereNull('hidden_at');
    }

    /**
     * Busca da lista de documentos. Cada palavra digitada precisa aparecer em
     * algum lugar — "maria piscina" acha o termo da piscina da Maria —, e cada
     * uma pode vir de um campo diferente: título, nome do modelo, código de
     * validação (inteiro ou um pedaço), quem gerou, nome ou e-mail de um
     * signatário, nome ou CNPJ de uma parte do contrato. Palavra com 3 dígitos
     * ou mais também procura no CPF, como pedaço: "247" acha "529.982.247-25".
     * A pontuação do CPF e do CNPJ não atrapalha. O número do contrato vale em
     * qualquer grafia: "cte3/26", "CT-e-3/26", "ct-e 3" (e os antigos "ctl 3").
     *
     * Acento e maiúscula: o MySQL compara pela collation (`utf8mb4_unicode_ci`
     * ignora os dois).
     */
    public function scopeSearch($query, ?string $busca)
    {
        [$busca, $numero] = SignatureContract::splitNumberSearch($busca);

        // Pelo contrato de origem também: o documento que o contrato já soltou (14/12/2026).
        $query->when($numero, fn($q) => $q->where(fn($o) => $o
            ->whereHas('originContract', fn($c) => $c->where('number', 'like', $numero))
            ->orWhereHas('contract', fn($c) => $c->where('number', 'like', $numero))));

        $termos = preg_split('/\s+/u', $busca, -1, PREG_SPLIT_NO_EMPTY);

        foreach (array_slice($termos, 0, 8) as $termo) {
            $like = '%' . addcslashes($termo, '%_\\') . '%';
            $digitos = Cpf::digits($termo);
            // "529.982.247-25" é um termo só e conta como número; "ap12" não.
            $soNumero = $digitos !== '' && preg_match('/^[\d.\-\/]+$/', $termo);

            $query->where(function ($q) use ($like, $termo, $digitos, $soNumero) {
                $q->where('title', 'like', $like)
                    ->orWhere('validation_code', 'like', '%' . mb_strtoupper(addcslashes($termo, '%_\\')) . '%')
                    ->orWhere('created_by_name', 'like', $like)
                    ->orWhereHas('template', fn($t) => $t->where('name', 'like', $like))
                    ->orWhereHas('contract', fn($c) => $c->where('parties_search', 'like', $like)
                        ->when($soNumero && strlen($digitos) >= 3, fn($d) => $d->orWhere('parties_search', 'like', '%' . $digitos . '%')))
                    ->orWhereHas('originContract', fn($c) => $c->where('parties_search', 'like', $like)
                        ->when($soNumero && strlen($digitos) >= 3, fn($d) => $d->orWhere('parties_search', 'like', '%' . $digitos . '%')))
                    ->orWhereHas('signers', function ($s) use ($like, $digitos, $soNumero) {
                        $s->where(function ($s) use ($like, $digitos, $soNumero) {
                            $s->where('name', 'like', $like)->orWhere('email', 'like', $like);

                            if ($soNumero && strlen($digitos) >= 3) {
                                $s->orWhere('cpf', 'like', '%' . $digitos . '%');
                            }
                        });
                    });
            });
        }

        return $query;
    }

    /**
     * @return HasMany<SignatureAuditEvent>
     */
    public function auditEvents(): HasMany
    {
        return $this->hasMany(SignatureAuditEvent::class)->orderBy('id');
    }

    /**
     * PDFs assinados pelo gov.br enviados para conferência, o mais recente
     * primeiro.
     *
     * @return HasMany<SignatureGovbrCheck>
     */
    /**
     * @return HasMany<SignatureAttachment>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(SignatureAttachment::class)->orderBy('id');
    }

    /**
     * Os anexos pedidos: os do modelo, depois os deste documento. Cada item
     * diz de onde veio (`origin`: modelo ou documento).
     *
     * @return array<int, array{key: string, label: string, required: bool, origin: string}>
     */
    public function attachmentRequirements(): array
    {
        $doModelo = array_map(
            fn(array $item) => $item + ['origin' => 'modelo'],
            $this->effectiveTemplate()?->declaredAttachments() ?? [],
        );

        $doDocumento = collect($this->attachment_requirements ?? [])
            ->filter(fn($a) => ($a['key'] ?? '') !== '' && ($a['label'] ?? '') !== '')
            ->map(fn($a) => [
                'key' => (string) $a['key'],
                'label' => (string) $a['label'],
                'required' => (bool) ($a['required'] ?? false),
                'origin' => 'documento',
            ])
            ->values()
            ->all();

        return array_merge($doModelo, $doDocumento);
    }

    /**
     * Os rótulos dos anexos OBRIGATÓRIOS que ainda não têm arquivo — o que
     * trava o congelamento.
     *
     * @return array<int, string>
     */
    public function missingAttachments(): array
    {
        $enviados = $this->attachments()->pluck('requirement_key')->filter()->unique()->all();

        return collect($this->attachmentRequirements())
            ->filter(fn(array $item) => $item['required'] && !in_array($item['key'], $enviados, true))
            ->pluck('label')
            ->values()
            ->all();
    }

    /**
     * A conferência das respostas do tablet pelo atendente, em ordem.
     *
     * @return HasMany<SignatureAnswerCheck>
     */
    public function answerChecks(): HasMany
    {
        return $this->hasMany(SignatureAnswerCheck::class)->orderBy('id');
    }

    public function govbrChecks(): HasMany
    {
        return $this->hasMany(SignatureGovbrCheck::class)->orderByDesc('id');
    }

    /**
     * As revisões internas, a mais recente primeiro.
     *
     * @return HasMany<SignatureReview>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(SignatureReview::class)->orderByDesc('id');
    }

    /**
     * Quando o documento fica disponível para revisão: o começo do dia
     * seguinte à conclusão. Null enquanto não concluído.
     */
    public function reviewAvailableAt(): ?\Illuminate\Support\Carbon
    {
        return $this->finalized_at?->copy()->addDay()->startOfDay();
    }

    /**
     * O termo de menores deste documento, quando ele veio do autoatendimento.
     *
     * @return HasOne<SignatureMinorAuthorization>
     */
    public function minorAuthorization(): HasOne
    {
        return $this->hasOne(SignatureMinorAuthorization::class);
    }

    /**
     * Termo de menores: assinado no autoatendimento, sem atendente — e fora da
     * revisão interna, por decisão do clube.
     */
    public function isMinorTerm(): bool
    {
        return $this->relationLoaded('minorAuthorization')
            ? $this->minorAuthorization !== null
            : $this->minorAuthorization()->exists();
    }

    /**
     * O contrato de que este documento é o documento ATUAL (Assinaturas →
     * Contratos). Reaberto ou recusado, o contrato solta o documento: para
     * saber de onde ele veio, use `originContract` / `isContract`.
     *
     * @return HasOne<SignatureContract>
     */
    public function contract(): HasOne
    {
        return $this->hasOne(SignatureContract::class, 'signature_document_id');
    }

    /**
     * O contrato que gerou este documento, para sempre (14/12/2026). Nulo se o
     * contrato foi excluído — a origem (`signature_contract_id`) continua.
     *
     * @return BelongsTo<SignatureContract, SignatureDocument>
     */
    public function originContract(): BelongsTo
    {
        return $this->belongsTo(SignatureContract::class, 'signature_contract_id');
    }

    /**
     * Veio de um contrato: a Gerência já validou, ele fica fora da revisão
     * interna (decisão do usuário, 30/10/2026) e só aparece no módulo
     * Contratos (14/12/2026).
     */
    public function isContract(): bool
    {
        if ($this->signature_contract_id !== null) {
            return true;
        }

        return $this->relationLoaded('contract')
            ? $this->contract !== null
            : $this->contract()->exists();
    }

    /**
     * Os documentos do módulo Contratos: gerados de um contrato, mesmo os que
     * o contrato já soltou (cancelados, recusados) ou de contrato excluído.
     */
    public function scopeFromContracts($query)
    {
        return $query->where(fn($q) => $q->whereNotNull('signature_contract_id')->orWhereHas('contract'));
    }

    /** O inverso: os documentos do módulo Assinaturas (14/12/2026). */
    public function scopeOutsideContracts($query)
    {
        return $query->whereNull('signature_contract_id')->whereDoesntHave('contract');
    }

    /**
     * Os documentos do módulo Assinaturas que a pessoa alcança: os dos setores
     * dela; com acesso total, todos (e os sem setor). Mesma régua da
     * SignatureDocumentPolicy. Documento de contrato: `contractsVisibleTo`.
     */
    public function scopeVisibleTo($query, User $user)
    {
        return app(\App\Services\Signature\SignatureSectors::class)->seesAll($user)
            ? $query
            : $query->whereIn('sector_id', $user->sectorIds() ?: [0]);
    }

    /**
     * Na aba Assinaturas de Contratos, os documentos que a pessoa enxerga: os
     * dos contratos do setor dela (todos para a Gerência). Documento de
     * contrato já excluído só a Gerência vê.
     *
     * @param  array<int, int>  $sectorIds
     */
    public function scopeContractsVisibleTo($query, array $sectorIds, bool $management)
    {
        return $query->fromContracts()->where(function ($q) use ($sectorIds, $management) {
            $q->whereHas('originContract', fn($c) => $c->visibleTo($sectorIds, $management))
                ->orWhereHas('contract', fn($c) => $c->visibleTo($sectorIds, $management));

            if ($management) {
                $q->orWhere(fn($o) => $o->whereNotNull('signature_contract_id')->whereDoesntHave('originContract'));
            }
        });
    }

    /** Fora da revisão interna: termo de menores e contrato. */
    public function skipsReview(): bool
    {
        return $this->isMinorTerm() || $this->isContract();
    }

    /** Concluído e ainda sem revisão "em ordem": está na fila. */
    public function awaitsReview(): bool
    {
        return $this->status === self::STATUS_FINALIZED
            && $this->review_status !== SignatureReview::RESULT_OK
            && !$this->skipsReview();
    }

    /** Mesma regra de `awaitsReview`, em consulta. */
    public function scopeAwaitingReview($query)
    {
        return $query
            ->where('status', self::STATUS_FINALIZED)
            ->whereDoesntHave('minorAuthorization')
            ->outsideContracts()
            ->where(fn($q) => $q->whereNull('review_status')
                ->orWhere('review_status', '!=', SignatureReview::RESULT_OK));
    }

    /** O inverso de `scopeAwaitingReview`: os que a tela mostra como "Finalizado". */
    public function scopeReviewSettled($query)
    {
        return $query
            ->where('status', self::STATUS_FINALIZED)
            ->where(fn($q) => $q->where('review_status', SignatureReview::RESULT_OK)
                ->orWhereHas('minorAuthorization')
                ->orWhereNotNull('signature_contract_id')
                ->orWhereHas('contract'));
    }

    public function reviewStatusLabel(): string
    {
        if ($this->status !== self::STATUS_FINALIZED || $this->skipsReview()) {
            return 'Não se aplica';
        }

        return match ($this->review_status) {
            SignatureReview::RESULT_OK => 'Revisado',
            SignatureReview::RESULT_ISSUES => 'Revisado com pendência',
            default => 'Aguardando revisão',
        };
    }

    /**
     * Quem acompanhou a assinatura deste documento: quem o gerou, quem gerou
     * algum QR, quem enviou convite ou conferiu arquivo do gov.br. Nenhum
     * deles revisa (salvo com a permissão de coordenação).
     *
     * @return array<int, int>
     */
    public function involvedUserIds(): array
    {
        $signatarios = $this->signers()->pluck('id');

        $ids = collect([$this->created_by])
            ->merge(SignatureRequest::whereIn('signature_signer_id', $signatarios)->pluck('created_by'))
            ->merge(SignatureGovbrInvite::whereIn('signature_signer_id', $signatarios)->pluck('sent_by'))
            ->merge($this->govbrChecks()->pluck('checked_by'));

        return $ids->filter()->map(fn($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * A conferência do gov.br cujo arquivo é o PDF final — o que voltou com
     * todas as assinaturas.
     *
     * @return BelongsTo<SignatureGovbrCheck, SignatureDocument>
     */
    public function govbrFinalCheck(): BelongsTo
    {
        return $this->belongsTo(SignatureGovbrCheck::class, 'govbr_check_id');
    }

    /**
     * O arquivo que o PRÓXIMO signatário assina pelo gov.br: o devolvido pela
     * última conferência que registrou assinatura — as assinaturas se somam
     * no mesmo PDF. Sem nenhuma ainda, o original.
     *
     * @return array{path: string, check: ?SignatureGovbrCheck}
     */
    public function govbrFileToSign(): array
    {
        $ultima = $this->govbrChecks()->get()
            ->first(fn(SignatureGovbrCheck $c) => $c->valid && $c->concludedNames() !== []);

        return $ultima
            ? ['path' => $ultima->file_path, 'check' => $ultima]
            : ['path' => (string) $this->original_path, 'check' => null];
    }

    /** Preparado para o gov.br: assina-se por lá, e o tablet não libera mais. */
    public function isGovbr(): bool
    {
        return $this->govbr_sent_at !== null;
    }

    /**
     * Este documento pede visto em todas as páginas?
     *
     * O visto é regra do modelo, mas é dispensado no documento que vai ao
     * gov.br (`initials_waived_at`): a assinatura de lá cobre o arquivo
     * inteiro, e o visto só existe no tablet. Quem desenha a faixa, carimba as
     * caixas ou cobra a rubrica pergunta AQUI — nunca direto ao modelo.
     */
    public function requiresInitials(): bool
    {
        return (bool) $this->effectiveTemplate()?->requires_initials && $this->initials_waived_at === null;
    }

    /** O modelo pedia visto e ele foi dispensado neste documento (gov.br). */
    public function initialsWaived(): bool
    {
        return $this->initials_waived_at !== null;
    }

    /**
     * Por que este documento não pode ser assinado pelo gov.br. null = pode.
     *
     * O gov.br assina o PDF como ele está: o que o tablet acrescenta na hora
     * (respostas de quem assina) não tem como entrar. O visto do modelo NÃO
     * barra: ao preparar, ele é dispensado neste documento
     * (`GovbrCheckService::prepare`). E um documento é assinado por um caminho
     * só — a assinatura do tablet vai num PDF re-renderizado, a do gov.br no
     * arquivo original, e não há um arquivo que contenha as duas.
     */
    public function govbrBlockReason(): ?string
    {
        if (!$this->isFrozen()) {
            return 'Congele o documento antes: é o congelamento que gera o PDF a ser assinado.';
        }

        if ($this->status !== self::STATUS_AWAITING_SIGNATURE) {
            return 'Documento em ' . $this->statusLabelInline() . ': não há assinatura a colher.';
        }

        if ($this->signerFields() !== []) {
            return 'Há campos marcados para perguntar a quem assina, e as perguntas só existem no tablet: este '
                . 'documento só pode ser assinado no balcão. Para o gov.br, o atendente preenche esses campos.';
        }

        $peloTablet = $this->signers()
            ->where('status', SignatureSigner::STATUS_SIGNED)
            ->whereNull('govbr_check_id')
            ->exists();

        if ($peloTablet) {
            return 'Já há assinatura no tablet neste documento: os demais signatários assinam no tablet também.';
        }

        return null;
    }

    /**
     * A situação que a tela mostra. "Finalizado" só depois da revisão interna
     * em ordem (decisão do usuário, 30/10/2026); até lá, `Assinado*`. Termo de
     * menores e contrato não passam pela revisão e vão direto a "Finalizado".
     */
    public function statusLabel(): string
    {
        if ($this->awaitsAttachments()) {
            return self::LABEL_AWAITING_ATTACHMENTS;
        }

        if ($this->awaitsReview()) {
            return self::LABEL_AWAITING_REVIEW;
        }

        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Todos assinaram, mas o PDF final espera um anexo obrigatório. */
    public function awaitsAttachments(): bool
    {
        return $this->status === self::STATUS_SIGNED && $this->missingAttachments() !== [];
    }

    /** A situação para ir no meio de uma frase: minúscula e sem o asterisco. */
    public function statusLabelInline(): string
    {
        return mb_strtolower(rtrim($this->statusLabel(), '*'));
    }

    /**
     * Documento PRONTO, enviado em PDF: entra na íntegra, e o sistema só
     * carimba assinatura e visto por cima. Não tem texto de modelo.
     */
    public function isUploaded(): bool
    {
        return $this->source_path !== null;
    }

    /** Congelado: texto, dados e PDF original não mudam mais. */
    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::STATUS_OPEN, true);
    }

    /**
     * Por que este documento não pode mais ser editado. Devolve null quando a
     * edição é permitida — o mesmo formato de `releaseBlockReason()` dos
     * contratos de freelancer, para a tela e a rota darem a MESMA resposta.
     */
    public function editBlockReason(): ?string
    {
        if ($this->isFrozen()) {
            return 'Documento já congelado: o texto e os dados não mudam mais. '
                . 'Para corrigir algo, cancele e gere um novo documento.';
        }

        if ($this->status !== self::STATUS_DRAFT) {
            return 'Documento em ' . $this->statusLabelInline() . ': não pode ser editado.';
        }

        return null;
    }

    /**
     * O primeiro signatário pendente, pela ordem da lista. Não há ordem
     * obrigatória: é só a sugestão que as telas trazem marcada.
     */
    public function nextSigner(): ?SignatureSigner
    {
        return $this->signers()
            ->where('status', SignatureSigner::STATUS_PENDING)
            ->first();
    }

    /**
     * Os dados do ato da assinatura ainda podem mudar?
     *
     * Podem enquanto o documento aguarda assinatura e NINGUÉM assinou. A
     * primeira assinatura é a fronteira de verdade: a partir dela existe uma
     * pessoa que leu e assinou aquele texto, e ele não muda mais — nem para o
     * signatário seguinte.
     */
    public function signingDataIsOpen(): bool
    {
        return $this->status === self::STATUS_AWAITING_SIGNATURE
            && !$this->signers()->where('status', SignatureSigner::STATUS_SIGNED)->exists();
    }

    /**
     * O modelo pergunta algo a quem assina e a resposta ainda não veio.
     * Enquanto for assim, o documento não pode ser assinado: o texto que a
     * pessoa leria ainda tem lacunas.
     */
    public function signingFormPending(): bool
    {
        return $this->signing_answered_at === null
            && $this->signerFields() !== [];
    }

    /**
     * As chaves dos campos que o atendente marcou para perguntar a quem assina.
     *
     * @return array<int, string>
     */
    public function signerFieldKeys(): array
    {
        return array_values(array_map('strval', (array) ($this->signer_field_keys ?? [])));
    }

    /**
     * Os campos do modelo, com quem responde cada um NESTE documento: o modelo
     * declara os campos; o atendente decide, no preenchimento, quais vão ao
     * tablet (`ask_signer`). Automático não é perguntado a ninguém.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fieldDefinitions(): array
    {
        $perguntados = $this->signerFieldKeys();

        // Campo restrito ao atendente pelo modelo nunca é perguntado, nem que
        // a chave tenha chegado a `signer_field_keys`.
        return array_map(fn(array $v) => $v + [
            'ask_signer' => !SignatureFieldTypes::isAutomatic($v['type'])
                && !$v['attendant_only']
                && in_array($v['key'], $perguntados, true),
        ], $this->effectiveTemplate()?->declaredVariables() ?? []);
    }

    /**
     * Os campos que o ATENDENTE preenche neste documento.
     *
     * @return array<int, array<string, mixed>>
     */
    public function attendantFields(): array
    {
        return array_values(array_filter(
            $this->fieldDefinitions(),
            fn($v) => !$v['ask_signer'] && !SignatureFieldTypes::isAutomatic($v['type']),
        ));
    }

    /**
     * Os campos que QUEM ASSINA responde, no tablet, antes de ler o documento.
     *
     * @return array<int, array<string, mixed>>
     */
    public function signerFields(): array
    {
        return array_values(array_filter($this->fieldDefinitions(), fn($v) => $v['ask_signer']));
    }

    /**
     * Os campos que o servidor resolve sozinho no ato da assinatura.
     *
     * @return array<int, array<string, mixed>>
     */
    public function automaticFields(): array
    {
        return array_values(array_filter(
            $this->fieldDefinitions(),
            fn($v) => SignatureFieldTypes::isAutomatic($v['type']),
        ));
    }

    /** Todos assinaram? É o que move o documento para `signed`. */
    public function allSignersSigned(): bool
    {
        $signers = $this->relationLoaded('signers') ? $this->signers : $this->signers()->get();

        return $signers->isNotEmpty()
            && $signers->every(fn(SignatureSigner $s) => $s->status === SignatureSigner::STATUS_SIGNED);
    }

    /**
     * Os signatários que NÃO são da diretoria e ainda não assinaram.
     *
     * Enquanto houver algum, o documento não chegou à diretoria: não aparece
     * na lista do diretor no tablet, o diretor não abre, o aviso por e-mail
     * não sai e o convite gov.br ao diretor fica travado (decisão do usuário,
     * 26/10/2026). Contrapartida em consulta: `scopeReleasedToDirectors`.
     *
     * A regra é do módulo Assinaturas. Documento de CONTRATO (módulo
     * Contratos) não tem ordem: o diretor assina quando quiser, antes ou
     * depois dos demais (decisão do usuário, 09/11/2026) — aqui volta vazio.
     *
     * @return \Illuminate\Support\Collection<int, SignatureSigner>
     */
    public function pendingNonDirectors(): \Illuminate\Support\Collection
    {
        if ($this->isContract()) {
            return collect();
        }

        $signers = $this->relationLoaded('signers') ? $this->signers : $this->signers()->get();

        return $signers
            ->filter(fn(SignatureSigner $s) => !$s->isDirector() && $s->status === SignatureSigner::STATUS_PENDING)
            ->values();
    }

    /**
     * Só falta a diretoria assinar: há signatário pendente e todos os
     * pendentes são diretores. Vale também para contrato (que não tem ordem).
     * É quando o documento de Assinaturas fica sem prazo (`noDeadlineReason`).
     */
    public function waitsOnlyForDirectors(): bool
    {
        $signers = $this->relationLoaded('signers') ? $this->signers : $this->signers()->get();
        $pendentes = $signers->where('status', SignatureSigner::STATUS_PENDING);

        return $pendentes->isNotEmpty()
            && $pendentes->every(fn(SignatureSigner $s) => $s->isDirector());
    }

    /**
     * Por que o documento aguarda assinatura SEM prazo. null = tem prazo.
     * Contrato nunca expira (30/12/2026); em Assinaturas, só o que espera
     * apenas a diretoria (13/11/2026). Ver SignatureDeadlineService.
     */
    public function noDeadlineReason(): ?string
    {
        if ($this->isContract()) {
            return 'contrato não expira';
        }

        return $this->waitsOnlyForDirectors() ? 'só falta a diretoria' : null;
    }

    /** Já chegou à diretoria: nenhum signatário de fora dela falta assinar. */
    public function releasedToDirectors(): bool
    {
        return $this->pendingNonDirectors()->isEmpty();
    }

    /**
     * Mesma regra de `releasedToDirectors`, em consulta. "De fora da diretoria"
     * é sem área ou sem usuário — o inverso de `SignatureSigner::isDirector`.
     * Documento de contrato sempre passa (não tem ordem, 09/11/2026).
     */
    public function scopeReleasedToDirectors($query)
    {
        return $query->where(fn($q) => $q
            ->whereHas('contract')
            ->orWhereDoesntHave('signers', fn($s) => $s
                ->where('status', SignatureSigner::STATUS_PENDING)
                ->where(fn($q) => $q->whereNull('director_area_id')->orWhereNull('user_id'))));
    }

    /**
     * Os signatários como vão para a tela de QUEM VAI ASSINAR — tablet,
     * Assinatura da Diretoria (um a um e lote) e link remoto. Decisão do
     * usuário, 09/11/2026: todos têm ciência de quem já assinou.
     *
     * Nome, qualidade em que assina e a situação — o que já sai impresso no
     * documento. Nada de CPF, e-mail, telefone ou foto.
     *
     * @return array<int, array{name: string, role: string, me: bool, signed: bool, signed_at: ?string, status: string}>
     */
    public function readerSigners(?int $currentSignerId = null): array
    {
        return $this->signers()->get()
            ->map(fn(SignatureSigner $s) => [
                'name' => $s->name,
                'role' => $s->capacityLabel(),
                'me' => $s->id === $currentSignerId,
                'signed' => $s->status === SignatureSigner::STATUS_SIGNED,
                'signed_at' => $s->signed_at?->toIso8601String(),
                'status' => $s->statusLabel(),
            ])
            ->values()
            ->all();
    }

    /**
     * Os signatários como vão para a página PÚBLICA de validação: nome e CPF
     * mascarado, e nada mais. Sem foto, sem traço, sem contato.
     *
     * @return array<int, array{name: string, cpf: string, status: string, signed_at: ?string, via: ?string}>
     */
    public function publicSigners(): array
    {
        return $this->signers()->get()
            ->map(fn(SignatureSigner $s) => [
                'name' => $s->name,
                'cpf' => Cpf::mask($s->cpf),
                'status' => $s->statusLabel(),
                'signed_at' => $s->signed_at?->format('d/m/Y H:i'),
                // Por onde assinou — o gov.br diz mais a quem valida que "assinou".
                'via' => $s->status === SignatureSigner::STATUS_SIGNED
                    ? ($s->signedViaGovbr() ? 'gov.br' : 'tablet')
                    : null,
            ])
            ->all();
    }
}
