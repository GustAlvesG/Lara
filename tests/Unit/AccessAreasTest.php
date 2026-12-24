<?php

namespace Tests\Unit;

use App\Services\Access\AccessAreas;
use PHPUnit\Framework\TestCase;

/**
 * Fecho dos locais de acesso pela inclusão (24/12/2026), sem banco.
 * Ver docs/funcionalidades/locais-de-acesso.md.
 */
class AccessAreasTest extends TestCase
{
    private const INCLUDES = [
        'parque_aquatico' => ['clube'],
        'clube' => [],
    ];

    public function test_parque_traz_o_clube(): void
    {
        $this->assertEqualsCanonicalizing(['parque_aquatico', 'clube'], AccessAreas::closeOver(['parque_aquatico'], self::INCLUDES));
    }

    public function test_clube_nao_traz_o_parque(): void
    {
        $this->assertSame(['clube'], AccessAreas::closeOver(['clube'], self::INCLUDES));
    }

    public function test_inclusao_em_cadeia_e_ciclo_nao_travam(): void
    {
        $includes = ['a' => ['b'], 'b' => ['c'], 'c' => ['a']];

        $this->assertEqualsCanonicalizing(['a', 'b', 'c'], AccessAreas::closeOver(['a'], $includes));
    }

    public function test_local_independente_nao_puxa_o_irmao(): void
    {
        $includes = self::INCLUDES + ['academia' => ['clube']];

        $this->assertEqualsCanonicalizing(['academia', 'clube'], AccessAreas::closeOver(['academia'], $includes));
    }
}
