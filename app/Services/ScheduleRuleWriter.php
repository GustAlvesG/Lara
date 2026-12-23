<?php

namespace App\Services;

use App\Authorization\Permissions as P;
use App\Models\HomeAssistantOverride;
use App\Models\ScheduleRules;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Único caminho de gravação das regras de locação (23/12/2026).
 *
 * Bloqueio com luz: uma regra de exclusão costuma ser evento, e evento precisa
 * de luz. Quem pode mexer na luz (`home-assistant` ou `reservas.luz`) marca
 * "Acender as luzes" e o Lara cria um agendamento "Por horário" do Home
 * Assistant (`HomeAssistantOverride`, `schedule_rule_id`) com as mesmas datas
 * e dias da regra, os contatores das quadras dela e a janela informada. O
 * agendamento segue a regra: editar a regra reescreve o agendamento, e
 * excluir a regra (ou trocá-la para inclusão) apaga o agendamento.
 *
 * Quem não pode mexer na luz não liga nem desliga a luz pela regra; se a regra
 * já tem luz, ela continua acompanhando datas, dias e quadras (a janela fica).
 */
class ScheduleRuleWriter
{
    public const LIGHT_ORIGIN = 'Regra de locação';

    /** Acima dos agendamentos comuns (0), abaixo do comando rápido (1000). */
    public const LIGHT_PRIORITY = 100;

    public static function canManageLights(?Authenticatable $user): bool
    {
        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->any([P::HOME_ASSISTANT, P::RESERVAS_LUZ]);
    }

    /**
     * @param  array  $data  validado pelo ScheduleRuleRequest
     */
    public function save(?ScheduleRules $rule, array $data, ?Authenticatable $user): ScheduleRules
    {
        $canLights = self::canManageLights($user);

        return DB::transaction(function () use ($rule, $data, $user, $canLights) {
            $fields = [
                'name' => trim($data['name']),
                'type' => $data['type'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'start_time' => $data['start_time'] ?? null,
                'end_time' => $data['end_time'] ?? null,
            ];

            if ($rule) {
                $rule->update($fields);
            } else {
                $rule = ScheduleRules::create($fields + ['status_id' => 1]);
            }

            $rule->weekdays()->sync(array_values(array_unique(array_map('intval', $data['weekdays']))));
            $rule->places()->sync(array_values(array_unique(array_map('intval', $data['places']))));
            $rule->load(['weekdays', 'places', 'lightingOverride.windows']);

            $this->syncLights($rule, $data, $canLights, $user?->getAuthIdentifier());

            return $rule->fresh(['weekdays', 'places', 'lightingOverride.windows']);
        });
    }

    public function delete(ScheduleRules $rule): void
    {
        DB::transaction(function () use ($rule) {
            $this->dropLights($rule);
            $rule->weekdays()->detach();
            $rule->places()->detach();
            $rule->delete();
        });
    }

    private function syncLights(ScheduleRules $rule, array $data, bool $canLights, mixed $userId): void
    {
        $existing = $rule->lightingOverride;

        if (! $rule->isExclude()) {
            $this->dropLights($rule);
            return;
        }

        if (! $canLights) {
            if ($existing) {
                $window = $existing->windows->first();
                $this->writeLights($rule, $existing, $window?->turn_on_at, $window?->turn_off_at, $existing->is_active, $userId);
            }
            return;
        }

        if (empty($data['lights'])) {
            $this->dropLights($rule);
            return;
        }

        $this->writeLights($rule, $existing, $data['lights_on'], $data['lights_off'], true, $userId);
    }

    private function writeLights(ScheduleRules $rule, ?HomeAssistantOverride $override, ?string $on, ?string $off, bool $active, mixed $userId): void
    {
        $contactors = $rule->places->pluck('contactor_id')->filter()->unique()->values()->all();

        if ($contactors === [] || ! $on || ! $off) {
            if (! $override) {
                throw ValidationException::withMessages([
                    'lights' => 'Nenhuma das quadras marcadas tem luz cadastrada no Home Assistant. Desmarque "Acender as luzes" ou marque outra quadra.',
                ]);
            }
            // Regra sem quadra com luz (editada por quem não mexe na luz): o agendamento perde o sentido.
            $this->dropLights($rule);
            return;
        }

        $fields = [
            'name' => mb_substr('Bloqueio: ' . $rule->name, 0, 255),
            'mode' => 'schedule_override',
            'priority' => self::LIGHT_PRIORITY,
            'start_date' => $rule->start_date,
            'end_date' => $rule->end_date,
            'is_active' => $active,
            'is_quick' => false,
            'origin' => self::LIGHT_ORIGIN,
            'schedule_rule_id' => $rule->id,
        ];

        if ($override) {
            $override->update($fields);
        } else {
            $override = HomeAssistantOverride::create($fields + ['created_by' => $userId]);
        }

        $override->contactors()->sync($contactors);
        $override->weekdays()->sync($rule->weekdayIds());
        $override->windows()->delete();
        $override->windows()->create([
            'turn_on_at' => substr($on, 0, 5),
            'turn_off_at' => substr($off, 0, 5),
            'state' => 'on',
        ]);
    }

    private function dropLights(ScheduleRules $rule): void
    {
        HomeAssistantOverride::where('schedule_rule_id', $rule->id)->get()->each(function (HomeAssistantOverride $override) {
            $override->windows()->delete();
            $override->contactors()->detach();
            $override->weekdays()->detach();
            $override->delete();
        });
    }
}
