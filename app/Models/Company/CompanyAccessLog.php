<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Model;

class CompanyAccessLog extends Model
{
    protected $fillable = [
        'company_id',
        'company_worker_id',
        'app_driver_id',
        'uber_access_request_id',
        'freelancer_id',
        'freelancer_service_id',
        'one_off_access_id',
        'ticket_id',
        'access_area_id',
        'target',
        'obs',
        'screenshot_url',
        'allowed',
        'reason',
    ];

    protected $casts = [
        'allowed' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function worker()
    {
        return $this->belongsTo(CompanyWorker::class, 'company_worker_id');
    }

    public function appDriver()
    {
        return $this->belongsTo(\App\Models\AppDriver::class, 'app_driver_id');
    }

    public function uberRequest()
    {
        return $this->belongsTo(\App\Models\UberAccessRequest::class, 'uber_access_request_id');
    }

    /** Freelancer consultado por CPF na portaria (permitido ou negado). */
    public function freelancer()
    {
        return $this->belongsTo(\App\Models\Freelancer::class, 'freelancer_id');
    }

    /** O contrato que liberou a entrada — null quando o acesso foi negado. */
    public function freelancerService()
    {
        return $this->belongsTo(\App\Models\FreelancerService::class, 'freelancer_service_id');
    }

    /** A liberação pontual consultada — gravada também quando já tinha sido usada. */
    public function oneOffAccess()
    {
        return $this->belongsTo(OneOffAccess::class, 'one_off_access_id');
    }

    /** O ingresso de evento conferido na portaria (Ingressos). */
    public function ticket()
    {
        return $this->belongsTo(\App\Models\Ticket\Ticket::class, 'ticket_id');
    }

    /** Onde a entrada foi registrada (Clube, Parque Aquático) — nulo antes de 24/12/2026 = Clube. */
    public function accessArea()
    {
        return $this->belongsTo(\App\Models\Access\AccessArea::class, 'access_area_id');
    }

    /**
     * Só os registros feitos num local (24/12/2026). Registro sem local é de
     * antes dos locais e conta como Clube. Sem a coluna (testes com banco
     * parcial), não filtra.
     */
    public function scopeAtArea($query, string $code)
    {
        $areas = app(\App\Services\Access\AccessAreas::class);

        if (!$areas->available() || !\Illuminate\Support\Facades\Schema::hasColumn('company_access_logs', 'access_area_id')) {
            return $query;
        }

        $id = $areas->find($code)?->id;

        return $query->where(fn ($q) => $q->where('access_area_id', $id)
            ->when($code === \App\Models\Access\AccessArea::CLUBE, fn ($q) => $q->orWhereNull('access_area_id')));
    }

    /**
     * Acesso originado de um carro de aplicativo: seja pelo fluxo do Uber
     * (uber_access_request_id preenchido / reason "uber_*") ou pelo registro
     * manual de motorista de app (app_driver_id preenchido).
     */
    public function scopeAppCars($query)
    {
        return $query->where(function ($q) {
            $q->whereNotNull('app_driver_id')
                ->orWhereNotNull('uber_access_request_id')
                ->orWhere('reason', 'like', 'uber%');
        });
    }

    /**
     * Somente os acessos vindos do fluxo de Uber (exclui o registro manual de
     * motorista de app).
     */
    public function scopeUber($query)
    {
        return $query->where(function ($q) {
            $q->whereNotNull('uber_access_request_id')
                ->orWhere('reason', 'like', 'uber%');
        });
    }

    /**
     * Busca livre dos históricos (?q=): placa ou documento lido (`target`),
     * observação, motivo, quem entrou e de qual empresa, e — nos carros de
     * aplicativo — quem pediu e a placa do pedido. Termo vazio não filtra.
     */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%' . $term . '%';

        // Termo com cara de CPF (só dígitos e pontuação): casa também com o
        // que foi gravado no outro formato, com ou sem máscara.
        $digits = preg_match('/^[\d.\-\s]+$/', $term) ? \App\Support\Cpf::digits($term) : '';
        $digitsLike = '%' . $digits . '%';

        return $query->where(function ($q) use ($like, $digits, $digitsLike) {
            $q->where('target', 'like', $like)
                ->when($digits !== '', fn ($q) => $q->orWhereRaw(\App\Support\Cpf::digitsSql('company_access_logs.target') . ' like ?', [$digitsLike]))
                ->orWhere('obs', 'like', $like)
                ->orWhere('reason', 'like', $like)
                ->orWhereHas('worker', fn ($w) => $w->where('name', 'like', $like)
                    ->orWhere('document', 'like', $like)
                    ->when($digits !== '', fn ($w) => $w->orWhereRaw(\App\Support\Cpf::digitsSql('company_workers.document') . ' like ?', [$digitsLike])))
                ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $like))
                ->orWhereHas('uberRequest', fn ($u) => $u->where('requester_name', 'like', $like)
                    ->orWhere('vehicle_plate', 'like', $like)
                    ->orWhere('matricula', 'like', $like));
        });
    }
}
