<?php

namespace App\Models\Access;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Local de acesso do Monitor de Acesso (24/12/2026): Clube, Parque Aquático.
 * Ver docs/funcionalidades/locais-de-acesso.md. A conta de "o que libera o
 * quê" é do `App\Services\Access\AccessAreas`, não daqui.
 *
 * `single_entry`: a liberação que se gasta (o ingresso) entra uma vez só
 * neste local (Clube) ou entra, sai e volta (Parque). Terceirizado,
 * freelancer e liberação pontual nunca se gastam.
 */
class AccessArea extends Model
{
    public const CLUBE = 'clube';
    public const PARQUE_AQUATICO = 'parque_aquatico';

    protected $fillable = ['code', 'name', 'single_entry', 'sort_order', 'active'];

    protected $casts = [
        'single_entry' => 'boolean',
        'active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** Locais que este inclui (Parque → Clube). Só um nível; o fecho é do serviço. */
    public function includes(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'access_area_includes', 'access_area_id', 'included_area_id')->withTimestamps();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
