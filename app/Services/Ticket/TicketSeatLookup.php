<?php

namespace App\Services\Ticket;

use App\Exceptions\TicketException;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketEventDay;
use App\Models\Ticket\TicketSeat;
use App\Models\Ticket\TicketType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "De quem é esta mesa?" (03/12/2026): o QR permanente colado no salão abre
 * no site uma tela que mostra os eventos de hoje; a pessoa escolhe o evento,
 * o tipo (Mesa, Bistrô, Camarote…) e digita o número do lugar. O Lara diz se
 * o lugar está livre, reservado ou vendido — e, vendido, para quem, com o
 * nome abreviado ("Maria S.") e o final do código do ingresso, para a pessoa
 * conferir com o ingresso dela. Nada de CPF, e-mail ou nome inteiro: a tela é
 * pública (o QR fica na mesa).
 *
 * Um QR só, para sempre: não depende do evento nem do lugar, porque os mapas
 * são copiados de evento para evento e os lugares mudam de id.
 *
 * "Hoje" = o evento (ou o dia/sessão do evento de vários dias) que começa
 * hoje ou que está acontecendo agora (o baile que passa da meia-noite).
 *
 * Mesa vendida por fora (04/12/2026): `sold`, com o nome abreviado e sem
 * código (`code_hint` e `sold_on` nulos) — ela não tem ingresso.
 */
class TicketSeatLookup
{
    public function __construct(private TicketSeatService $seats)
    {
    }

    /**
     * Os eventos de hoje com lugar marcado, cada um com os dias de hoje e os
     * tipos de lugar (Mesa, Bistrô…) de cada dia.
     *
     * @return Collection<int, array{event: TicketEvent, days: list<?TicketEventDay>, types: Collection<int, TicketType>}>
     */
    public function today(?Carbon $at = null): Collection
    {
        $at ??= now();

        return TicketEvent::with(['days', 'types' => fn ($q) => $q->active()->whereNotNull('ticket_map_id')->with('map', 'day')])
            ->whereIn('status', [TicketEvent::STATUS_PUBLISHED, TicketEvent::STATUS_FINISHED])
            ->where('starts_at', '<=', $at->copy()->endOfDay())
            ->where('ends_at', '>=', $at->copy()->startOfDay())
            ->orderBy('starts_at')
            ->get()
            ->map(function (TicketEvent $event) use ($at) {
                $days = $event->hasDays()
                    ? $event->days->filter(fn (TicketEventDay $d) => $this->isToday($d->starts_at, $d->ends_at, $at))->values()->all()
                    : ($this->isToday($event->starts_at, $event->ends_at, $at) ? [null] : []);
                $dayIds = array_map(fn (?TicketEventDay $d) => $d?->id, $days);
                $types = $event->types->filter(fn (TicketType $t) => in_array($t->ticket_event_day_id, $dayIds, true))->values();

                return ['event' => $event, 'days' => $days, 'types' => $types];
            })
            ->filter(fn (array $row) => $row['types']->isNotEmpty())
            ->values();
    }

    /**
     * A situação de um lugar: `$seat` é o que a pessoa digitou ("12", "M12",
     * "mesa 12"). Tipo de outro evento ou fora de hoje: `type_not_found`;
     * lugar que não existe: `seat_not_found` (com os rótulos do tipo).
     *
     * @return array<string, mixed>
     */
    public function find(int $eventId, int $typeId, string $seat, ?Carbon $at = null): array
    {
        $row = $this->today($at)->first(fn (array $r) => $r['event']->id === $eventId);
        if (! $row) {
            throw new TicketException(TicketException::EVENT_NOT_FOUND, 'Este evento não acontece hoje.', 404);
        }

        /** @var TicketType|null $type */
        $type = $row['types']->firstWhere('id', $typeId);
        if (! $type) {
            throw new TicketException(TicketException::TYPE_NOT_FOUND, 'Esse tipo de lugar não existe neste evento hoje.', 404);
        }

        $layout = $this->seats->layout($type->map, $type->day);
        $candidates = collect($layout['seats'])->filter(fn (array $s) => $s['seat']->soldBy($type))->values();
        $match = $this->match($candidates, $seat);

        if (! $match) {
            throw new TicketException(TicketException::SEAT_NOT_FOUND, "Não achamos o lugar \"{$seat}\" em {$type->name}. Confira o número na mesa.", 404, [
                'labels' => $candidates->map(fn (array $s) => $s['seat']->label)->sort(SORT_NATURAL)->values()->all(),
            ]);
        }

        /** @var TicketSeat $found */
        $found = $match['seat'];
        /** @var Ticket|null $ticket */
        $ticket = $match['ticket'];
        $status = $match['status'];
        /** @var \App\Models\Ticket\TicketSeatHold|null $hold */
        $hold = $match['hold'] ?? null;
        $sold = $status === TicketSeatService::STATUS_SOLD && $ticket !== null;
        // Vendida por fora: sem ingresso, então sem código.
        $external = $status === TicketSeatService::STATUS_SOLD && $ticket === null && $hold !== null;
        $where = $found->label . ' · ' . $type->name . ($type->day ? ' · ' . $type->day->label() : '');

        return [
            'event' => ['id' => $row['event']->id, 'title' => $row['event']->title],
            'day' => $type->day ? ['id' => $type->day->id, 'label' => $type->day->label()] : null,
            'type' => ['id' => $type->id, 'name' => $type->name],
            'map' => ['id' => $type->map->id, 'name' => $type->map->name],
            'seat' => ['label' => $found->label, 'category' => $found->category, 'places' => $found->places],
            'status' => $status,
            'owner' => match (true) {
                $sold => [
                    'name' => self::shortName((string) $ticket->holder_name),
                    'code_hint' => self::codeHint((string) $ticket->code),
                    'sold_on' => $ticket->order?->paid_at?->toDateString(),
                ],
                $external => ['name' => self::shortName($hold->holder_name), 'code_hint' => null, 'sold_on' => null],
                default => null,
            },
            'message' => $external ? rtrim("{$where}: vendido para " . self::shortName($hold->holder_name), '.') . '.' : match ($status) {
                TicketSeatService::STATUS_SOLD => "{$where}: vendido para " . self::shortName((string) $ticket?->holder_name) . ' (ingresso ' . self::codeHint((string) $ticket?->code) . ').',
                TicketSeatService::STATUS_HELD => "{$where}: reservado, com o pagamento em andamento.",
                TicketSeatService::STATUS_FREE, TicketSeatService::STATUS_CAPTIVE => "{$where}: ninguém comprou este lugar.",
                default => "{$where}: ninguém comprou este lugar (ele não está à venda).",
            },
        ];
    }

    /** "Maria Aparecida da Silva" → "Maria S."; um nome só fica como está. */
    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) <= 1) {
            return $parts[0] ?? '—';
        }

        return $parts[0] . ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.';
    }

    /** "CT-48291" → "CT-•••91" (o antigo "ING-ABCD2345" → "ING-•••45"). */
    public static function codeHint(string $code): string
    {
        $dash = strrpos($code, '-');
        $prefix = $dash === false ? '' : substr($code, 0, $dash + 1);

        return $prefix . '•••' . substr($code, -2);
    }

    private function isToday(Carbon $starts, Carbon $ends, Carbon $at): bool
    {
        return $starts->isSameDay($at) || $at->betweenIncluded($starts, $ends);
    }

    /**
     * O lugar digitado: o rótulo igual (sem diferença de maiúscula, espaço
     * ou hífen) ou, se só um lugar do tipo tem esse número, o número ("12"
     * acha "M12" e "Mesa 12").
     *
     * @param  Collection<int, array>  $candidates
     */
    private function match(Collection $candidates, string $typed): ?array
    {
        $norm = fn (string $s) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(\Illuminate\Support\Str::ascii($s)));
        $wanted = $norm($typed);
        if ($wanted === '') {
            return null;
        }

        $exact = $candidates->first(fn (array $s) => $norm($s['seat']->label) === $wanted);
        if ($exact) {
            return $exact;
        }

        $number = ltrim(preg_replace('/\D/', '', $typed), '0');
        if ($number === '') {
            return null;
        }
        $byNumber = $candidates->filter(fn (array $s) => ltrim(preg_replace('/\D/', '', $s['seat']->label), '0') === $number);

        return $byNumber->count() === 1 ? $byNumber->first() : null;
    }
}
