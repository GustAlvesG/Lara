<?php

namespace App\Models\Concerns;

use App\Models\Access\AccessArea;
use App\Services\Access\AccessAreas;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * Liberação que diz em quais locais de acesso vale (24/12/2026): regra de
 * terceirizado, contrato de freelancer, liberação pontual, evento e tipo de
 * ingresso. Ver docs/funcionalidades/locais-de-acesso.md.
 *
 * Sem linha em `access_area_grants` a liberação vale só no Clube. Gravar só
 * por `syncAccessAreas` (fecha pela inclusão: Parque traz o Clube).
 */
trait GrantsAccessAreas
{
    public function accessAreas(): MorphToMany
    {
        return $this->morphToMany(AccessArea::class, 'grantable', 'access_area_grants')->withTimestamps();
    }

    /**
     * Códigos dos locais que esta liberação libera, já fechados pela inclusão.
     *
     * @return list<string>
     */
    public function grantedAccessAreaCodes(): array
    {
        $service = app(AccessAreas::class);

        if (!$service->available()) {
            return [AccessArea::CLUBE];
        }

        $codes = $this->relationLoaded('accessAreas')
            ? $this->accessAreas->pluck('code')->all()
            : $this->accessAreas()->pluck('code')->all();

        return $service->closure($codes);
    }

    /**
     * Os códigos gravados nesta liberação, sem fechar e sem o padrão: vazio
     * quer dizer "não escolheu" (o tipo de ingresso sem local usa o do evento).
     *
     * @return list<string>
     */
    public function ownAccessAreaCodes(): array
    {
        if (!app(AccessAreas::class)->available() || !$this->exists) {
            return [];
        }

        return $this->relationLoaded('accessAreas')
            ? $this->accessAreas->pluck('code')->values()->all()
            : $this->accessAreas()->pluck('code')->all();
    }

    /**
     * Troca os locais desta liberação. Recebe códigos; grava o conjunto
     * fechado pela inclusão. Vazio volta ao padrão (só o Clube) — ou, com
     * `$emptyInherits` (tipo de ingresso), apaga e passa a herdar. Com
     * `$close` falso (regra de exclusão) grava como veio: bloquear o Parque
     * não bloqueia o Clube.
     *
     * @param iterable<string> $codes
     */
    public function syncAccessAreas(iterable $codes, bool $emptyInherits = false, bool $close = true): void
    {
        $service = app(AccessAreas::class);

        if (!$service->available()) {
            return;
        }

        $codes = collect($codes)->all();
        $ids = match (true) {
            $codes === [] && $emptyInherits => [],
            !$close => $service->idsFor(array_values(array_filter($codes, fn ($c) => $service->find((string) $c) !== null))),
            default => $service->idsFor($service->closure($codes)),
        };
        $this->accessAreas()->sync($ids);
        $this->unsetRelation('accessAreas');
    }
}
