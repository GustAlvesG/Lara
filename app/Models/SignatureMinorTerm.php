<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * O termo de menores de UM evento: o modelo do documento e o período em que o
 * tablet de autoatendimento aceita termos novos.
 *
 * Um vigente por vez — o cadastro recusa períodos que se sobrepõem, e por isso
 * o tablet nunca pergunta "qual evento". Ver MinorTermService.
 *
 * @property int $id
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property bool $active
 */
class SignatureMinorTerm extends Model
{
    protected $fillable = [
        'name',
        'signature_template_id',
        'companion_template_id',
        // O setor dos documentos deste termo (29/12/2026).
        'sector_id',
        'sector_name',
        'starts_on',
        'ends_on',
        'active',
        'online_enabled',
        'online_code',
        'online_opens_on',
        'created_by',
        'created_by_name',
    ];

    protected $attributes = [
        'active' => true,
        'online_enabled' => false,
    ];

    protected $casts = [
        'signature_template_id' => 'integer',
        'companion_template_id' => 'integer',
        'sector_id' => 'integer',
        'online_enabled' => 'boolean',
        'online_opens_on' => 'date',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'active' => 'boolean',
        'created_by' => 'integer',
    ];

    /**
     * O modelo escolhido no cadastro (a raiz das versões). O documento sai da
     * versão vigente no momento — ver `currentTemplate()`.
     *
     * @return BelongsTo<SignatureTemplate, SignatureMinorTerm>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(SignatureTemplate::class, 'signature_template_id');
    }

    /** A versão do modelo que o próximo documento usa. */
    public function currentTemplate(): ?SignatureTemplate
    {
        return $this->template?->currentVersion();
    }

    /**
     * O modelo do termo com ACOMPANHANTE autorizado (18/12/2026): o pai ou a
     * mãe autoriza o menor a vir com outro adulto, e o documento tem duas
     * assinaturas. Sem ele, o termo do evento não oferece acompanhante.
     *
     * @return BelongsTo<SignatureTemplate, SignatureMinorTerm>
     */
    public function companionTemplate(): BelongsTo
    {
        return $this->belongsTo(SignatureTemplate::class, 'companion_template_id');
    }

    /** A versão do modelo de acompanhante que o próximo documento usa. */
    public function currentCompanionTemplate(): ?SignatureTemplate
    {
        return $this->companionTemplate?->currentVersion();
    }

    public function offersCompanion(): bool
    {
        return $this->companion_template_id !== null;
    }

    /**
     * O link fixo do evento no site (o Lara é só rede interna). Vazio sem o
     * endereço do site configurado ou sem o código.
     */
    public function onlineUrl(): ?string
    {
        $site = (string) config('signature.remote.site_url', '');

        return ($site === '' || !$this->online_code) ? null : $site . '/termo-menores/' . $this->online_code;
    }

    /** O dia em que o link do site começa a aceitar termos (padrão: o início da vigência). */
    public function onlineStartsOn(): Carbon
    {
        return ($this->online_opens_on ?? $this->starts_on)->copy()->startOfDay();
    }

    /**
     * O link do site aceita termos novos hoje? Ativo, com o online ligado, do
     * dia em que abre até o último dia do evento.
     */
    public function isOpenOnline(?Carbon $day = null): bool
    {
        $dia = ($day ?? now())->copy()->startOfDay();

        return $this->active
            && $this->online_enabled
            && $this->online_code !== null
            && $this->onlineStartsOn()->lte($dia)
            && $this->ends_on->gte($dia);
    }

    /** O termo do link fixo, pelo código (sem conferir se está aberto). */
    public static function findByOnlineCode(?string $code): ?self
    {
        $code = trim((string) $code);

        if ($code === '' || preg_match('/^[A-Za-z0-9]{4,16}$/', $code) !== 1) {
            return null;
        }

        return static::where('online_code', $code)->first();
    }

    /** Código novo do link fixo: 10 caracteres sem ambiguidade (sem 0/O, 1/I/L). */
    public static function generateOnlineCode(): string
    {
        $alfabeto = '23456789abcdefghjkmnpqrstuvwxyz';

        do {
            $codigo = '';

            for ($i = 0; $i < 10; $i++) {
                $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
        } while (static::where('online_code', $codigo)->exists());

        return $codigo;
    }

    /**
     * @return HasMany<SignatureMinorAuthorization>
     */
    public function authorizations(): HasMany
    {
        return $this->hasMany(SignatureMinorAuthorization::class);
    }

    /** O termo que o tablet usa HOJE, se houver. */
    public static function current(?Carbon $day = null): ?self
    {
        $dia = ($day ?? now())->toDateString();

        return static::query()
            ->where('active', true)
            ->whereDate('starts_on', '<=', $dia)
            ->whereDate('ends_on', '>=', $dia)
            ->orderBy('starts_on')
            ->first();
    }

    /**
     * Termos ativos cujo período cruza o informado — o que o cadastro recusa.
     *
     * @return Builder<SignatureMinorTerm>
     */
    public static function overlapping(string $startsOn, string $endsOn, ?int $exceptId = null): Builder
    {
        return static::query()
            ->where('active', true)
            ->whereDate('starts_on', '<=', $endsOn)
            ->whereDate('ends_on', '>=', $startsOn)
            ->when($exceptId, fn($q) => $q->where('id', '!=', $exceptId));
    }

    public function isCurrent(?Carbon $day = null): bool
    {
        $dia = ($day ?? now())->copy()->startOfDay();

        return $this->active
            && $this->starts_on->lte($dia)
            && $this->ends_on->gte($dia);
    }

    public function situationLabel(): string
    {
        if (!$this->active) {
            return 'Desativado';
        }

        if ($this->isCurrent()) {
            return 'Vigente';
        }

        return $this->starts_on->isFuture() ? 'Agendado' : 'Encerrado';
    }

    public function periodLabel(): string
    {
        return $this->starts_on->equalTo($this->ends_on)
            ? $this->starts_on->format('d/m/Y')
            : $this->starts_on->format('d/m/Y') . ' a ' . $this->ends_on->format('d/m/Y');
    }
}
