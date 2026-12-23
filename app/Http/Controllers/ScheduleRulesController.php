<?php

namespace App\Http\Controllers;

use App\Http\Requests\ScheduleRuleRequest;
use App\Models\Contactor;
use App\Models\PlaceGroup;
use App\Models\ScheduleRules;
use App\Services\ScheduleRuleWriter;
use App\Services\ScheduleRulesService;
use App\Services\SchedulesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Regras de locação de uma modalidade (quadras e espaços sociais). Telas em
 * location/rule; o formulário envia por fetch e recebe JSON (erros por campo
 * ou o endereço da modalidade). Gravar só pelo ScheduleRuleWriter, que também
 * cuida do agendamento de luz do bloqueio. Rotas sob `reservas.configurar`.
 */
class ScheduleRulesController extends Controller
{
    protected ScheduleRulesService $scheduleRuleService;
    protected SchedulesService $schedulesService;

    public function __construct(ScheduleRulesService $scheduleRuleService, SchedulesService $schedulesService)
    {
        $this->scheduleRuleService = $scheduleRuleService;
        $this->schedulesService = $schedulesService;
    }

    public function create(Request $request, int $groupId)
    {
        $group = PlaceGroup::with('places')->findOrFail($groupId);

        return view('location.rule.create', $this->formData($request, $group, null));
    }

    public function store(ScheduleRuleRequest $request, ScheduleRuleWriter $writer): JsonResponse
    {
        $rule = $writer->save(null, $request->validated(), $request->user());

        return $this->saved($request, $rule, 'Regra criada.');
    }

    public function edit(Request $request, int $id)
    {
        $rule = ScheduleRules::with(['places', 'lightingOverride.windows'])->findOrFail($id);

        return view('location.rule.edit', $this->formData($request, $this->groupOf($rule), $rule));
    }

    public function update(ScheduleRuleRequest $request, ScheduleRuleWriter $writer, int $id): JsonResponse
    {
        $rule = ScheduleRules::with(['places', 'lightingOverride.windows'])->findOrFail($id);

        if ((int) $this->groupOf($rule)->id !== (int) $request->input('place_group_id')) {
            abort(422, 'A regra é de outra modalidade.');
        }

        $rule = $writer->save($rule, $request->validated(), $request->user());

        return $this->saved($request, $rule, 'Regra atualizada.');
    }

    public function destroy(ScheduleRuleWriter $writer, int $id)
    {
        $rule = ScheduleRules::with(['places', 'lightingOverride'])->findOrFail($id);
        $group = $this->groupOf($rule);
        $hadLights = $rule->lightingOverride !== null;

        $writer->delete($rule);

        return redirect()->route('place-group.show', $group->id)
            ->with('success', $hadLights ? 'Regra excluída, junto com o agendamento de luz dela.' : 'Regra excluída.');
    }

    private function saved(Request $request, ScheduleRules $rule, string $message): JsonResponse
    {
        $group = $this->groupOf($rule);

        if ($rule->lightingOverride) {
            $message .= ' As luzes acendem pelo agendamento "' . $rule->lightingOverride->name . '" do Home Assistant.';
        }

        $request->session()->flash('success', $message);

        return response()->json([
            'ok' => true,
            'id' => $rule->id,
            'redirect' => route('place-group.show', $group->id) . '#regras',
        ]);
    }

    private function groupOf(ScheduleRules $rule): PlaceGroup
    {
        $groupId = $rule->places->first()?->place_group_id;
        abort_unless($groupId, 404, 'Regra sem quadra vinculada.');

        return PlaceGroup::with('places')->findOrFail($groupId);
    }

    private function formData(Request $request, PlaceGroup $group, ?ScheduleRules $rule): array
    {
        $places = $group->places->sortBy([['status_id', 'asc'], ['name', 'asc']])->values();
        $contactors = Contactor::whereIn('id', $places->pluck('contactor_id')->filter()->unique())->pluck('name', 'id');

        return [
            'group' => $group,
            'rule' => $rule,
            'places' => $places,
            'contactors' => $contactors,
            'canLights' => ScheduleRuleWriter::canManageLights($request->user()),
        ];
    }

    private function getRules($place_id)
    {
        $rules = ScheduleRules::whereHas('places', function ($query) use ($place_id) {
            // A coluna 'place_id' é verificada na tabela pivot 'place_schedule_rule'
            $query->where('place_id', $place_id); 
        })->get();

        return $rules;
    }

    public function getScheduledDates($place_id)
    {

        // Opcional: busca os registros do pivot junto com os dados da schedule_rules
        $withRules = $this->getRules($place_id)->where('type', 'include');

        $dates = [];

        foreach ($withRules as $item) {
            // Keep only the dates between start_date and end_date
            $currentDate = $item->start_date;
            $endDate = $item->end_date;
            while ($currentDate <= $endDate) {
                //Check if date is not already in the array and different from today is less than maximum_antecedence
                $diff = (strtotime($currentDate) - strtotime(date('Y-m-d'))) / (60 * 60 * 24);
                if ($diff >= 0 && $diff <= $item->maximum_antecedence && !in_array($currentDate, $dates)) {
                    $dates[] = $currentDate;
                }
                $currentDate = date('Y-m-d', strtotime($currentDate . ' +1 day'));
            }

        }
        return response()->json($dates, 200);
    }

    public function getTimeOptions(Request $request)
    {
        try {
            $place_id = $request->input('place_id');
            $date = $request->input('date') ?? date('Y-m-d');
            $member_id = $request->input('member_id');

            $timeOptions = $this->scheduleRuleService->getTimeOptions($place_id, $date, $member_id);

            $limit = $this->scheduleRuleService->getLimit($place_id, $request->input('member_id'), $date);

        }
        catch (\Exception $e) {
            return response()->json(['error' => 'Invalid input: ' . $e->getMessage()], 400);
        }
        
        return response()->json(
            ['options' => $timeOptions, 'limit' => $limit]
        , 200);


    }

}
