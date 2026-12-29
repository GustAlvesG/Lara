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
 * - pending: enviada ao RH, aguardando aprovação (23/12/2026) — a grade fica
 *   travada até o RH aprovar (vira versão publicada) ou devolver;
 * - published: a versão atual é igual ao rascunho;
 * - changed: já publicada, mas alterada depois (o reenvio pede motivo).
 *
 * Devolvida pelo RH não é um status: volta a draft/changed com
 * `return_reason` preenchido (isReturned), até o próximo envio.
 *
 * Gravar só pelo App\Services\WorkSchedule\WorkScheduleService.
 */
class WorkSchedule extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_CHANGED = 'changed';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Rascunho',
        self::STATUS_PENDING => 'Aguardando o RH',
        self::STATUS_PUBLISHED => 'Publicada',
        self::STATUS_CHANGED => 'Alterada, não publicada',
    ];

    /** Cor do selo de cada status (x-pill). */
    public const STATUS_KINDS = [
        self::STATUS_DRAFT => 'off',
        self::STATUS_PENDING => 'info',
        self::STATUS_PUBLISHED => 'ok',
        self::STATUS_CHANGED => 'warn',
    ];

    protected $fillable = [
        'sector_id', 'month', 'status', 'current_version', 'created_by', 'updated_by',
        'submitted_by', 'submitted_at', 'submit_justification', 'submit_change_reason',
        'returned_by', 'returned_at', 'return_reason',
    ];

    protected $casts = [
        'month' => 'date',
        'current_version' => 'integer',
        'submitted_at' => 'datetime',
        'returned_at' => 'datetime',
    ];

    public function submitter()
    {
        return $this->belongsTo(\App\Models\User::class, 'submitted_by');
    }

    public function returner()
    {
        return $this->belongsTo(\App\Models\User::class, 'returned_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /** Devolvida pelo RH e ainda não reenviada. */
    public function isReturned(): bool
    {
        return filled($this->return_reason) && in_array($this->status, [self::STATUS_DRAFT, self::STATUS_CHANGED], true);
    }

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

    /** Rascunhos guardados: os com nome, do mais recente; a cópia automática por último. */
    public function drafts()
    {
        return $this->hasMany(WorkScheduleDraft::class)->orderBy('is_backup')->orderByDesc('updated_at')->orderByDesc('id');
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

    public function statusKind(): string
    {
        return self::STATUS_KINDS[$this->status] ?? 'off';
    }

    public function scopeForSectors(Builder $query, ?array $sectorIds): Builder
    {
        return $sectorIds === null ? $query : $query->whereIn('sector_id', $sectorIds);
    }

    /**
     * Quem entra na grade: funcionários do setor que estão empregados em
     * algum dia do mês, mais quem já tem dia marcado nesta escala (trocou de
     * setor depois, por exemplo). Cargo de confiança fica de fora
     * (28/12/2026), mesmo com dias já marcados: os dias ficam no banco e voltam
     * se a marca sair. Num mês já encerrado, quem trabalhou nele continua.
     *
     * @return Collection<int, Employee>
     */
    public function employees(): Collection
    {
        $start = $this->monthStart()->toDateString();
        $end = $this->monthEnd()->toDateString();

        $inSector = Employee::with('absences')
            ->onSchedules()
            ->where('sector_id', $this->sector_id)
            ->where(fn (Builder $q) => $q->whereNull('termination_date')->orWhereDate('termination_date', '>', $start))
            ->where(fn (Builder $q) => $q->whereNull('admission_date')->orWhereDate('admission_date', '<=', $end))
            ->get();

        $scheduled = Employee::withTrashed()->with('absences')
            ->whereIn('id', $this->entries()->select('employee_id'))
            ->whereNotIn('id', $inSector->pluck('id'))
            ->when($this->monthEnd()->gte(CarbonImmutable::today()), fn (Builder $q) => $q->onSchedules())
            ->get();

        return $inSector->concat($scheduled)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
