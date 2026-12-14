<?php

namespace App\Models\Parking;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Moto ou scooter elétrica de um sócio (SIV, 14/12/2026). Sem placa: quem
 * identifica é o chassi e as fotos. Gravar só pelo `ElectricVehicleService`.
 */
class ElectricVehicle extends Model
{
    public const MIN_PHOTOS = 1;

    public const MAX_PHOTOS = 3;

    /** Pedaço de chassi menor que isso casaria com quase tudo. */
    private const MIN_CHASSIS_TERM = 3;

    protected $fillable = [
        'member_id', 'member_name', 'title_code', 'member_titular',
        'chassis', 'active_chassis', 'no_chassis_reason',
        'brand_model', 'color', 'notes',
        'created_by', 'created_by_name', 'updated_by', 'updated_by_name',
        'retired_at', 'retired_by', 'retired_by_name', 'retired_reason',
    ];

    protected $casts = [
        'member_id' => 'integer',
        'member_titular' => 'boolean',
        'retired_at' => 'datetime',
    ];

    public function photos()
    {
        return $this->hasMany(ElectricVehiclePhoto::class)->orderBy('position')->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->retired_at === null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('retired_at');
    }

    public function scopeRetired(Builder $query): Builder
    {
        return $query->whereNotNull('retired_at');
    }

    /**
     * Busca da tela e da guarita: matrícula (inteira), nome, chassi (inteiro
     * ou um pedaço), marca/modelo e cor. Com várias palavras, todas precisam
     * casar, cada uma em qualquer campo ("scooter vermelha"). O texto inteiro
     * também é comparado com o chassi, que pode ser digitado com espaços.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        // Curingas do LIKE viram espaço: ninguém busca por eles de propósito.
        $term = trim(str_replace(['%', '_', '\\'], ' ', (string) $term));
        $words = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY);

        if ($words === []) {
            return $query;
        }

        $whole = self::normalizeChassis($term);

        return $query->where(function (Builder $outer) use ($words, $whole) {
            $outer->where(function (Builder $all) use ($words) {
                foreach ($words as $word) {
                    $all->where(function (Builder $any) use ($word) {
                        $any->where('title_code', $word)
                            ->orWhere('member_name', 'like', "%{$word}%")
                            ->orWhere('brand_model', 'like', "%{$word}%")
                            ->orWhere('color', 'like', "%{$word}%");

                        $chassis = self::normalizeChassis($word);
                        if (strlen($chassis) >= self::MIN_CHASSIS_TERM) {
                            $any->orWhere('chassis', 'like', "%{$chassis}%");
                        }
                    });
                }
            });

            if (count($words) > 1 && strlen($whole) >= self::MIN_CHASSIS_TERM) {
                $outer->orWhere('chassis', 'like', "%{$whole}%");
            }
        });
    }

    /** Maiúsculas, só letras e números: "lx-500 123" e "LX500123" são o mesmo. */
    public static function normalizeChassis(?string $chassis): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii((string) $chassis)));
    }

    /** Como o veículo aparece nos títulos: "Voltz EV1 · Vermelha". */
    public function label(): string
    {
        return collect([$this->brand_model, $this->color])->filter()->implode(' · ') ?: 'Moto elétrica';
    }
}
