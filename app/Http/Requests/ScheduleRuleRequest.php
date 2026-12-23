<?php

namespace App\Http\Requests;

use App\Models\Place;
use App\Models\ScheduleRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Regra de locação (criação e edição). A permissão (`reservas.configurar`) é
 * da rota; aqui só a forma dos dados. As quadras precisam ser do grupo da
 * regra, e a luz só é conferida quando foi pedida — se quem salva pode mexer
 * na luz, decide o ScheduleRuleWriter.
 */
class ScheduleRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $allDay = $this->boolean('all_day');

        $this->merge([
            'all_day' => $allDay,
            'lights' => $this->boolean('lights'),
            'start_time' => $allDay ? null : ($this->input('start_time') ?: null),
            'end_time' => $allDay ? null : ($this->input('end_time') ?: null),
            'end_date' => $this->input('end_date') ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'place_group_id' => ['required', 'integer', 'exists:place_groups,id'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:' . ScheduleRules::TYPE_INCLUDE . ',' . ScheduleRules::TYPE_EXCLUDE],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:1,7'],
            'all_day' => ['boolean'],
            'start_time' => ['required_if:all_day,false', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_if:all_day,false', 'nullable', 'date_format:H:i', 'after:start_time'],
            'places' => ['required', 'array', 'min:1'],
            'places.*' => ['integer'],
            'lights' => ['boolean'],
            'lights_on' => ['exclude_unless:lights,true', 'required', 'date_format:H:i'],
            'lights_off' => ['exclude_unless:lights,true', 'required', 'date_format:H:i', 'different:lights_on'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Dê um nome à regra.',
            'name.max' => 'O nome pode ter no máximo 255 letras.',
            'type.*' => 'Escolha se a regra bloqueia ou abre horários.',
            'start_date.required' => 'Informe a data de início.',
            'start_date.date' => 'Data de início inválida.',
            'end_date.date' => 'Data de término inválida.',
            'end_date.after_or_equal' => 'A data de término não pode ser antes do início.',
            'weekdays.*' => 'Marque pelo menos um dia da semana.',
            'start_time.required_if' => 'Informe o horário de início, ou marque "O dia inteiro".',
            'end_time.required_if' => 'Informe o horário de término, ou marque "O dia inteiro".',
            'start_time.date_format' => 'Horário de início inválido.',
            'end_time.date_format' => 'Horário de término inválido.',
            'end_time.after' => 'O término precisa ser depois do início, no mesmo dia.',
            'places.*' => 'Marque pelo menos uma quadra.',
            'lights_on.*' => 'Informe a hora de acender as luzes.',
            'lights_off.required' => 'Informe a hora de apagar as luzes.',
            'lights_off.date_format' => 'Hora de apagar inválida.',
            'lights_off.different' => 'Acender e apagar precisam ser em horários diferentes.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['place_group_id', 'places'])) {
                    return;
                }

                $ids = array_map('intval', (array) $this->input('places'));
                $ofGroup = Place::whereIn('id', $ids)
                    ->where('place_group_id', (int) $this->input('place_group_id'))
                    ->count();

                if ($ofGroup !== count(array_unique($ids))) {
                    $validator->errors()->add('places', 'Marque só quadras desta modalidade.');
                }
            },
        ];
    }
}
