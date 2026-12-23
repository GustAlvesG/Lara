<?php

namespace App\Http\Requests\Parking;

use App\Models\Parking\ElectricVehicle;
use App\Services\Images\PhotoReencoder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Cadastro e edição de moto elétrica. A quantidade de fotos (atuais − as que
 * saem + novas), o sócio e a repetição do chassi são conferidos no
 * ElectricVehicleService.
 */
class ElectricVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a rota já pede `siv.motos-eletricas.cadastrar`
    }

    protected function prepareForValidation(): void
    {
        $noChassis = $this->boolean('no_chassis');
        $chassis = is_string($this->input('chassis')) ? $this->input('chassis') : '';

        $this->merge([
            'no_chassis' => $noChassis,
            'chassis' => $noChassis ? null : (ElectricVehicle::normalizeChassis($chassis) ?: null),
        ]);
    }

    public function rules(): array
    {
        return [
            'member_id' => ['required', 'integer', 'min:1'],
            'no_chassis' => ['boolean'],
            'chassis' => ['required_if:no_chassis,false', 'nullable', 'string', 'min:5', 'max:30'],
            'no_chassis_reason' => ['required_if:no_chassis,true', 'nullable', 'string', 'min:3', 'max:255'],
            'brand_model' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:' . ElectricVehicle::MAX_PHOTOS],
            'photos.*' => ['file', 'max:' . PhotoReencoder::MAX_UPLOAD_KB],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'member_id.*' => 'Busque e escolha o sócio.',
            'chassis.required_if' => 'Informe a identificação, ou marque "Sem identificação / ilegível".',
            'chassis.min' => 'A identificação precisa ter pelo menos 5 letras ou números.',
            'chassis.max' => 'A identificação pode ter no máximo 30 letras ou números.',
            'no_chassis_reason.*' => 'Explique por que o veículo está sem identificação (de 3 a 255 letras).',
            'brand_model.max' => 'Marca e modelo: no máximo 80 letras.',
            'color.max' => 'Cor: no máximo 40 letras.',
            'notes.max' => 'Observação: no máximo 1000 letras.',
            'photos.max' => 'São no máximo ' . ElectricVehicle::MAX_PHOTOS . ' fotos por veículo.',
            'photos.*.uploaded' => 'Uma das fotos não chegou inteira. Tente de novo com um arquivo menor.',
            'photos.*.max' => 'Cada foto pode ter no máximo ' . (PhotoReencoder::MAX_UPLOAD_KB / 1024) . ' MB.',
        ];
    }

    /** @return list<\Illuminate\Http\UploadedFile> */
    public function photos(): array
    {
        return array_values($this->file('photos') ?? []);
    }
}
