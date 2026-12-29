<?php

namespace App\Models;

use App\Services\Signature\SignatureFieldTypes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modelo de documento — o texto que o tablet exibe, com as variáveis que o
 * atendente preenche.
 *
 * Versionado por linha: `newVersion()` cria a versão seguinte e desativa a
 * anterior. Nunca se edita uma linha que já gerou documento — é isso que faz
 * um termo assinado em março continuar sendo o termo de março.
 *
 * @property int $id
 * @property int $root_id
 * @property int $version
 * @property string $body_html
 * @property bool $active
 */
class SignatureTemplate extends Model
{
    use HasFactory;

    public const IDENTITY_PARTIAL = 'partial';
    public const IDENTITY_FULL = 'full';
    public const IDENTITY_NONE = 'none';
    /** Código de 6 números enviado ao e-mail do signatário, digitado no tablet. */
    public const IDENTITY_EMAIL = 'email';

    public const IDENTITY_CHECKS = [
        self::IDENTITY_PARTIAL => 'Quatro primeiros dígitos do CPF',
        self::IDENTITY_FULL => 'CPF completo',
        self::IDENTITY_EMAIL => 'Código enviado por e-mail',
        self::IDENTITY_NONE => 'Sem conferência',
    ];

    protected $fillable = [
        'root_id',
        'version',
        'name',
        'description',
        'body_html',
        'variables',
        'parties',
        'attachments',
        'review_items',
        'linked_templates',
        'signature_placeholder',
        'signature_position',
        'requires_photo',
        'requires_initials',
        'identity_check',
        'retention_months',
        'active',
        'single_use',
        'created_by',
    ];

    /**
     * Modelo COMPOSTO (X + modelos vinculados), montado em memória pelo
     * LinkedTemplateComposer. Nunca é gravado — ver `booted()`.
     */
    public bool $composite = false;

    /**
     * Num composto, as versões dos modelos vinculados que entraram, na ordem.
     *
     * @var array<int, array{id: int, root_id: int, name: string, version: int}>
     */
    public array $composedParts = [];

    /** @var array<int, string> */
    public array $compositionProblems = [];

    /**
     * Defaults no MODEL, e não só no schema: o código lê `version` logo depois
     * de criar o modelo (para gravá-la no documento), e um default que só
     * existe no banco chega como null na instância recém-criada.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'version' => 1,
        'active' => true,
        'requires_photo' => true,
        'requires_initials' => false,
        'single_use' => false,
        'identity_check' => self::IDENTITY_PARTIAL,
        'signature_placeholder' => '[[assinatura]]',
    ];

    protected $casts = [
        'root_id' => 'integer',
        'version' => 'integer',
        'variables' => 'array',
        'parties' => 'array',
        'attachments' => 'array',
        'review_items' => 'array',
        'linked_templates' => 'array',
        'signature_position' => 'array',
        'requires_photo' => 'boolean',
        'requires_initials' => 'boolean',
        'retention_months' => 'integer',
        'active' => 'boolean',
        'single_use' => 'boolean',
        'created_by' => 'integer',
    ];

    /**
     * A primeira versão de um modelo aponta para si mesma. Feito aqui, e não
     * na migration, porque o id só existe depois da inserção — e um segundo
     * save() é barato num evento que acontece uma vez por modelo.
     */
    protected static function booted(): void
    {
        // O composto é uma leitura: gravá-lo criaria um modelo que ninguém escreveu.
        static::saving(fn(SignatureTemplate $template) => !$template->composite);

        static::created(function (SignatureTemplate $template) {
            if ($template->root_id === null) {
                $template->forceFill(['root_id' => $template->id])->saveQuietly();
            }
        });
    }

    /**
     * @return HasMany<SignatureDocument>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(SignatureDocument::class);
    }

    /**
     * Os setores que usam este modelo (29/12/2026), pela RAIZ: valem para todas
     * as versões, e revisar o texto não mexe neles. Sem setor, só quem tem
     * acesso total o vê. A régua é do SignatureSectors.
     *
     * @return BelongsToMany<Sector>
     */
    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(Sector::class, 'signature_template_sectors', 'template_root_id', 'sector_id', 'root_id', 'id')
            ->orderBy('sectors.name');
    }

    /** @return array<int, int> */
    public function sectorIds(): array
    {
        return $this->sectors->pluck('id')->map(fn($id) => (int) $id)->all();
    }

    /** Os modelos que a pessoa usa — SignatureSectors::usesTemplate, em consulta. */
    public function scopeUsableBy($query, User $user)
    {
        return app(\App\Services\Signature\SignatureSectors::class)->seesAll($user)
            ? $query
            : $query->whereHas('sectors', fn($s) => $s->whereIn('sectors.id', $user->sectorIds() ?: [0]));
    }

    /** Todas as versões deste modelo, da mais nova para a mais antiga. */
    public function versions()
    {
        return static::where('root_id', $this->root_id ?? $this->id)->orderByDesc('version');
    }

    /** A versão vigente do modelo — a que a tela do atendente oferece. */
    public function currentVersion(): self
    {
        return static::where('root_id', $this->root_id ?? $this->id)
            ->orderByDesc('version')
            ->first() ?? $this;
    }

    /**
     * Cria a versão seguinte com os campos alterados e desativa esta.
     *
     * Devolve a linha nova. A antiga continua existindo, inativa: é para onde
     * os documentos já criados apontam.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newVersion(array $attributes, ?int $userId = null): self
    {
        $root = $this->root_id ?? $this->id;

        $next = static::where('root_id', $root)->max('version') + 1;

        $novo = static::create(array_merge(
            $this->only([
                'name',
                'description',
                'body_html',
                'variables',
                'parties',
                'attachments',
                'review_items',
                'linked_templates',
                'signature_placeholder',
                'signature_position',
                'requires_photo',
                'requires_initials',
                'identity_check',
                'retention_months',
            ]),
            $attributes,
            [
                'root_id' => $root,
                'version' => $next,
                'active' => true,
                'created_by' => $userId,
            ],
        ));

        static::where('root_id', $root)
            ->where('id', '!=', $novo->id)
            ->update(['active' => false]);

        return $novo;
    }

    /**
     * Os modelos que todo documento deste exige junto (sentido único: quem
     * assina este assina também aqueles). Cada item: a raiz do modelo exigido
     * e a correspondência feita no ato de vincular — ver
     * LinkedTemplateComposer.
     *
     * @return array<int, array{root_id: int, fields: array<string, ?string>, parties: array<string, string>}>
     */
    public function declaredLinks(): array
    {
        return collect($this->linked_templates ?? [])
            ->filter(fn($l) => is_array($l) && (int) ($l['root_id'] ?? 0) > 0)
            ->map(fn(array $l) => [
                'root_id' => (int) $l['root_id'],
                'fields' => collect((array) ($l['fields'] ?? []))
                    ->mapWithKeys(fn($alvo, $chave) => [(string) $chave => $alvo === null || $alvo === '' ? null : (string) $alvo])
                    ->all(),
                'parties' => collect((array) ($l['parties'] ?? []))
                    ->filter(fn($alvo) => is_string($alvo) && $alvo !== '')
                    ->mapWithKeys(fn($alvo, $chave) => [(string) $chave => $alvo])
                    ->all(),
            ])
            ->unique('root_id')
            ->values()
            ->all();
    }

    /**
     * Este modelo com os vinculados dentro (texto, campos, partes e regras).
     * Sem vínculo, ele mesmo.
     *
     * @param  array<int|string, int>|null  $versions  raiz => versão (a do documento); null = as ativas de agora
     */
    public function composed(?array $versions = null): self
    {
        return app(\App\Services\Signature\LinkedTemplateComposer::class)->compose($this, $versions);
    }

    /** Já gerou documento? Modelo usado não é apagado, é desativado. */
    public function inUse(): bool
    {
        $raiz = (int) ($this->root_id ?? $this->id);

        // Também conta o documento de OUTRO modelo que levou este junto
        // (modelo vinculado): o mapa raiz => versão é gravado como
        // {"raiz":versão}, e apagar a versão mudaria as regras dele.
        return static::where('root_id', $raiz)->whereHas('documents')->exists()
            || SignatureDocument::where('linked_templates', 'like', '%"' . $raiz . '":%')->exists();
    }

    /**
     * As partes que assinam este modelo — "Contratante", "Contratado".
     *
     * Cada uma tem o seu lugar no texto (`[[assinatura:contratante]]`) e o
     * rótulo que sai impresso sob o nome de quem assina por ela. Vazio para o
     * modelo de sempre: um `[[assinatura]]` só, com todos os signatários.
     *
     * `director_area_id`: a parte é assinada por uma área da diretoria, e o
     * documento já nasce com o titular dela escolhido (Assinatura Diretoria).
     *
     * `lara_user_id` (09/11/2026): a parte é assinada por um usuário do Lara, e
     * o documento já nasce com ele escolhido (o atendente pode trocar). Uma
     * parte não traz os dois: a área da diretoria vale primeiro.
     *
     * @return array<int, array{key: string, label: string, director_area_id: ?int, lara_user_id: ?int}>
     */
    public function declaredParties(): array
    {
        return collect($this->parties ?? [])
            ->map(fn($p) => [
                'key' => (string) ($p['key'] ?? ''),
                'label' => (string) ($p['label'] ?? ($p['key'] ?? '')),
                'director_area_id' => !empty($p['director_area_id']) ? (int) $p['director_area_id'] : null,
                'lara_user_id' => empty($p['director_area_id']) && !empty($p['lara_user_id']) ? (int) $p['lara_user_id'] : null,
            ])
            ->filter(fn($p) => $p['key'] !== '')
            ->values()
            ->all();
    }

    /**
     * O que a revisão interna confere neste modelo ("Cadastro atualizado",
     * "Pagamento lançado"). Ver SignatureReviewService.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function declaredReviewItems(): array
    {
        return collect($this->review_items ?? [])
            ->filter(fn($i) => ($i['key'] ?? '') !== '' && ($i['label'] ?? '') !== '')
            ->map(fn($i) => ['key' => (string) $i['key'], 'label' => (string) $i['label']])
            ->values()
            ->all();
    }

    /**
     * Os anexos que este modelo pede — identidade, comprovante. Cada item tem
     * chave, rótulo e se é obrigatório. Ver SignatureAttachmentService.
     *
     * @return array<int, array{key: string, label: string, required: bool}>
     */
    public function declaredAttachments(): array
    {
        return collect($this->attachments ?? [])
            ->filter(fn($a) => ($a['key'] ?? '') !== '' && ($a['label'] ?? '') !== '')
            ->map(fn($a) => [
                'key' => (string) $a['key'],
                'label' => (string) $a['label'],
                'required' => (bool) ($a['required'] ?? false),
            ])
            ->values()
            ->all();
    }

    /** O marcador de uma parte no texto. */
    public static function partyPlaceholder(string $key): string
    {
        return '[[assinatura:' . $key . ']]';
    }

    /**
     * As variáveis declaradas, normalizadas — os formulários do atendente e do
     * tablet são montados a partir disto.
     *
     * Um modelo gravado antes de os campos terem tipo só traz chave, rótulo e
     * obrigatoriedade: vale como texto — que é exatamente o que ele era.
     *
     * Quem responde cada campo (atendente ou quem assina) NÃO é do modelo: é
     * marcado no preenchimento de cada documento — ver
     * `SignatureDocument::fieldDefinitions()`. Um `ask_signer` antigo que
     * tenha ficado no JSON não é lido.
     *
     * `attendant_only`: o modelo restringe o campo ao atendente — ele nunca
     * vai ao tablet nem ao link remoto, nem que o atendente queira.
     *
     * @return array<int, array{
     *     key: string, label: string, required: bool, type: string,
     *     question: string, options: array<int, string>, attendant_only: bool
     * }>
     */
    public function declaredVariables(): array
    {
        return collect($this->variables ?? [])
            ->map(function ($v) {
                $rotulo = (string) ($v['label'] ?? ($v['key'] ?? ''));
                $tipo = SignatureFieldTypes::exists($v['type'] ?? null) ? $v['type'] : SignatureFieldTypes::TEXT;

                return [
                    'key' => (string) ($v['key'] ?? ''),
                    'label' => $rotulo,
                    'required' => (bool) ($v['required'] ?? false),
                    'type' => $tipo,
                    'attendant_only' => (bool) ($v['attendant_only'] ?? false)
                        && !SignatureFieldTypes::isAutomatic($tipo),
                    // Como perguntar, se o atendente mandar o campo ao tablet.
                    // Sem pergunta escrita, a pergunta é o rótulo.
                    'question' => trim((string) ($v['question'] ?? '')) ?: $rotulo,
                    'options' => SignatureFieldTypes::hasOptions($tipo)
                        ? array_values(array_map('strval', (array) ($v['options'] ?? [])))
                        : [],
                ];
            })
            ->filter(fn($v) => $v['key'] !== '')
            ->values()
            ->all();
    }

    /**
     * Os campos que ALGUÉM preenche — o atendente, ou quem assina quando o
     * atendente os marca para perguntar no tablet. Só os automáticos ficam de
     * fora.
     *
     * @return array<int, array<string, mixed>>
     */
    public function manualFields(): array
    {
        return array_values(array_filter(
            $this->declaredVariables(),
            fn($v) => !SignatureFieldTypes::isAutomatic($v['type']),
        ));
    }

    /**
     * Os campos que o servidor resolve sozinho no ato da assinatura.
     *
     * @return array<int, array<string, mixed>>
     */
    public function automaticFields(): array
    {
        return array_values(array_filter(
            $this->declaredVariables(),
            fn($v) => SignatureFieldTypes::isAutomatic($v['type']),
        ));
    }
}
