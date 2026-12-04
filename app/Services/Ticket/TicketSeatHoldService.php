<?php

namespace App\Services\Ticket;

use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketMap;
use App\Models\Ticket\TicketSeat;
use App\Models\Ticket\TicketSeatClaim;
use App\Models\Ticket\TicketSeatHold;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mesas vendidas por fora (04/12/2026): o evento começou a ser vendido antes
 * de estar no Lara (ou por outro canal) e só se sabe o nome de quem ficou com
 * a mesa e se é sócio. Guardar a mesa aqui a tira da venda (site, balcão e
 * emissão a veem vendida) e mostra de quem é na ocupação e no "De quem é esta
 * mesa?". Não gera ingresso, não entra no financeiro nem no check-in.
 *
 * Grava com a linha do evento travada (como o pedido) e o índice único
 * (lugar, dia) segura a corrida entre duas gravações.
 *
 * Mesa cativa ainda guardada (04/12/2026): pode ser vendida por fora, mas só
 * com a confirmação de quem grava (`$confirmCaptive`); sem ela, o Lara diz de
 * quem é a cativa e pede para confirmar.
 */
class TicketSeatHoldService
{
    /** Todos os dias do evento (no evento de vários dias). */
    public const ALL_DAYS = 'all';

    /**
     * Guarda os lugares (rótulos, "M1, M2, 12") para a pessoa, no dia
     * escolhido (`$dayId`: id do dia, ALL_DAYS ou null no evento sem dias).
     *
     * @return Collection<int, TicketSeatHold>
     */
    public function hold(TicketEvent $event, TicketMap $map, string $labels, int|string|null $dayId, string $name, bool $member, ?string $note, ?User $user, bool $confirmCaptive = false): Collection
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') {
            throw ValidationException::withMessages(['holder_name' => 'Informe o nome de quem ficou com a mesa.']);
        }

        $seats = $this->seatsFromLabels($map, $labels);
        $dayKeys = $this->dayKeys($event, $dayId);

        return DB::transaction(function () use ($event, $seats, $dayKeys, $name, $member, $note, $user, $confirmCaptive) {
            TicketEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            $problems = [];
            foreach ($seats as $seat) {
                foreach ($dayKeys as $dayKey) {
                    if ($problem = $this->problem($seat, $dayKey, $event)) {
                        $problems[] = $problem;
                    }
                }
            }
            if ($problems !== []) {
                throw ValidationException::withMessages(['seats' => array_values(array_unique($problems))]);
            }

            $captives = array_values(array_filter($seats, fn (TicketSeat $s) => $s->captiveHeld($event)));
            if ($captives !== [] && ! $confirmCaptive) {
                throw ValidationException::withMessages(['confirm_captive' => array_map(
                    fn (TicketSeat $s) => "{$s->label} é mesa cativa de {$s->captiveOwnerLabel()}. Confira e marque \"Guardar mesmo sendo mesa cativa\".",
                    $captives,
                )]);
            }

            $created = collect();
            try {
                foreach ($seats as $seat) {
                    foreach ($dayKeys as $dayKey) {
                        $created->push(TicketSeatHold::create([
                            'ticket_event_id' => $event->id,
                            'ticket_seat_id' => $seat->id,
                            'day_key' => $dayKey,
                            'holder_name' => mb_substr($name, 0, 120),
                            'member' => $member,
                            'note' => filled($note) ? mb_substr(trim($note), 0, 255) : null,
                            'created_by' => $user?->id,
                            'created_by_name' => $user?->name,
                        ]));
                    }
                }
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['seats' => 'Outra pessoa acabou de guardar um desses lugares. Confira a lista e tente de novo.']);
            }

            return $created;
        });
    }

    /** Tira a reserva: o lugar volta à venda naquele dia. */
    public function release(TicketSeatHold $hold): void
    {
        $hold->delete();
    }

    /**
     * As reservas por fora do mapa, na ordem dos lugares (M1, M2… M10) e,
     * no mesmo lugar, dos dias.
     *
     * @return Collection<int, TicketSeatHold>
     */
    public function forMap(TicketMap $map): Collection
    {
        return TicketSeatHold::with('seat')
            ->whereIn('ticket_seat_id', $map->seats()->pluck('id'))
            ->get()
            // Comparação explícita: sortBy com array + SORT_NATURAL dá "Array
            // to string conversion" assim que há duas reservas.
            ->sort(fn (TicketSeatHold $a, TicketSeatHold $b) => TicketSeat::compareLabels($a->seat->label, $b->seat->label)
                ?: $a->day_key <=> $b->day_key)
            ->values();
    }

    /**
     * Os lugares que ainda podem ser guardados (04/12/2026), para a lista da
     * tela: por dia (`day_key`, 0 no evento sem dias) e, no evento de vários
     * dias, em ALL_DAYS os livres em todos os dias. Fora: lugar com ingresso,
     * já vendido por fora, desativado ou bloqueado no Lara (total ou só
     * local). Na ordem das mesas. A cativa entra (guarda com confirmação).
     *
     * @return array<int|string, list<string>>
     */
    public function availableLabels(TicketEvent $event, TicketMap $map): array
    {
        $event->loadMissing('days');
        $seats = TicketSeat::sortByLabel($map->seats()->get())
            ->filter(fn (TicketSeat $s) => $s->active && ! $s->blockedFor(site: false));
        $ids = $map->seats()->pluck('id');

        $taken = [];
        TicketSeatClaim::whereIn('ticket_seat_id', $ids)
            ->whereIn('ticket_id', Ticket::occupying()->select('tickets.id'))
            ->get(['ticket_seat_id', 'day_key'])
            ->each(function (TicketSeatClaim $c) use (&$taken) { $taken[$c->day_key][$c->ticket_seat_id] = true; });
        TicketSeatHold::whereIn('ticket_seat_id', $ids)->get(['ticket_seat_id', 'day_key'])
            ->each(function (TicketSeatHold $h) use (&$taken) { $taken[$h->day_key][$h->ticket_seat_id] = true; });

        $dayKeys = $event->hasDays() ? $event->days->pluck('id')->map(fn ($id) => (int) $id)->all() : [0];
        $free = fn (int $dayKey) => $seats->reject(fn (TicketSeat $s) => isset($taken[$dayKey][$s->id]))->pluck('label')->values()->all();

        $result = [];
        foreach ($dayKeys as $dayKey) {
            $result[$dayKey] = $free($dayKey);
        }
        if ($event->hasDays()) {
            $result[self::ALL_DAYS] = $seats->filter(fn (TicketSeat $s) => collect($dayKeys)->every(fn (int $k) => ! isset($taken[$k][$s->id])))->pluck('label')->values()->all();
        }

        return $result;
    }

    /** Por que o lugar não pode ser guardado no dia (null = pode). */
    private function problem(TicketSeat $seat, int $dayKey, TicketEvent $event): ?string
    {
        $day = $dayKey !== 0 ? $event->days->firstWhere('id', $dayKey)?->label() : null;
        $where = $seat->label . ($day ? " ({$day})" : '');

        if (! $seat->active) {
            return "{$seat->label} está desativada no mapa.";
        }
        if ($seat->blockedFor(site: false)) {
            return "{$seat->label} está bloqueada ({$seat->blockLabel()}). Para guardá-la, tire o bloqueio no desenho do mapa.";
        }

        $hold = TicketSeatHold::where('ticket_seat_id', $seat->id)->where('day_key', $dayKey)->first();
        if ($hold) {
            return "{$where} já está vendida por fora para {$hold->ownerLabel()}.";
        }

        $claim = TicketSeatClaim::where('ticket_seat_id', $seat->id)->where('day_key', $dayKey)->first();
        if ($claim && Ticket::occupying()->whereKey($claim->ticket_id)->exists()) {
            $ticket = Ticket::find($claim->ticket_id);

            return "{$where} já tem ingresso no Lara ({$ticket?->holder_name}, pedido #{$ticket?->ticket_order_id}).";
        }

        return null;
    }

    /** @return list<int> */
    private function dayKeys(TicketEvent $event, int|string|null $dayId): array
    {
        $event->loadMissing('days');

        if (! $event->hasDays()) {
            return [0];
        }

        if ($dayId === self::ALL_DAYS) {
            return $event->days->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $day = $event->days->firstWhere('id', (int) $dayId);
        if (! $day) {
            throw ValidationException::withMessages(['day' => 'Escolha o dia (ou todos os dias) do evento.']);
        }

        return [(int) $day->id];
    }

    /**
     * "M1, M2; m3 12" → os lugares do mapa. Aceita o rótulo (sem diferença de
     * maiúscula, espaço ou hífen) ou só o número, se um lugar só tem esse número.
     *
     * @return list<TicketSeat>
     */
    private function seatsFromLabels(TicketMap $map, string $labels): array
    {
        $typed = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\n]+/', $labels) ?: []), fn ($t) => $t !== '')));
        if ($typed === []) {
            throw ValidationException::withMessages(['seats' => 'Informe os lugares (ex.: M12, M13).']);
        }

        $all = $map->seats()->get();
        $norm = fn (string $s) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(Str::ascii($s)));
        $number = fn (string $s) => ltrim(preg_replace('/\D/', '', $s), '0');

        $found = [];
        $missing = [];
        foreach ($typed as $text) {
            $seat = $all->first(fn (TicketSeat $s) => $norm($s->label) === $norm($text));
            if (! $seat && $number($text) !== '') {
                $byNumber = $all->filter(fn (TicketSeat $s) => $number($s->label) === $number($text));
                $seat = $byNumber->count() === 1 ? $byNumber->first() : null;
            }
            $seat ? $found[$seat->id] = $seat : $missing[] = $text;
        }

        if ($missing !== []) {
            throw ValidationException::withMessages(['seats' => 'Não achei no mapa: ' . implode(', ', $missing) . '. Use o rótulo do lugar, como no desenho (ex.: M12).']);
        }

        return array_values($found);
    }
}
