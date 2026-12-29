<?php

namespace App\Models\WorkSchedule;

use Illuminate\Database\Eloquent\Model;

/**
 * Folga concedida pelo clube num dia específico (ex.: sexta 01/01/2027).
 * Cadastrada pelo RH em Funcionários › Regras da Escala, vale para todos os
 * setores: quem está de folga nesse dia não o tem contado no máximo de folgas
 * da semana (WeeklyRestMaxRule). Quem trabalha nele não recebe aviso — para
 * isso existe o feriado (Holiday).
 */
class GrantedDayOff extends Model
{
    protected $table = 'granted_days_off';

    protected $fillable = ['date', 'name'];

    protected $casts = [
        'date' => 'date',
    ];
}
