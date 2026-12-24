<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Weekday;
use App\Models\User;

class CompanyAccessRule extends Model
{
    /** @use HasFactory<\Database\Factories\CompanyAccessRulesFactory> */
    use HasFactory, SoftDeletes, \App\Models\Concerns\GrantsAccessAreas;

    /**
     * Locais que a regra de exclusão bloqueia, como foram marcados (sem
     * fechar). Nenhum = o Clube — e bloquear o Clube derruba o resto
     * (`AccessAreas::subtract`), como a exclusão de antes dos locais.
     *
     * @return list<string>
     */
    public function excludedAccessAreaCodes(): array
    {
        return $this->ownAccessAreaCodes() ?: [\App\Models\Access\AccessArea::CLUBE];
    }

    /** Os locais da regra para a tela: onde libera (inclusão) ou o que bloqueia (exclusão). */
    public function accessAreasLabel(): string
    {
        $areas = app(\App\Services\Access\AccessAreas::class);

        return $this->type === 'exclude'
            ? $areas->names($this->excludedAccessAreaCodes())
            : $areas->label($this->grantedAccessAreaCodes());
    }

    protected $table = 'company_access_rules';

    protected $fillable = [
        'company_id',
        'company_worker_id',
        'type',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'description',
        'created_by_user',
        'updated_by_user',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function worker()
    {
        return $this->belongsTo(CompanyWorker::class, 'company_worker_id');
    }

    public function weekdays()
    {
        return $this->belongsToMany(Weekday::class, 'week_days_company_access_rule', 'company_access_rule_id', 'weekday_id')
            ->withPivot('id')
            ->withTimestamps();
    }

    /**
     * Indica se a regra está dentro do período de vigência (data de hoje entre
     * start_date e end_date). Não considera dia da semana ou horário — apenas o
     * intervalo de datas. Regras sem end_date são vigentes indefinidamente.
     */
    public function isWithinValidityPeriod(?string $today = null): bool
    {
        $today = $today ?? now()->toDateString();

        if ($this->start_date && $today < \Illuminate\Support\Carbon::parse($this->start_date)->toDateString()) {
            return false;
        }

        if ($this->end_date && $today > \Illuminate\Support\Carbon::parse($this->end_date)->toDateString()) {
            return false;
        }

        return true;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by_user');
    }
}
