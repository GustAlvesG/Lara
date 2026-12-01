<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ResolvesAskingUser;

/**
 * Busca nas documentações do módulo Docs em nome de um funcionário: a
 * documentação tem setor, então a busca precisa saber quem pergunta (ver
 * ResolvesAskingUser) — a IA só repete o que a pessoa leria na tela.
 */
class SearchDocRequest extends KeywordSearchRequest
{
    use ResolvesAskingUser;

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->normalizeAskingUser();
    }

    protected function extraRules(): array
    {
        return $this->askingUserRules() + [
            'include_archived' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), $this->askingUserMessages());
    }
}
