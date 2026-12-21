<?php

namespace App\Models\WorkSchedule;

use Illuminate\Database\Eloquent\Model;

/**
 * Feriado (nacional, estadual ou municipal — só a data e o nome). Cadastrado
 * em Funcionários › Regras da Escala; a escala avisa quem do 5x2 trabalha
 * nele (o 12x36 já tem o feriado compensado, CLT art. 59-A).
 *
 * O Lara não tinha calendário de feriados antes desta tabela; o
 * App\Support\BusinessDays continua sem considerá-los.
 */
class Holiday extends Model
{
    protected $fillable = ['date', 'name'];

    protected $casts = [
        'date' => 'date',
    ];
}
