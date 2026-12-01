<?php

namespace App\Http\Requests\Docs;

use App\Models\Docs\Doc;
use App\Models\Docs\DocVersion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Criar e editar documentação. Quem pode escrever já passou pela rota
 * (`can:escrever-documentacoes`); a régua de cada documentação fica no
 * controller (Doc::isEditableBy). As tags chegam em `tags[]`, uma por chip,
 * como nos Avisos e no InfoClube (Enter adiciona).
 */
class DocRequest extends FormRequest
{
    public const MAX_SOURCE = 2_000_000;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:500'],
            'format' => ['required', Rule::in(array_keys(DocVersion::FORMATS))],
            'source' => ['required', 'string', 'max:' . self::MAX_SOURCE],
            'status' => ['required', Rule::in([Doc::STATUS_DRAFT, Doc::STATUS_PUBLISHED])],
            'visibility' => ['required', Rule::in([Doc::VISIBILITY_GENERAL, Doc::VISIBILITY_SECTORS])],
            'sector_ids' => ['array'],
            'sector_ids.*' => ['integer'],
            'tags' => ['nullable', 'array', 'max:15'],
            'tags.*' => ['string', 'max:50'],
            'note' => ['nullable', 'string', 'max:300'],
            'minor' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'título',
            'summary' => 'resumo',
            'source' => 'texto',
            'format' => 'formato',
            'visibility' => 'quem lê',
            'note' => 'nota da alteração',
        ];
    }

    public function messages(): array
    {
        return [
            'source.required' => 'Escreva o texto da documentação.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->input('visibility') === Doc::VISIBILITY_SECTORS && empty($this->input('sector_ids'))) {
                    $validator->errors()->add('sector_ids', 'Escolha ao menos um setor, ou deixe a documentação como geral.');
                }

                if (trim(strip_tags((string) $this->input('source'), '<img>')) === '') {
                    $validator->errors()->add('source', 'Escreva o texto da documentação.');
                }
            },
        ];
    }

    /** @return list<string> */
    public function tags(): array
    {
        return array_values(array_filter(array_map(fn ($tag) => ltrim(trim((string) $tag), '#'), (array) $this->input('tags', []))));
    }

    public function docData(): array
    {
        return [
            'title' => trim($this->input('title')),
            'summary' => $this->filled('summary') ? trim($this->input('summary')) : null,
            'format' => $this->input('format'),
            'source' => (string) $this->input('source'),
            'status' => $this->input('status'),
            'visibility' => $this->input('visibility'),
            'sector_ids' => array_map('intval', (array) $this->input('sector_ids', [])),
            'tags' => array_slice($this->tags(), 0, 15),
            'note' => $this->filled('note') ? trim($this->input('note')) : null,
            'minor' => $this->boolean('minor'),
        ];
    }
}
