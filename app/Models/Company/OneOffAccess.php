<?php

namespace App\Models\Company;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Liberação pontual de acesso: vale o dia em que foi criada, para quem não
 * tem vínculo com empresa parceira, Uber ou contrato de freelancer.
 *
 * Desde 24/12/2026 (locais de acesso) ela segue o terceirizado: entra, sai e
 * volta quantas vezes quiser no dia, nos locais que liberar (Clube, ou Clube
 * + Parque Aquático). `used_at` passou a ser só a hora da PRIMEIRA entrada —
 * não gasta mais nada. Ver docs/funcionalidades/locais-de-acesso.md.
 *
 * Não há estado gravado além dos carimbos: disponível é "de hoje e sem
 * cancelamento". O dia virou, ela vence sozinha — sem job de expiração.
 */
class OneOffAccess extends Model
{
    use \App\Models\Concerns\GrantsAccessAreas;

    public const STATUS_AVAILABLE = 'available';
    /** Não sai mais de `status()` desde 24/12/2026 (a liberação vale o dia todo); fica pelo rótulo. */
    public const STATUS_USED = 'used';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_EXPIRED = 'expired';

    public const STATUS_LABELS = [
        self::STATUS_AVAILABLE => 'Disponível',
        self::STATUS_USED => 'Utilizada',
        self::STATUS_CANCELED => 'Cancelada',
        self::STATUS_EXPIRED => 'Vencida',
    ];

    protected $fillable = [
        'cpf',
        'name',
        'reason',
        'image',
        'access_date',
        'used_at',
        'canceled_at',
        'canceled_by_user',
        'created_by_user',
    ];

    protected $casts = [
        'access_date' => 'date',
        'used_at' => 'datetime',
        'canceled_at' => 'datetime',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user');
    }

    public function canceler()
    {
        return $this->belongsTo(User::class, 'canceled_by_user');
    }

    public function accessLogs()
    {
        return $this->hasMany(CompanyAccessLog::class, 'one_off_access_id');
    }

    public function scopeForCpf(Builder $query, string $cpf): Builder
    {
        // Com e sem máscara, como nas outras buscas da portaria.
        return $query->whereIn('cpf', \App\Support\Cpf::variants($cpf));
    }

    public function scopeOnDate(Builder $query, $date): Builder
    {
        return $query->whereDate('access_date', Carbon::parse($date)->toDateString());
    }

    /** Ainda libera — desde que seja do dia. Já ter entrado não fecha (24/12/2026). */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('canceled_at');
    }

    public function status(?Carbon $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->canceled_at !== null => self::STATUS_CANCELED,
            !$this->access_date->isSameDay($now) => self::STATUS_EXPIRED,
            default => self::STATUS_AVAILABLE,
        };
    }

    public function statusLabel(?Carbon $now = null): string
    {
        return self::STATUS_LABELS[$this->status($now)];
    }

    public function isAvailable(?Carbon $now = null): bool
    {
        return $this->status($now) === self::STATUS_AVAILABLE;
    }

    public function formattedCpf(): string
    {
        return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $this->cpf);
    }

    /**
     * A foto mora em `public/images`, junto das de terceirizados e
     * freelancers — não em `Storage::disk('public')`, que neste projeto grava
     * onde nenhuma URL alcança.
     */
    public function imageUrl(): ?string
    {
        return filled($this->image) ? asset('images/' . $this->image) : null;
    }
}
