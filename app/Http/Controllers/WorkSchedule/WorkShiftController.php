<?php

namespace App\Http\Controllers\WorkSchedule;

use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Models\WorkSchedule\WorkScheduleRule;
use App\Models\WorkSchedule\WorkShift;
use App\Services\WorkSchedule\ScheduleAccess;
use App\Services\WorkSchedule\WorkTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Funcionários › Escalas › Turnos: entrada e saída de cada setor
 * (`funcionarios.escala.editar`, régua do setor em ScheduleAccess). O
 * intervalo não se cadastra — o cálculo desconta sozinho.
 *
 * Turno já usado numa escala não se exclui: fica inativo (some da grade para
 * dias novos e continua nos dias já marcados).
 */
class WorkShiftController extends Controller
{
    public function index(Request $request)
    {
        $sectorIds = ScheduleAccess::sectorIds($request->user());
        $sectors = Sector::query()
            ->when($sectorIds !== null, fn ($q) => $q->whereIn('id', $sectorIds))
            ->orderBy('name')
            ->pluck('name', 'id');

        $sectorId = (int) $request->query('sector_id', $sectors->keys()->first());
        abort_unless($sectorId === 0 || $sectors->has($sectorId), 403);

        return view('work-schedules.shifts', [
            'sectors' => $sectors,
            'sectorId' => $sectorId,
            'shifts' => WorkShift::where('sector_id', $sectorId)->withCount('entries')->orderBy('start_time')->get(),
            // O intervalo do setor (Regras da Escala), nunca abaixo do da regra.
            'breakMinutes' => max(
                WorkScheduleRule::effectiveOn(CarbonImmutable::now())?->break_minutes ?? 60,
                min((int) Sector::whereKey($sectorId)->value('work_schedule_break_minutes'), \App\Services\WorkSchedule\Limits::BREAK_MAX),
            ),
            'back' => $request->query('voltar'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        abort_unless(ScheduleAccess::reaches($request->user(), (int) $data['sector_id']), 403);

        WorkShift::create($data + ['active' => true]);

        return $this->back($request, (int) $data['sector_id'])->with('success', "Turno {$data['name']} cadastrado.");
    }

    public function update(Request $request, WorkShift $shift)
    {
        abort_unless(ScheduleAccess::reaches($request->user(), (int) $shift->sector_id), 403);

        $data = $this->validated($request, false);
        $shift->update($data + ['active' => $request->boolean('active')]);

        return $this->back($request, (int) $shift->sector_id)
            ->with('success', "Turno {$shift->name} atualizado. Dias já marcados na escala mantêm o horário antigo; marque de novo para usar o novo.");
    }

    public function destroy(Request $request, WorkShift $shift)
    {
        abort_unless(ScheduleAccess::reaches($request->user(), (int) $shift->sector_id), 403);

        if ($shift->entries()->exists()) {
            $shift->update(['active' => false]);

            return $this->back($request, (int) $shift->sector_id)
                ->with('success', "O turno {$shift->name} já foi usado numa escala: ficou inativo em vez de excluído.");
        }

        $shift->delete();

        return $this->back($request, (int) $shift->sector_id)->with('success', "Turno {$shift->name} excluído.");
    }

    private function validated(Request $request, bool $withSector): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'max:4'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
        ];

        if ($withSector) {
            $rules['sector_id'] = ['required', 'integer', 'exists:sectors,id'];
        }

        $data = $request->validate($rules, [
            'end_time.different' => 'A saída precisa ser diferente da entrada.',
        ], [
            'name' => 'nome', 'code' => 'sigla', 'start_time' => 'entrada', 'end_time' => 'saída', 'sector_id' => 'setor',
        ]);

        $data['code'] = mb_strtoupper(trim($data['code']));

        if (WorkTime::spanMinutes($data['start_time'], $data['end_time']) > 13 * 60) {
            abort(back()->withInput()->with('error', 'O turno passa de 13 horas entre a entrada e a saída. Confira os horários.'));
        }

        return $data;
    }

    private function back(Request $request, int $sectorId)
    {
        $back = $request->input('voltar');

        // Só endereço do próprio Lara: quem chega da grade volta para ela.
        if (is_string($back) && str_starts_with($back, '/') && !str_starts_with($back, '//')) {
            return redirect($back);
        }

        return redirect()->route('work-schedules.shifts.index', ['sector_id' => $sectorId]);
    }
}
