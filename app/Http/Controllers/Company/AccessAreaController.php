<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\Access\AccessArea;
use App\Services\Access\AccessAreas;
use App\Services\Access\AccessAreaWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Externos › Locais de Acesso (24/12/2026): o catálogo de locais do Monitor
 * de Acesso. Gravar só pelo AccessAreaWriter. Permissão externos.locais.
 */
class AccessAreaController extends Controller
{
    public function index(): View
    {
        $areas = AccessArea::with('includes')->ordered()->get();

        // Quantas liberações gravaram cada local (regras, contratos, pontuais, eventos, tipos).
        $grants = DB::table('access_area_grants')
            ->select('access_area_id', DB::raw('count(*) as total'))
            ->groupBy('access_area_id')
            ->pluck('total', 'access_area_id');

        $closure = app(AccessAreas::class);

        return view('companies.access-areas.index', [
            'areas' => $areas,
            'grants' => $grants,
            'includesLabel' => fn (AccessArea $a) => $closure->names(
                array_values(array_diff($closure->closure([$a->code]), [$a->code]))
            ),
        ]);
    }

    public function create(): View
    {
        return view('companies.access-areas.form', [
            'area' => new AccessArea(['single_entry' => false, 'active' => true]),
            'others' => AccessArea::ordered()->get(),
            'selected' => old('includes', [AccessArea::CLUBE]),
        ]);
    }

    public function store(Request $request, AccessAreaWriter $writer): RedirectResponse
    {
        $area = $writer->create($this->validated($request));

        return redirect()->route('company.access-areas.index')
            ->with('success', "Local {$area->name} cadastrado.");
    }

    public function edit(AccessArea $accessArea): View
    {
        return view('companies.access-areas.form', [
            'area' => $accessArea,
            'others' => AccessArea::whereKeyNot($accessArea->id)->ordered()->get(),
            'selected' => old('includes', $accessArea->includes()->pluck('code')->all()),
        ]);
    }

    public function update(Request $request, AccessArea $accessArea, AccessAreaWriter $writer): RedirectResponse
    {
        $area = $writer->update($accessArea, $this->validated($request));

        return redirect()->route('company.access-areas.index')
            ->with('success', "Local {$area->name} atualizado.");
    }

    /** @return array{name: string, single_entry: bool, sort_order: int|null, active: bool, includes: list<string>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'single_entry' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'active' => ['nullable', 'boolean'],
            'includes' => ['nullable', 'array'],
            'includes.*' => ['string', 'max:40'],
        ]);

        return [
            'name' => $data['name'],
            'single_entry' => $request->boolean('single_entry'),
            'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : null,
            'active' => $request->boolean('active'),
            'includes' => array_values($data['includes'] ?? []),
        ];
    }
}
