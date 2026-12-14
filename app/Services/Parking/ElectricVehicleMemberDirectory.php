<?php

namespace App\Services\Parking;

use App\Services\MultiClubes\TitleMemberLookup;
use App\Support\Cpf;
use Illuminate\Support\Facades\DB;

/**
 * Sócios que podem ter moto elétrica cadastrada (SIV): titular ou dependente
 * ATIVO de título ativo, lidos do MultiClubes (`mc_sqlsrv`, só leitura).
 *
 * É a mesma busca da aba Pessoa (`RatchetAccessRepository::findMembers`:
 * CPF, matrícula ou parte do nome), com o recorte do cadastro de sócio: fora
 * os títulos inativos e os tipos especiais. Aquela mostra quem já entrou, e
 * por isso traz também os inativos; esta é para cadastrar.
 */
class ElectricVehicleMemberDirectory
{
    public const LIMIT = 30;

    /**
     * @return list<array{id: int, name: string, title_code: string, document: string, titular: bool}>
     */
    public function search(string $term): array
    {
        $term = trim($term);
        $digits = Cpf::digits($term);

        if ($digits !== '' && preg_match('/^[\d.\-\/\s]+$/', $term)) {
            [$where, $bindings] = strlen($digits) === 11
                ? ['m.DocumentUnmasked = ?', [$digits]]
                : ['t.Code = ?', [$digits]];
        } elseif (mb_strlen($term) >= 3) {
            // Há matrícula com letra: o texto também vale como matrícula inteira.
            [$where, $bindings] = ['(m.Name LIKE ? OR t.Code = ?)', ['%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term) . '%', $term]];
        } else {
            return [];
        }

        return $this->select($where, $bindings);
    }

    /** O sócio pelo Id, só se ainda pode ter cadastro. */
    public function find(int $memberId): ?array
    {
        return $this->select('m.Id = ?', [$memberId])[0] ?? null;
    }

    private function select(string $where, array $bindings): array
    {
        $types = implode(',', array_fill(0, count(TitleMemberLookup::EXCLUDED_TITLE_TYPES), '?'));

        $rows = DB::connection('mc_sqlsrv')->select(
            'SELECT TOP ' . self::LIMIT . " m.Id, m.Name, m.DocumentUnmasked, m.Titular, t.Code AS TitleCode
             FROM dbo.Members m
             INNER JOIN dbo.Titles t ON m.Title = t.Id
             WHERE {$where}
               AND m.Status = 0
               AND t.Status = 0
               AND t.TitleType NOT IN ({$types})
             ORDER BY m.Name",
            array_merge($bindings, TitleMemberLookup::EXCLUDED_TITLE_TYPES)
        );

        return array_map(fn (object $row) => [
            'id' => (int) $row->Id,
            'name' => trim((string) $row->Name),
            'title_code' => trim((string) $row->TitleCode),
            'document' => $row->DocumentUnmasked ? Cpf::mask((string) $row->DocumentUnmasked) : '',
            'titular' => (bool) $row->Titular,
        ], $rows);
    }
}
