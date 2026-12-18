<?php

namespace App\Services\Signature\Contracts;

use App\Models\Sector;
use App\Models\SignatureContractClause;
use App\Models\User;
use App\Services\Signature\Directors\DirectorAreaService;
use Illuminate\Support\Str;

/**
 * O que o editor em tela cheia precisa e não depende do documento aberto
 * (11/12/2026): é o mesmo para o contrato e para o modelo do setor, que
 * passou a abrir no mesmo editor. Antes ficava só no ContractController.
 */
class ContractEditorOptions
{
    public function __construct(private ContractClub $club, private DirectorAreaService $directors)
    {
    }

    /** Tipos de variável, CNPJs do clube, diretores, papéis e o texto-base da qualificação. */
    public function shared(): array
    {
        return [
            'types' => ContractVariables::LABELS,
            'inputs' => ContractVariables::INPUTS,
            'guess' => ContractVariables::GUESS,
            'common' => ContractVariables::COMMON,
            'establishments' => $this->club->establishmentOptions(),
            'president' => $this->club->president()['name'] ?? null,
            'presidentArea' => config('signature.contracts.president_area'),
            'directors' => $this->directors->options(),
            'partyRoles' => ContractContent::PARTY_ROLES,
            'signerParties' => ContractContent::SIGNER_PARTIES,
            // Clube contratado (18/12/2026): os rótulos trocam conforme o papel escolhido na aba Partes.
            'clubRoles' => ContractContent::CLUB_ROLES,
            'clubTerms' => ContractContent::CLUB_TERMS,
            'partyTerms' => ContractContent::PARTY_TERMS,
            'partyRolesContracted' => ContractContent::partyRoles(['club_role' => ContractContent::CLUB_CONTRATADA]),
            'signerPartiesContracted' => ContractContent::signerParties(['club_role' => ContractContent::CLUB_CONTRATADA]),
            // Texto-base da qualificação (11/12/2026): os padrões e os campos, para a aba Partes.
            'qualification' => ContractQualification::forEditor(),
        ];
    }

    /**
     * Para a janela "Salvar na biblioteca" (11/12/2026): onde o usuário pode
     * gravar (os setores dele), qual vem marcado (o do documento, se for dele)
     * e as categorias que esses setores já usam, como sugestão.
     */
    public function library(User $user, ?int $sectorId): array
    {
        $ids = $user->sectorIds();
        $setores = $ids === [] ? collect() : Sector::whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);

        return [
            'sectors' => $setores->map(fn(Sector $s) => ['id' => $s->id, 'name' => $s->name])->values()->all(),
            'sectorId' => $setores->contains('id', $sectorId) ? $sectorId : $setores->first()?->id,
            'categories' => $ids === [] ? [] : SignatureContractClause::whereIn('sector_id', $ids)
                ->whereNotNull('category')
                ->where('category', '!=', '')
                ->distinct()
                ->orderBy('category')
                ->pluck('category')
                ->all(),
            'store' => route('contract-library.store'),
            'update' => route('contract-library.update', ['signatureContractClause' => '__ID__']),
        ];
    }

    /** Título comparável: sem acento, sem caixa e sem espaço sobrando ("Foro" = "FORO " = "fóro"). */
    public static function titleKey(?string $titulo): string
    {
        return (string) Str::of((string) $titulo)->ascii()->lower()->squish();
    }
}
