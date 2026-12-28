<?php

namespace App\Services\Access;

use App\Models\Access\AccessArea;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cadastro dos locais de acesso (tela Externos › Locais de Acesso,
 * 24/12/2026) — ver docs/funcionalidades/locais-de-acesso.md.
 *
 * Grava o local só por aqui:
 * - o código nasce do nome e nunca muda (vai na API da guarita e nas
 *   liberações gravadas);
 * - o Clube é a base: sempre ativo, entrada única e não inclui nada;
 * - "inclui" não pode fechar um ciclo (A inclui B, que inclui A);
 * - não se apaga local: desativa (as liberações gravadas continuam
 *   apontando para ele).
 */
class AccessAreaWriter
{
    /**
     * @param array{name: string, single_entry?: bool, sort_order?: int|null, active?: bool, includes?: list<string>} $data
     */
    public function create(array $data): AccessArea
    {
        return DB::transaction(function () use ($data) {
            $name = $this->name($data['name'] ?? '');

            $area = AccessArea::create([
                'code' => $this->newCode($name),
                'name' => $name,
                'single_entry' => (bool) ($data['single_entry'] ?? false),
                'sort_order' => $data['sort_order'] ?? ((int) AccessArea::max('sort_order') + 1),
                'active' => (bool) ($data['active'] ?? true),
            ]);

            $this->syncIncludes($area, $data['includes'] ?? []);

            return $area->fresh('includes');
        });
    }

    /**
     * @param array{name: string, single_entry?: bool, sort_order?: int|null, active?: bool, includes?: list<string>} $data
     */
    public function update(AccessArea $area, array $data): AccessArea
    {
        return DB::transaction(function () use ($area, $data) {
            $isClube = $area->code === AccessArea::CLUBE;

            $area->update([
                'name' => $this->name($data['name'] ?? '', $area),
                'sort_order' => $data['sort_order'] ?? $area->sort_order,
                // O Clube é a base de tudo: não se desativa e entra uma vez.
                'single_entry' => $isClube ? true : (bool) ($data['single_entry'] ?? false),
                'active' => $isClube ? true : (bool) ($data['active'] ?? false),
            ]);

            $this->syncIncludes($area, $isClube ? [] : ($data['includes'] ?? []));

            return $area->fresh('includes');
        });
    }

    /** @param list<string> $codes */
    private function syncIncludes(AccessArea $area, array $codes): void
    {
        $codes = array_values(array_unique(array_map('strval', $codes)));

        if (in_array($area->code, $codes, true)) {
            throw ValidationException::withMessages(['includes' => 'Um local não pode incluir a si mesmo.']);
        }

        $targets = AccessArea::whereIn('code', $codes)->get();

        if ($targets->count() !== count($codes)) {
            throw ValidationException::withMessages(['includes' => 'Algum dos locais incluídos não existe.']);
        }

        // O grafo como ficaria, para conferir ciclo.
        $graph = AccessArea::with('includes')->get()
            ->mapWithKeys(fn (AccessArea $a) => [$a->code => $a->includes->pluck('code')->all()])
            ->all();
        $graph[$area->code] = $codes;

        foreach ($codes as $code) {
            if (in_array($area->code, AccessAreas::closeOver([$code], $graph), true)) {
                $name = $targets->firstWhere('code', $code)?->name ?? $code;

                throw ValidationException::withMessages([
                    'includes' => "{$name} já inclui {$area->name}: os dois não podem incluir um ao outro.",
                ]);
            }
        }

        $area->includes()->sync($targets->pluck('id')->all());
    }

    private function name(string $name, ?AccessArea $except = null): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));

        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Informe o nome do local.']);
        }

        $taken = AccessArea::query()
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))
            ->get(['name'])
            ->contains(fn (AccessArea $a) => mb_strtolower($a->name) === mb_strtolower($name));

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'Já existe um local com este nome.']);
        }

        return $name;
    }

    /** Código a partir do nome ("Academia Nova" → academia_nova), único. */
    private function newCode(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 36, '') ?: 'local';
        $code = $base;

        for ($i = 2; AccessArea::where('code', $code)->exists(); $i++) {
            $code = $base . '_' . $i;
        }

        return $code;
    }
}
