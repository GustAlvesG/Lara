<?php

namespace App\Http\Controllers\Ticket\Concerns;

use App\Models\Member;
use App\Services\MultiClubes\MemberProfileLookup;
use App\Services\Ticket\TicketBuyer;
use App\Support\Cpf;
use Illuminate\Validation\ValidationException;

/**
 * O sócio no balcão (Emitir e Vender), pelo MultiClubes: com o CPF em mais de
 * um título, pede a matrícula. Erro vira erro de formulário.
 */
trait ResolvesCounterBuyer
{
    protected function memberBuyer(string $cpf, ?string $title, string $field = 'member_cpf', string $titleField = 'member_title'): TicketBuyer
    {
        $cpf = Cpf::digits($cpf);
        $profiles = Cpf::isValid($cpf) ? app(MemberProfileLookup::class)->byCpf($cpf) : [];

        if ($title !== null && trim($title) !== '') {
            $profiles = array_values(array_filter($profiles, fn ($p) => $p->title === trim($title)));
        }

        if ($profiles === []) {
            throw ValidationException::withMessages([$field => 'Não há sócio de título ativo com este CPF' . ($title ? ' nesta matrícula' : '') . '. Venda como não sócio.']);
        }

        $titles = array_values(array_unique(array_map(fn ($p) => $p->title, $profiles)));
        if (count($titles) > 1) {
            throw ValidationException::withMessages([$titleField => 'Este CPF está em mais de um título (' . implode(', ', $titles) . '): informe a matrícula.']);
        }

        return TicketBuyer::member($profiles[0], Member::where('cpf', $cpf)->first());
    }
}
