<?php

namespace App\Services\Signature\MinorTerms;

use Illuminate\Support\Carbon;

/**
 * As regras de quem pode assinar por quem no Termo de Menores — sem banco,
 * para o teste Unit cobrir cada caso.
 *
 * Só pai e mãe (decisão de 18/12/2026). O MultiClubes não diz quem é filho de
 * quem: o parentesco de cada pessoa é em relação ao TITULAR (os campos de
 * filiação, FatherName/MotherName, estão vazios em quase todo menor). Então:
 *
 *  - Pai ou mãe: o titular ou o CÔNJUGE do título, com `adult_age` anos ou
 *    mais na data. Quem assina declara na tela se é o pai ou a mãe.
 *  - Menor: FILHO ou FILHA do título, com menos de `adult_age` anos.
 *
 * Neto, "ESPECIAL", irmão, pai/mãe que não está no título como titular ou
 * cônjuge — nada disso passa aqui: vai para o balcão. Os ids dos parentescos
 * ficam em `signature.minor_terms.parentages`.
 *
 * A pessoa é o array de MinorTermMemberDirectory::title().
 */
class MinorTermRules
{
    /** O que sai no termo, pela declaração de quem assina. */
    public const RELATIONSHIPS = [
        'pai' => 'pai',
        'mae' => 'mãe',
    ];

    public static function adultAge(): int
    {
        return (int) config('signature.minor_terms.adult_age', 18);
    }

    public static function ageOn(Carbon $birthDate, Carbon $day): int
    {
        return (int) $birthDate->copy()->startOfDay()->diffInYears($day->copy()->startOfDay());
    }

    public static function isAdult(Carbon $birthDate, Carbon $day): bool
    {
        return self::ageOn($birthDate, $day) >= self::adultAge();
    }

    /**
     * Pai ou mãe para o termo: titular ou cônjuge, maior de idade.
     *
     * @param  array<string, mixed>  $person
     */
    public static function isParent(array $person, Carbon $day): bool
    {
        if (($person['birth_date'] ?? null) === null || !self::isAdult($person['birth_date'], $day)) {
            return false;
        }

        return !empty($person['titular']) || self::parentageIn($person, 'spouse');
    }

    /**
     * Menor que o pai ou a mãe do título autoriza: filho ou filha, menor de idade.
     *
     * @param  array<string, mixed>  $person
     */
    public static function isChild(array $person, Carbon $day): bool
    {
        return ($person['birth_date'] ?? null) !== null
            && empty($person['titular'])
            && !self::isAdult($person['birth_date'], $day)
            && self::parentageIn($person, 'child');
    }

    /**
     * A sugestão da tela pelo sexo do cadastro ('pai', 'mae' ou null). É só
     * sugestão: quem assina confirma.
     */
    public static function suggestedRelationship(?string $sex): ?string
    {
        return match ($sex) {
            'M' => 'pai',
            'F' => 'mae',
            default => null,
        };
    }

    /** @param  array<string, mixed>  $person */
    private static function parentageIn(array $person, string $group): bool
    {
        $ids = array_map('intval', (array) config('signature.minor_terms.parentages.' . $group, []));

        return isset($person['parentage']) && in_array((int) $person['parentage'], $ids, true);
    }
}
