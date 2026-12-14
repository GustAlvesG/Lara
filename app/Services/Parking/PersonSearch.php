<?php

namespace App\Services\Parking;

use App\Models\Company\CompanyWorker;
use App\Models\Freelancer;
use App\Models\Parking;
use App\Models\Parking\ElectricVehicle;
use App\Services\ParkingAccessCorrelationService as Correlation;
use App\Support\Cpf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * SIV — busca por pessoa (07/12/2026): a partir de um sócio, terceirizado ou
 * freelancer, as entradas dele pela portaria num período e as placas que a
 * câmera leu em volta de cada entrada.
 *
 * É a busca de placa ao contrário, com as MESMAS janelas: sócio pela catraca
 * da mesma portaria a ±15 s, externo pelo registro do Monitor de Acesso a
 * ±60 s (o registro não diz a portaria). Se a busca de placa liga a pessoa à
 * placa, esta liga a placa à pessoa, e vice-versa.
 *
 * Duas etapas: `candidates()` acha as pessoas pelo texto; `entries()` traz o
 * período da pessoa escolhida (chave `tipo:id`).
 */
class PersonSearch
{
    public const KIND_MEMBER = 'socio';

    public const KIND_LABELS = [
        self::KIND_MEMBER => 'Sócio',
        Correlation::KIND_WORKER => 'Terceirizado',
        Correlation::KIND_FREELANCER => 'Freelancer',
    ];

    /** Período máximo da busca por pessoa, em dias. */
    public const MAX_DAYS = 31;

    /** Teto de entradas cruzadas com a câmera (uma consulta por entrada). */
    public const MAX_ENTRIES = 300;

    /** Catraca que registra a mesma passagem duas vezes: vira uma entrada. */
    private const SAME_ENTRY_SECONDS = 30;

    /** Teto de cadastros locais (terceirizados, freelancers) por busca. */
    private const LOCAL_LIMIT = 30;

    public function __construct(
        private RatchetAccessRepository $ratchets,
        private PlateReadings $readings,
    ) {
    }

    /**
     * Pessoas que casam com o texto: nome (parte, 3+ letras), CPF (11
     * dígitos) ou matrícula (só sócio, outros números).
     *
     * `members_unavailable`: o MultiClubes não respondeu — a lista traz só
     * terceirizados e freelancers, e a tela avisa.
     *
     * @return array{people: array<int, array{key: string, kind: string, label: string, name: string, ident: ?string, detail: ?string, telephone: ?string}>, members_unavailable: bool}
     */
    public function candidates(string $term): array
    {
        $term = trim($term);
        $digits = Cpf::digits($term);
        $isNumber = $digits !== '' && preg_match('/^[\d.\-\/\s]+$/', $term) === 1;
        $isCpf = $isNumber && strlen($digits) === 11;

        if (! $isNumber && mb_strlen($term) < 3) {
            return ['people' => [], 'members_unavailable' => false];
        }

        $membersUnavailable = false;

        try {
            $people = array_map(fn (array $m) => $this->memberCandidate($m), $this->ratchets->findMembers($term));
        } catch (\Throwable $e) {
            report($e);
            $people = [];
            $membersUnavailable = true;
        }

        // Matrícula é só do sócio; terceirizado e freelancer são por nome ou CPF.
        if ($isNumber && ! $isCpf) {
            return ['people' => $people, 'members_unavailable' => $membersUnavailable];
        }

        $workers = CompanyWorker::withTrashed()->with('company')
            ->when($isCpf,
                fn ($q) => $q->whereIn('document', Cpf::variants($digits)),
                fn ($q) => $q->where('name', 'like', '%' . $this->escapeLike($term) . '%'))
            ->orderBy('name')->limit(self::LOCAL_LIMIT)->get();

        foreach ($workers as $worker) {
            $people[] = $this->workerCandidate($worker);
        }

        $freelancers = Freelancer::query()
            ->when($isCpf,
                fn ($q) => $q->whereIn('cpf', Cpf::variants($digits)),
                fn ($q) => $q->where('name', 'like', '%' . $this->escapeLike($term) . '%'))
            ->orderBy('name')->limit(self::LOCAL_LIMIT)->get();

        foreach ($freelancers as $freelancer) {
            $people[] = $this->freelancerCandidate($freelancer);
        }

        return ['people' => $people, 'members_unavailable' => $membersUnavailable];
    }

    /** A pessoa de uma chave `tipo:id`, ou null se não existe. */
    public function resolve(string $key): ?array
    {
        if (! preg_match('/^(socio|terceirizado|freelancer):(\d+)$/', $key, $m)) {
            return null;
        }

        $id = (int) $m[2];

        return match ($m[1]) {
            self::KIND_MEMBER => ($member = $this->ratchets->member($id)) ? $this->memberCandidate($member) : null,
            Correlation::KIND_WORKER => ($worker = CompanyWorker::withTrashed()->with('company')->find($id)) ? $this->workerCandidate($worker) : null,
            Correlation::KIND_FREELANCER => ($freelancer = Freelancer::find($id)) ? $this->freelancerCandidate($freelancer) : null,
        };
    }

    /**
     * Entradas da pessoa no período, da mais recente para a mais antiga, cada
     * uma com as leituras da câmera na janela, e o resumo das placas.
     *
     * @return array{entries: array<int, array<string, mixed>>, plates: array<int, array<string, mixed>>, total: int, truncated: bool}
     */
    public function entries(array $person, Carbon $from, Carbon $to): array
    {
        [$id, $kind] = [(int) explode(':', $person['key'])[1], $person['kind']];

        if ($kind === self::KIND_MEMBER) {
            $raw = array_map(fn (array $a) => [
                'at' => $a['at'], 'gate' => $a['gate'], 'allowed' => true, 'detail' => null,
            ], $this->ratchets->ofMember($id, $from, $to));
            $window = 15;
        } else {
            $raw = array_map(fn (array $row) => [
                'at' => $row['at'], 'gate' => null, 'allowed' => $row['allowed'], 'detail' => $row['ident'] ?? null,
            ], app(Correlation::class)->externalsBetween($from, $to, $kind, $id));
            $window = Correlation::EXTERNAL_WINDOW_SECONDS;
        }

        $entries = array_reverse($this->mergeRepeated($raw));
        $total = count($entries);
        $entries = array_slice($entries, 0, self::MAX_ENTRIES);

        foreach ($entries as &$entry) {
            $entry['readings'] = $this->readingsAround($entry['at'], $entry['gate'], $window);
        }
        unset($entry);

        return [
            'entries' => $entries,
            'plates' => self::rankPlates($entries),
            'total' => $total,
            'truncated' => $total > self::MAX_ENTRIES,
        ];
    }

    /**
     * Motos elétricas ativas do sócio e do título dele (14/12/2026): não têm
     * placa, então a câmera não as liga às entradas. As da própria pessoa
     * primeiro. Terceirizado e freelancer não têm.
     *
     * @return Collection<int, ElectricVehicle>
     */
    public function electricVehicles(array $person): Collection
    {
        if ($person['kind'] !== self::KIND_MEMBER) {
            return collect();
        }

        $memberId = (int) explode(':', $person['key'])[1];
        $titleCode = $person['title_code'] ?? null;

        return ElectricVehicle::active()->with('photos')
            ->where(fn ($q) => $q->where('member_id', $memberId)
                ->when($titleCode, fn ($q) => $q->orWhere('title_code', $titleCode)))
            ->orderBy('member_name')->get()
            ->sortByDesc(fn (ElectricVehicle $v) => $v->member_id === $memberId)
            ->values();
    }

    /**
     * Placas mais vistas nas entradas: cada placa conta uma vez por entrada.
     * "Sem placa" não entra. `share` = entradas com a placa ÷ entradas que
     * tiveram alguma placa lida.
     *
     * @return array<int, array{plate: string, color: ?string, entries: int, share: float, last_at: Carbon}>
     */
    public static function rankPlates(array $entries): array
    {
        $plates = [];
        $withPlate = 0;

        foreach ($entries as $entry) {
            $seen = [];

            foreach ($entry['readings'] as $reading) {
                if (! PlateReadings::isPlate($reading['plate']) || isset($seen[$reading['plate']])) {
                    continue;
                }

                $seen[$reading['plate']] = true;
                $plates[$reading['plate']] ??= ['plate' => $reading['plate'], 'color' => $reading['color'], 'entries' => 0, 'last_at' => $reading['at']];
                $plates[$reading['plate']]['entries']++;

                if ($reading['at']->greaterThan($plates[$reading['plate']]['last_at'])) {
                    $plates[$reading['plate']]['last_at'] = $reading['at'];
                }
            }

            if ($seen !== []) {
                $withPlate++;
            }
        }

        foreach ($plates as &$plate) {
            $plate['share'] = $withPlate > 0 ? round($plate['entries'] / $withPlate * 100, 1) : 0.0;
        }
        unset($plate);

        usort($plates, fn ($a, $b) => [$b['entries'], $b['last_at']] <=> [$a['entries'], $a['last_at']]);

        return $plates;
    }

    /**
     * Leituras da câmera a até `$window` segundos da entrada. Com portaria
     * (sócio), só as da mesma portaria — leitura sem portaria gravada passa.
     *
     * @return array<int, array{id: int, plate: string, color: ?string, gate: ?string, file: ?string, at: Carbon, offset: int}>
     */
    private function readingsAround(Carbon $at, ?string $gate, int $window): array
    {
        return $this->readings
            ->between($at->copy()->subSeconds($window), $at->copy()->addSeconds($window))
            ->filter(fn (Parking $p) => ! $gate || ! $p->gate || $p->gate === $gate)
            ->map(function (Parking $p) use ($at) {
                $readAt = PlateReadings::at($p);

                return [
                    'id' => $p->id,
                    'plate' => (string) $p->plate,
                    'color' => $p->color,
                    'gate' => $p->gate,
                    'file' => $p->file,
                    'at' => $readAt,
                    'offset' => $readAt->getTimestamp() - $at->getTimestamp(),
                ];
            })
            // A mais perto da entrada primeiro.
            ->sortBy(fn ($r) => abs($r['offset']))
            ->values()
            ->all();
    }

    /** Junta registros repetidos da mesma passagem (mesma portaria, segundos de diferença). */
    private function mergeRepeated(array $raw): array
    {
        usort($raw, fn ($a, $b) => $a['at'] <=> $b['at']);
        $merged = [];

        foreach ($raw as $entry) {
            $last = end($merged);

            if ($last
                && $last['gate'] === $entry['gate']
                && $entry['at']->getTimestamp() - $last['at']->getTimestamp() <= self::SAME_ENTRY_SECONDS) {
                // A liberada vence a negada.
                $merged[array_key_last($merged)]['allowed'] = $last['allowed'] || $entry['allowed'];
                continue;
            }

            $merged[] = $entry;
        }

        return $merged;
    }

    private function memberCandidate(array $member): array
    {
        return [
            'key' => self::KIND_MEMBER . ':' . $member['id'],
            'kind' => self::KIND_MEMBER,
            'label' => self::KIND_LABELS[self::KIND_MEMBER],
            'name' => $member['name'],
            'ident' => $member['title_code'] ? 'Mat. ' . $member['title_code'] : null,
            'detail' => trim(($member['titular'] ? 'Titular' : 'Dependente') . ($member['document'] ? ' · CPF ' . Cpf::mask($member['document']) : '')),
            'telephone' => $member['telephone'],
            'title_code' => $member['title_code'] ?? null,
        ];
    }

    private function workerCandidate(CompanyWorker $worker): array
    {
        return [
            'key' => Correlation::KIND_WORKER . ':' . $worker->id,
            'kind' => Correlation::KIND_WORKER,
            'label' => self::KIND_LABELS[Correlation::KIND_WORKER],
            'name' => $worker->name . ($worker->trashed() ? ' (removido)' : ''),
            'ident' => optional($worker->company)->name,
            'detail' => trim(($worker->position ?: '') . ($worker->document ? ($worker->position ? ' · ' : '') . 'CPF ' . Cpf::mask($worker->document) : '')) ?: null,
            'telephone' => $worker->telephone,
        ];
    }

    private function freelancerCandidate(Freelancer $freelancer): array
    {
        return [
            'key' => Correlation::KIND_FREELANCER . ':' . $freelancer->id,
            'kind' => Correlation::KIND_FREELANCER,
            'label' => self::KIND_LABELS[Correlation::KIND_FREELANCER],
            'name' => $freelancer->name,
            'ident' => null,
            'detail' => $freelancer->cpf ? 'CPF ' . Cpf::mask($freelancer->cpf) : null,
            'telephone' => $freelancer->telephone,
        ];
    }

    private function escapeLike(string $term): string
    {
        return addcslashes($term, '\\%_');
    }
}
