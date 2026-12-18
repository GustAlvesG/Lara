<?php

namespace Tests\Unit;

use App\Services\Signature\MinorTerms\MinorTermRules;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Quem é pai ou mãe e quem é o filho menor (só pai e mãe desde 18/12/2026).
 * Parentesco é o de dbo.Parentages, em relação ao titular: 267 cônjuge,
 * 268 filho, 276 filha.
 */
class MinorTermRulesTest extends TestCase
{
    private const HOJE = '2026-10-08';

    /** @return array<string, mixed> */
    private static function pessoa(string $nascimento, ?int $parentesco, bool $titular = false): array
    {
        return ['birth_date' => Carbon::parse($nascimento), 'parentage' => $parentesco, 'titular' => $titular];
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function paisEMaes(): array
    {
        return [
            'titular adulto' => [self::pessoa('1980-01-01', null, true), true],
            'cônjuge adulto' => [self::pessoa('1982-01-01', 267), true],
            'filho adulto não é pai' => [self::pessoa('2000-01-01', 268), false],
            'titular menor de idade' => [self::pessoa('2010-01-01', null, true), false],
            'cônjuge sem nascimento' => [['birth_date' => null, 'parentage' => 267, 'titular' => false], false],
            'mãe do titular (MAE)' => [self::pessoa('1950-01-01', 271), false],
        ];
    }

    /** @param  array<string, mixed>  $pessoa */
    #[DataProvider('paisEMaes')]
    public function test_pai_ou_mae_e_titular_ou_conjuge_maior(array $pessoa, bool $esperado): void
    {
        $this->assertSame($esperado, MinorTermRules::isParent($pessoa, Carbon::parse(self::HOJE)));
    }

    /** @return array<string, array{array<string, mixed>, bool}> */
    public static function filhos(): array
    {
        return [
            'filho menor' => [self::pessoa('2014-01-31', 268), true],
            'filha menor' => [self::pessoa('2016-05-05', 276), true],
            'neta menor' => [self::pessoa('2016-05-05', 278), false],
            'especial menor' => [self::pessoa('2016-05-05', 275), false],
            'filho que fez 18 hoje' => [self::pessoa('2008-10-08', 268), false],
            'filho que faz 18 amanhã' => [self::pessoa('2008-10-09', 268), true],
            'sem parentesco' => [self::pessoa('2016-05-05', null), false],
        ];
    }

    /** @param  array<string, mixed>  $pessoa */
    #[DataProvider('filhos')]
    public function test_menor_e_filho_ou_filha_do_titulo(array $pessoa, bool $esperado): void
    {
        $this->assertSame($esperado, MinorTermRules::isChild($pessoa, Carbon::parse(self::HOJE)));
    }

    public function test_sugestao_de_pai_ou_mae_pelo_sexo(): void
    {
        $this->assertSame('pai', MinorTermRules::suggestedRelationship('M'));
        $this->assertSame('mae', MinorTermRules::suggestedRelationship('F'));
        $this->assertNull(MinorTermRules::suggestedRelationship(null));
    }

    public function test_maioridade_conta_no_dia(): void
    {
        $hoje = Carbon::parse(self::HOJE);

        $this->assertTrue(MinorTermRules::isAdult(Carbon::parse('2008-10-08'), $hoje));
        $this->assertFalse(MinorTermRules::isAdult(Carbon::parse('2008-10-09'), $hoje));
        $this->assertSame(12, MinorTermRules::ageOn(Carbon::parse('2014-01-31'), $hoje));
    }
}
