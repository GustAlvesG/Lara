<?php

namespace App\Services\Access;

use App\Models\Access\AccessArea;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Locais de acesso do Monitor de Acesso (24/12/2026) — ver
 * docs/funcionalidades/locais-de-acesso.md.
 *
 * Toda conta de "esta liberação vale neste local?" passa por aqui:
 * - `closure`: fecha um conjunto pela inclusão (Parque traz o Clube); vazio
 *   ou só códigos desconhecidos = só o Clube (o comportamento de antes).
 * - `grants`: o conjunto libera o local consultado?
 * - `resolve`: o local da consulta; vazio = Clube, desconhecido = null.
 *
 * Sem a tabela `access_areas` (testes que sobem só parte do banco) tudo vale
 * como se só existisse o Clube. Registrado como `scoped`: lê o catálogo uma
 * vez por requisição.
 */
class AccessAreas
{
    private ?bool $available = null;

    /** @var Collection<string, AccessArea>|null por código, ativos e inativos */
    private ?Collection $areas = null;

    /** @var array<string, list<string>>|null código → códigos que inclui (um nível) */
    private ?array $includes = null;

    public function available(): bool
    {
        return $this->available ??= Schema::hasTable('access_areas');
    }

    /** Locais ativos, na ordem do catálogo. @return Collection<int, AccessArea> */
    public function active(): Collection
    {
        return $this->areas()->filter(fn (AccessArea $a) => $a->active)->values();
    }

    public function find(?string $code): ?AccessArea
    {
        return $code === null ? null : $this->areas()->get($code);
    }

    /**
     * O local de uma consulta. Vazio = Clube (o app da guarita antigo não
     * manda local); código que não existe ou inativo = null (a API recusa).
     */
    public function resolve(?string $code): ?AccessArea
    {
        $code = trim((string) $code);

        if ($code === '') {
            return $this->default();
        }

        $area = $this->find($code);

        return $area && $area->active ? $area : null;
    }

    /** O Clube. Null só sem a tabela. */
    public function default(): ?AccessArea
    {
        return $this->find(AccessArea::CLUBE);
    }

    /**
     * Fecha os códigos pela inclusão, na ordem do catálogo.
     *
     * @param iterable<string> $codes
     * @return list<string>
     */
    public function closure(iterable $codes): array
    {
        if (!$this->available()) {
            return [AccessArea::CLUBE];
        }

        $known = collect($codes)->map(fn ($c) => (string) $c)
            ->filter(fn (string $c) => $this->areas()->has($c))
            ->values()->all();

        $closed = self::closeOver($known === [] ? [AccessArea::CLUBE] : $known, $this->includes());

        return $this->areas()->keys()->filter(fn (string $c) => in_array($c, $closed, true))->values()->all();
    }

    /** O conjunto (já fechado ou não) libera o local? @param iterable<string> $granted */
    public function grants(iterable $granted, string $area): bool
    {
        return in_array($area, $this->closure($granted), true);
    }

    /**
     * Tira de um conjunto os locais de uma exclusão. Sai também todo local
     * que inclui um local retirado: excluir o Clube derruba o Parque, porque
     * não se chega ao Parque sem passar pelo Clube. Excluir só o Parque deixa
     * o Clube.
     *
     * @param iterable<string> $granted
     * @param iterable<string> $removed
     * @return list<string>
     */
    public function subtract(iterable $granted, iterable $removed): array
    {
        // O retirado NÃO é fechado pela inclusão: excluir o Parque não exclui o Clube.
        $removed = collect($removed)->map(fn ($c) => (string) $c)->all();
        $left = array_values(array_diff(collect($granted)->all(), $removed));

        if (!$this->available()) {
            return $left;
        }

        return array_values(array_filter(
            $left,
            fn (string $code) => array_diff(self::closeOver([$code], $this->includes()), $left) === [],
        ));
    }

    /**
     * Os locais da primeira liberação da corrente que tiver local gravado
     * (ex.: o tipo de ingresso, depois o evento); nenhuma = só o Clube.
     *
     * @return list<string>
     */
    public function firstGranted(?object ...$grantables): array
    {
        foreach ($grantables as $grantable) {
            if ($grantable && method_exists($grantable, 'ownAccessAreaCodes')) {
                $own = $grantable->ownAccessAreaCodes();
                if ($own !== []) {
                    return $this->closure($own);
                }
            }
        }

        return $this->closure([]);
    }

    /** A entrada de quem se gasta (o ingresso) é única neste local? Sem catálogo: sim. */
    public function singleEntry(string $code): bool
    {
        return $this->find($code)?->single_entry ?? true;
    }

    /**
     * Locais para a tela e a API: código, nome, entrada única e o que cada um
     * inclui (já fechado).
     *
     * @return list<array{code: string, name: string, single_entry: bool, includes: list<string>}>
     */
    public function options(): array
    {
        if (!$this->available()) {
            return [['code' => AccessArea::CLUBE, 'name' => 'Clube', 'single_entry' => true, 'includes' => []]];
        }

        return $this->active()->map(fn (AccessArea $a) => [
            'code' => $a->code,
            'name' => $a->name,
            'single_entry' => $a->single_entry,
            'includes' => array_values(array_diff(self::closeOver([$a->code], $this->includes()), [$a->code])),
        ])->all();
    }

    /**
     * Validação do campo `access_areas[]` dos formulários de liberação.
     *
     * @return array<string, mixed>
     */
    public function validationRules(string $field = 'access_areas'): array
    {
        return [
            $field => ['nullable', 'array'],
            $field . '.*' => ['string', \Illuminate\Validation\Rule::in(array_column($this->options(), 'code'))],
        ];
    }

    /** Nomes dos códigos como estão, sem fechar (a exclusão). @param iterable<string> $codes */
    public function names(iterable $codes): string
    {
        $codes = collect($codes)->map(fn ($c) => (string) $c)->all();
        $ordered = $this->available()
            ? $this->areas()->keys()->filter(fn (string $c) => in_array($c, $codes, true))->values()->all()
            : $codes;

        return collect($ordered)->map(fn (string $c) => $this->name($c))->implode(' + ');
    }

    /** O nome de um local; o código, se não existir. */
    public function name(?string $code): string
    {
        $code ??= AccessArea::CLUBE;

        return $this->find($code)?->name ?? ($code === AccessArea::CLUBE ? 'Clube' : $code);
    }

    /** @param iterable<string> $codes @return list<int> */
    public function idsFor(iterable $codes): array
    {
        return collect($codes)->map(fn ($c) => $this->areas()->get((string) $c)?->id)
            ->filter()->values()->all();
    }

    /** Nomes dos locais para tela e API ("Clube + Parque Aquático"). @param iterable<string> $codes */
    public function label(iterable $codes): string
    {
        return collect($this->closure($codes))
            ->map(fn (string $c) => $this->name($c))
            ->implode(' + ');
    }

    /**
     * O fecho transitivo puro, sem banco (testado em tests/Unit/AccessAreasTest).
     *
     * @param list<string> $codes
     * @param array<string, list<string>> $includes código → códigos que inclui
     * @return list<string>
     */
    public static function closeOver(array $codes, array $includes): array
    {
        $seen = [];
        $queue = array_values(array_unique($codes));

        while ($queue !== []) {
            $code = array_shift($queue);

            if (isset($seen[$code])) {
                continue;
            }

            $seen[$code] = true;

            foreach ($includes[$code] ?? [] as $included) {
                if (!isset($seen[$included])) {
                    $queue[] = $included;
                }
            }
        }

        return array_keys($seen);
    }

    /** @return Collection<string, AccessArea> */
    private function areas(): Collection
    {
        if ($this->areas !== null) {
            return $this->areas;
        }

        if (!$this->available()) {
            return $this->areas = collect();
        }

        return $this->areas = AccessArea::query()->with('includes')->ordered()->get()->keyBy('code');
    }

    /** @return array<string, list<string>> */
    private function includes(): array
    {
        return $this->includes ??= $this->areas()
            ->map(fn (AccessArea $a) => $a->includes->pluck('code')->all())
            ->all();
    }
}
