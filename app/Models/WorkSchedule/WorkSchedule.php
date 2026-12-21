<?php

namespace App\Models\WorkSchedule;

use App\Models\Employee;
use App\Models\Sector;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Escala de um setor num mês (Funcionários › Escalas). Quem monta é o próprio
 * setor; o rascunho são as `entries`, e cada publicação vira uma
 * WorkScheduleVersion congelada.
 *
 * status:
 * - draft: nunca publicada;
 * - published: a versão atual é igual ao rascunho;
 * - changed: já publicada, mas alterada depois (republicar pede motivo).
 *
 * Gravar só pelo App\Services\WorkSchedule\WorkScheduleService.
 */
class WorkSchedule extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_CHANGED = 'changed';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Rascunho',
        self::STATUS_PUBLISHED => 'Publicada',
        self::STATUS_CHANGED => 'Alterada, não publicada',
    ];

    protected $fillable = ['sector_id', 'month', 'status', 'current_version', 'created_by', 'updated_by'];

    protected $casts = [
        'month' => 'date',
        'current_version' => 'integer',
    ];

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function entries()
    {
        return $this->hasMany(WorkScheduleEntry::class);
    }

    public function versions()
    {
        return $this->hasMany(WorkScheduleVersion::class)->orderByDesc('version');
    }

    public function latestVersion(): ?WorkScheduleVersion
    {
        return $this->versions()->first();
    }

    public function monthStart(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->month)->startOfMonth();
    }

    public function monthEnd(): CarbonImmutable
    {
        return $this->monthStart()->endOfMonth()->startOfDay();
    }

    /** "Janeiro de 2027". */
    public function monthLabel(): string
    {
        return ucfirst($this->monthStart()->locale('pt_BR')->translatedFormat('F \d\e Y'));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function scopeForSectors(Builder $query, ?array $sectorIds): Builder
    {
        return $sectorIds === null ? $query : $query->whereIn('sector_id', $sectorIds);
    }

    /**
     * Quem entra na grade: funcionários do setor que estão empregados em
     * algum dia do mês, mais quem já tem dia marcado nesta escala (trocou de
     * setor depois, por exemplo).
     *
     * @return Collection<int, Employee>
     */
    public function employees(): Collection
    {
        $start = $this->monthStart()->toDateString();
        $end = $this->monthEnd()->toDateString();

        $inSector = Employee::with('absences')
            ->where('sector_id', $this->sector_id)
            ->where(fn (Builder $q) => $q->whereNull('termination_date')->orWhereDate('termination_date', '>', $start))
            ->where(fn (Builder $q) => $q->whereNull('admission_date')->orWhereDate('admission_date', '<=', $end))
            ->get();

        $scheduled = Employee::withTrashed()->with('absences')
            ->whereIn('id', $this->entries()->select('employee_id'))
            ->whereNotIn('id', $inSector->pluck('id'))
            ->get();

        return $inSector->concat($scheduled)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
