<?php

namespace App\Services\WorkSchedule;

use App\Authorization\Permissions as P;
use App\Models\Sector;
use App\Models\User;

/**
 * Régua de setor da escala: cada um alcança a escala dos setores em que está;
 * quem tem `funcionarios.escala.todas` (o RH) alcança todos. O que a pessoa
 * faz lá dentro (montar, publicar) continua na permissão própria.
 */
final class ScheduleAccess
{
    /** @return list<int>|null  null = todos os setores */
    public static function sectorIds(User $user): ?array
    {
        return $user->can(P::FUNCIONARIOS_ESCALA_TODAS) ? null : $user->sectorIds();
    }

    public static function reaches(User $user, int $sectorId): bool
    {
        $ids = self::sectorIds($user);

        return $ids === null || in_array($sectorId, $ids, true);
    }

    /**
     * Totais por pessoa (horas, dias, folgas e domingos do mês): só o
     * coordenador do setor da escala e o RH, que é quem aprova (30/12/2026).
     * Quem só monta a escala não vê, para a comparação de folgas não virar
     * intriga na equipe. O acesso total também alcança, por ter a permissão.
     */
    public static function seesTotals(User $user, ?Sector $sector): bool
    {
        return $user->can(P::FUNCIONARIOS_ESCALA_APROVAR)
            || ($sector !== null && $user->isCoordinatorOf($sector));
    }
}
