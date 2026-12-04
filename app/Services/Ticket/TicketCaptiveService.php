<?php

namespace App\Services\Ticket;

use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketMap;
use App\Models\Ticket\TicketSeat;
use App\Services\MultiClubes\MemberProfile;
use App\Services\MultiClubes\MemberProfileLookup;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Mesa cativa (docs/funcionalidades/ingressos.md): o lugar do mapa guardado
 * para uma matrícula (título). Até o evento liberar (`captive_release_days`
 * dias antes do início), só um sócio desse título compra o lugar — pelo site
 * ou no balcão; depois, é um lugar comum. A regra de venda fica no
 * TicketOrderService (`seat_captive`); aqui, o cadastro.
 *
 * Vale para todos os dias do evento. Copiar o mapa leva as cativas junto.
 *
 * Não sócio (04/12/2026): a cativa guarda o lugar só com o nome
 * (`assignGuest`; não há CPF dessas pessoas). O site não a vende (aparece
 * como "mesa reservada"); o balcão vende com confirmação de que quem compra
 * é a pessoa.
 */
class TicketCaptiveService
{
    public const STATE_BOUGHT = 'bought';
    public const STATE_WAITING = 'waiting';
    public const STATE_RELEASED = 'released';
    public const STATE_OTHER = 'other';

    /** @var array<string, string> */
    public const STATE_LABELS = [
        self::STATE_BOUGHT => 'Comprada pelo dono',
        self::STATE_WAITING => 'Aguardando a compra',
        self::STATE_RELEASED => 'Liberada para a venda geral',
        self::STATE_OTHER => 'Vendida a outra pessoa',
    ];

    public function __construct(private MemberProfileLookup $profiles)
    {
    }

    /**
     * Guarda o lugar para a matrícula. O nome do titular vem do MultiClubes;
     * MultiClubes fora do ar, fica o nome digitado. Matrícula que o
     * MultiClubes não conhece é recusada.
     */
    public function assign(TicketSeat $seat, string $title, ?string $name = null): TicketSeat
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 20) {
            throw ValidationException::withMessages(['captive_title' => 'Informe a matrícula (até 20 caracteres).']);
        }

        $profiles = null;
        try {
            $profiles = $this->profiles->byTitle($title);
        } catch (\Throwable $e) {
            Log::warning('Ingressos: MultiClubes indisponível ao cadastrar mesa cativa; fica o nome digitado.', ['title' => $title, 'error' => $e->getMessage()]);
        }

        if ($profiles === []) {
            throw ValidationException::withMessages(['captive_title' => "A matrícula {$title} não tem título ativo no cadastro do clube."]);
        }

        $titular = $profiles ? (collect($profiles)->first(fn (MemberProfile $p) => $p->titular) ?? $profiles[0]) : null;
        $name = $titular?->name ?? (filled($name) ? mb_substr(trim($name), 0, 255) : null);

        $seat->update(['captive_title' => $titular?->title ?? $title, 'captive_name' => $name]);

        return $seat;
    }

    /** Guarda o lugar para um não sócio, só pelo nome. Vende só no balcão. */
    public function assignGuest(TicketSeat $seat, string $name): TicketSeat
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') {
            throw ValidationException::withMessages(['captive_name' => 'Informe o nome de quem fica com a mesa.']);
        }

        $seat->update(['captive_title' => null, 'captive_name' => mb_substr($name, 0, 255)]);

        return $seat;
    }

    public function clear(TicketSeat $seat): void
    {
        $seat->update(['captive_title' => null, 'captive_name' => null]);
    }

    /** @return int quantas cativas saíram */
    public function clearAll(TicketMap $map): int
    {
        return $map->seats()->captive()->update(['captive_title' => null, 'captive_name' => null]);
    }

    /** Dias antes do início em que as cativas viram lugar comum (null = só tirando a cativa). */
    public function setReleaseDays(TicketEvent $event, ?int $days): TicketEvent
    {
        if ($days !== null && ($days < 0 || $days > 365)) {
            throw ValidationException::withMessages(['captive_release_days' => 'Informe de 0 a 365 dias.']);
        }

        $event->update(['captive_release_days' => $days]);

        return $event;
    }

    /**
     * As cativas do mapa com a situação de cada uma: comprada pela matrícula,
     * aguardando, liberada (prazo passou) ou vendida a outra pessoa (depois da
     * liberação). Um lugar pode ter um ingresso por dia: conta qualquer dia.
     *
     * @return list<array{seat: TicketSeat, state: string, tickets: \Illuminate\Support\Collection<int, Ticket>}>
     */
    public function rows(TicketMap $map): array
    {
        $map->loadMissing('event');
        $released = $map->event->captivesReleased();
        $releaseAt = $map->event->captiveReleaseAt();

        $seats = TicketSeat::sortByLabel($map->seats()->captive()->get());
        $tickets = Ticket::occupying()->with('order')
            ->whereIn('ticket_seat_id', $seats->pluck('id'))
            ->get()
            ->groupBy('ticket_seat_id');

        return $seats->map(function (TicketSeat $seat) use ($tickets, $released, $releaseAt) {
            $mine = ($tickets[$seat->id] ?? collect());
            $state = match (true) {
                $mine->contains(fn (Ticket $t) => $this->boughtByOwner($seat, $t, $releaseAt)) => self::STATE_BOUGHT,
                $mine->isNotEmpty() => self::STATE_OTHER,
                $released => self::STATE_RELEASED,
                default => self::STATE_WAITING,
            };

            return ['seat' => $seat, 'state' => $state, 'tickets' => $mine];
        })->all();
    }

    /**
     * As cativas ainda guardadas do evento, para vender no Lara (04/12/2026):
     * Vender e Emitir mostram as de quem compra (pela matrícula ou pelo nome)
     * para pôr na venda com um clique. Em cada uma, os tipos que vendem o
     * lugar (no evento de vários dias, um por dia) e se ele ainda está livre
     * naquele tipo. Na ordem das mesas.
     *
     * @return list<array{seat_id: int, label: string, owner: ?string, title: ?string, name: ?string, guest: bool, options: list<array{type_id: int, type: string, available: bool}>}>
     */
    public function forSale(TicketEvent $event): array
    {
        if ($event->captivesReleased()) {
            return [];
        }

        $types = $event->types()->active()->whereNotNull('ticket_map_id')->with('map', 'day')->orderBy('sort_order')->orderBy('id')->get();
        $seatService = app(TicketSeatService::class);
        $layouts = [];
        $found = [];

        foreach ($types as $type) {
            $key = $type->ticket_map_id . '|' . ($type->ticket_event_day_id ?? 0);
            $layouts[$key] ??= $seatService->layout($type->map, $type->day);

            foreach ($layouts[$key]['seats'] as $row) {
                /** @var TicketSeat $seat */
                $seat = $row['seat'];
                if (! $row['captive'] || ! $seat->soldBy($type)) {
                    continue;
                }
                $found[$seat->id] ??= [
                    'seat_id' => $seat->id,
                    'label' => $seat->label,
                    'owner' => $seat->captiveOwnerLabel(),
                    'title' => $seat->captive_title,
                    'name' => $seat->captive_name,
                    'guest' => $seat->isGuestCaptive(),
                    'options' => [],
                ];
                $found[$seat->id]['options'][] = [
                    'type_id' => $type->id,
                    'type' => $type->fullName(),
                    // Cativa ainda à venda: `captive` (de outro) ou `free` (só se a matrícula viesse).
                    'available' => in_array($row['status'], [TicketSeatService::STATUS_CAPTIVE, TicketSeatService::STATUS_FREE], true),
                ];
            }
        }

        return TicketSeat::sortByLabel(collect(array_values($found)), fn (array $c) => $c['label'])->all();
    }

    /**
     * De sócio: o pedido é da matrícula. De não sócio (só nome): vendida no
     * balcão antes da liberação — o site não a vende e o balcão confirmou
     * que era a pessoa.
     */
    private function boughtByOwner(TicketSeat $seat, Ticket $ticket, ?\Illuminate\Support\Carbon $releaseAt): bool
    {
        if (! $seat->isGuestCaptive()) {
            return $seat->captiveBelongsTo($ticket->order->buyer_title);
        }

        return $ticket->order->created_by !== null && ($releaseAt === null || $ticket->order->created_at->lt($releaseAt));
    }
}
