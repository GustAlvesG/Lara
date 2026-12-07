<?php

namespace App\Services\Parking;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * SIV — catracas do MultiClubes (`mc_sqlsrv`, somente leitura) para as buscas
 * por pessoa e por horário (07/12/2026).
 *
 * A busca de placa continua em AccessController::findAccessByTime (uma
 * consulta por leitura). Aqui a consulta é por faixa: um período inteiro de
 * uma vez, ou as entradas de um sócio. Só as Portarias A e B, que são as das
 * câmeras, e só entrada liberada (Mode 0, Result 1), como na busca de placa.
 *
 * O nome de quem passou segue a mesma regra da busca de placa: convite
 * (Visitors), sócio da catraca ou da autorização, e o titular do carro.
 */
class RatchetAccessRepository
{
    /** Descrição da portaria no MultiClubes → letra gravada em `parkings.gate`. */
    public const GATES = ['Portaria A' => 'A', 'Portaria B' => 'B'];

    /** Teto de sócios devolvidos numa busca por nome. */
    public const MEMBER_LIMIT = 30;

    /**
     * De quem é a entrada: o sócio da catraca ou da autorização; na entrada
     * pela tag do carro (sem sócio), o titular do carro. Convite não é do
     * sócio — a autorização do convidado traz quem convidou.
     */
    private const MEMBER_ID = 'CASE WHEN Authorizations.Visitor IS NOT NULL THEN NULL '
        . 'ELSE COALESCE(RatchetAccesses.Member, Authorizations.Member, CarMembers.Id) END';

    private const ACCESS_SELECT = <<<'SQL'
        SELECT RatchetAccesses.Date AS AccessDateTime,
               AccessPlaces.Description AS AccessPlace,
               {MEMBER_ID} AS MemberId,
               COALESCE(VisitorsTitles.Code, Titles.Code, CarTitles.Code) AS TitleCode,
               COALESCE(Visitors.Name, Members.Name, CarMembers.Name, 'Visitante') AS Name,
               COALESCE(Visitors.MobilePhone, Members.MobilePhone, CarMembers.MobilePhone) AS Telephone
        FROM RatchetAccesses
        JOIN Ratchets ON RatchetAccesses.Ratchet = Ratchets.ID
        JOIN AccessPlaces ON AccessPlaces.Id = Ratchets.AccessPlace
        LEFT JOIN Authorizations ON RatchetAccesses.[Authorization] = Authorizations.ID
        LEFT JOIN Visitors ON Visitors.ID = Authorizations.Visitor
        LEFT JOIN Titles AS VisitorsTitles ON VisitorsTitles.ID = Authorizations.Title
        LEFT JOIN Cars ON Cars.Id = RatchetAccesses.Car
        LEFT JOIN Titles AS CarTitles ON CarTitles.ID = Cars.Title
        LEFT JOIN (SELECT * FROM Members WHERE Members.Titular = 1) AS CarMembers ON CarMembers.Title = CarTitles.Id
        LEFT JOIN Members ON Members.ID = COALESCE(RatchetAccesses.Member, Authorizations.Member)
        LEFT JOIN Titles ON Members.Title = Titles.ID
        WHERE RatchetAccesses.Mode = 0
          AND RatchetAccesses.Result = 1
          AND RatchetAccesses.Date >= ?
          AND RatchetAccesses.Date <= ?
          AND AccessPlaces.Description IN ('Portaria A', 'Portaria B')
        SQL;

    /**
     * Entradas liberadas nas Portarias A e B entre dois instantes.
     *
     * @return array<int, array{at: Carbon, gate: string, member_id: ?int, name: string, title_code: ?string, telephone: ?string}>
     */
    public function between(Carbon $from, Carbon $to): array
    {
        $rows = DB::connection('mc_sqlsrv')->select(
            $this->accessSelect() . ' ORDER BY RatchetAccesses.Date',
            [$this->sqlDate($from), $this->sqlDate($to)]
        );

        return array_map(fn ($row) => $this->accessRow($row), $rows);
    }

    /**
     * Entradas de um sócio no período: pela catraca, pela autorização ou, se
     * for titular, pela tag do carro do título.
     *
     * @return array<int, array{at: Carbon, gate: string, member_id: ?int, name: string, title_code: ?string, telephone: ?string}>
     */
    public function ofMember(int $memberId, Carbon $from, Carbon $to): array
    {
        $rows = DB::connection('mc_sqlsrv')->select(
            $this->accessSelect() . ' AND ' . self::MEMBER_ID . ' = ? ORDER BY RatchetAccesses.Date',
            [$this->sqlDate($from), $this->sqlDate($to), $memberId]
        );

        return array_map(fn ($row) => $this->accessRow($row), $rows);
    }

    /**
     * Sócios (titulares e dependentes) por nome, CPF ou matrícula.
     *
     *   - 11 dígitos → CPF (`DocumentUnmasked`);
     *   - outros só-dígitos → matrícula (`Titles.Code`): todo o título;
     *   - texto → parte do nome (mínimo 3 letras).
     *
     * @return array<int, array{id: int, name: string, title_code: ?string, document: ?string, telephone: ?string, titular: bool}>
     */
    public function findMembers(string $term): array
    {
        $term = trim($term);
        $digits = preg_replace('/\D/', '', $term);

        if ($digits !== '' && preg_match('/^[\d.\-\/\s]+$/', $term)) {
            [$where, $binding] = strlen($digits) === 11
                ? ['m.DocumentUnmasked = ?', $digits]
                : ['t.Code = ?', $digits];
        } elseif (mb_strlen($term) >= 3) {
            [$where, $binding] = ['m.Name LIKE ?', '%' . str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term) . '%'];
        } else {
            return [];
        }

        $rows = DB::connection('mc_sqlsrv')->select(
            'SELECT TOP ' . self::MEMBER_LIMIT . ' m.Id, m.Name, m.DocumentUnmasked, m.MobilePhone, m.Titular, t.Code AS TitleCode
             FROM dbo.Members m
             LEFT JOIN dbo.Titles t ON m.Title = t.Id
             WHERE ' . $where . '
             ORDER BY m.Name',
            [$binding]
        );

        return array_map(fn ($row) => [
            'id' => (int) $row->Id,
            'name' => trim((string) $row->Name),
            'title_code' => $row->TitleCode !== null ? (string) $row->TitleCode : null,
            'document' => $row->DocumentUnmasked !== null ? (string) $row->DocumentUnmasked : null,
            'telephone' => $row->MobilePhone ?: null,
            'titular' => (bool) $row->Titular,
        ], $rows);
    }

    /** Um sócio pelo Id, para mostrar quem foi escolhido. */
    public function member(int $memberId): ?array
    {
        $row = DB::connection('mc_sqlsrv')->selectOne(
            'SELECT m.Id, m.Name, m.DocumentUnmasked, m.MobilePhone, m.Titular, t.Code AS TitleCode
             FROM dbo.Members m
             LEFT JOIN dbo.Titles t ON m.Title = t.Id
             WHERE m.Id = ?',
            [$memberId]
        );

        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) $row->Id,
            'name' => trim((string) $row->Name),
            'title_code' => $row->TitleCode !== null ? (string) $row->TitleCode : null,
            'document' => $row->DocumentUnmasked !== null ? (string) $row->DocumentUnmasked : null,
            'telephone' => $row->MobilePhone ?: null,
            'titular' => (bool) $row->Titular,
        ];
    }

    private function accessSelect(): string
    {
        return str_replace('{MEMBER_ID}', self::MEMBER_ID, self::ACCESS_SELECT);
    }

    private function accessRow(object $row): array
    {
        return [
            'at' => Carbon::parse($row->AccessDateTime),
            'gate' => self::GATES[trim((string) $row->AccessPlace)] ?? '',
            'member_id' => $row->MemberId !== null ? (int) $row->MemberId : null,
            'name' => trim((string) $row->Name),
            'title_code' => $row->TitleCode !== null ? (string) $row->TitleCode : null,
            'telephone' => $row->Telephone ?: null,
        ];
    }

    /** ISO 8601 com "T": o SQL Server lê igual em qualquer idioma da sessão. */
    private function sqlDate(Carbon $at): string
    {
        return $at->format('Y-m-d\TH:i:s');
    }
}
