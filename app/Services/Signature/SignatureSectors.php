<?php

namespace App\Services\Signature;

use App\Models\Sector;
use App\Models\SignatureTemplate;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * A régua de setor do módulo Assinaturas (29/12/2026).
 *
 * Decisões do usuário:
 *  - cada setor só vê e conduz os próprios documentos, inclusive na revisão;
 *  - setor de acesso total (Gerência, Diretoria, TI) vê tudo;
 *  - o modelo é de um ou mais setores; o documento, de um só: o de quem gerou.
 *
 * O setor se SOMA à permissão, nunca a substitui — quem cruza os dois é a
 * SignatureDocumentPolicy (documento) e o TemplateController (modelo). Em
 * consulta: `SignatureDocument::visibleTo` e `SignatureTemplate::usableBy`.
 *
 * Documento de contrato não passa por aqui: vale o setor do contrato.
 */
class SignatureSectors
{
    /** Vê os documentos e modelos de todos os setores, e os sem setor. */
    public function seesAll(User $user): bool
    {
        return $user->hasFullAccess();
    }

    /** O setor (de um documento, por exemplo) está ao alcance da pessoa? */
    public function covers(User $user, ?int $sectorId): bool
    {
        return $this->seesAll($user)
            || ($sectorId !== null && in_array($sectorId, $user->sectorIds(), true));
    }

    /** A pessoa usa este modelo: um dos setores dele é dela. */
    public function usesTemplate(User $user, SignatureTemplate $template): bool
    {
        return $this->seesAll($user)
            || array_intersect($template->sectorIds(), $user->sectorIds()) !== [];
    }

    /**
     * Os setores que a pessoa pode dar a algo sem modelo (PDF enviado pronto,
     * termo de menores): os dela; todos, com acesso total.
     *
     * @return Collection<int, Sector>
     */
    public function choices(User $user): Collection
    {
        return $this->seesAll($user)
            ? Sector::orderBy('name')->get(['id', 'name'])
            : $this->byIds($user->sectorIds());
    }

    /**
     * Os setores que um documento deste modelo pode ter: os da pessoa que usam
     * o modelo. Com acesso total, os do modelo e os dela.
     *
     * @return Collection<int, Sector>
     */
    public function documentChoices(User $user, SignatureTemplate $template): Collection
    {
        return $this->byIds($this->seesAll($user)
            ? array_merge($template->sectorIds(), $user->sectorIds())
            : array_intersect($template->sectorIds(), $user->sectorIds()));
    }

    /**
     * A escolha do formulário, conferida contra as opções. Com uma opção só, o
     * formulário não pergunta e ela vale. Null = falta escolher, ou a escolha
     * não é permitida.
     *
     * @param  Collection<int, Sector>  $choices
     */
    public function pick(Collection $choices, mixed $value): ?Sector
    {
        if ($value === null || $value === '') {
            return $choices->count() === 1 ? $choices->first() : null;
        }

        return $choices->firstWhere('id', (int) $value);
    }

    /**
     * O setor de um documento gerado sem formulário (contrato da reserva
     * social): um setor de quem gerou que use o modelo; senão, o do modelo.
     */
    public function automatic(SignatureTemplate $template, ?User $user): ?Sector
    {
        $doModelo = $template->sectorIds();
        $comuns = $user ? array_intersect($doModelo, $user->sectorIds()) : [];

        return $this->byIds($comuns ?: $doModelo)->first();
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Sector>
     */
    private function byIds(array $ids): Collection
    {
        return $ids === []
            ? collect()
            : Sector::whereIn('id', array_values(array_unique($ids)))->orderBy('name')->get(['id', 'name']);
    }
}
