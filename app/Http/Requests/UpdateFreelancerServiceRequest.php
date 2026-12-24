<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesServiceSchedule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFreelancerServiceRequest extends FormRequest
{
    use ValidatesServiceSchedule;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * `total_hours`, `end_date` e `price` não são aceitos como entrada: são
     * derivados de start_time/end_time e do valor da função.
     *
     * O contrato de valor fixo (`pricing_mode` = fixed) recebe o valor em
     * `fixed_price` — ver `pricingRules()`.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge($this->scheduleRules(), $this->pricingRules(), [
            'freelancer_id' => ['required', 'integer', 'exists:freelancers,id'],
            'function_freelancer_id' => ['required', 'integer', 'exists:function_freelancers,id'],
            'location' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status_id' => ['nullable', 'integer', 'exists:status,id'],
            'updated_by' => ['nullable', 'integer', 'exists:users,id'],
        ], app(\App\Services\Access\AccessAreas::class)->validationRules());
    }

    public function attributes(): array
    {
        return [
            'location' => 'evento/local',
            'description' => 'descrição/justificativa',
            'freelancer_id' => 'freelancer',
            'function_freelancer_id' => 'função',
            'start_date' => 'data de início',
            'start_time' => 'horário de início',
            'end_time' => 'horário de término',
            'pricing_mode' => 'forma de cálculo do valor',
            'fixed_price' => 'valor fixo',
        ];
    }

    public function messages(): array
    {
        return $this->pricingMessages();
    }
}
