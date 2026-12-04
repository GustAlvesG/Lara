<?php

namespace App\Services\Ticket;

use App\Exceptions\ConfirmationRequired;
use App\Exceptions\TicketException;
use App\Models\Member;
use App\Models\SchedulePayment;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketCoupon;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketLot;
use App\Models\Ticket\TicketOrder;
use App\Models\Ticket\TicketOrderLog;
use App\Models\Ticket\TicketPayment;
use App\Models\Ticket\TicketSeat;
use App\Models\Ticket\TicketType;
use App\Models\User;
use App\Services\MultiClubes\MemberProfile;
use App\Services\MultiClubes\MemberProfileLookup;
use App\Services\Finance\PaymentRefunder;
use App\Services\RedeItauService;
use App\Support\Cpf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Pedido de ingressos e o pagamento dele (docs/funcionalidades/ingressos.md).
 *
 *   criar → `pending_payment` (segura o estoque por `tickets.hold_minutes`)
 *         → (eRede pelo site | baixa manual) → `paid`, ingressos `valid`
 *   saídas: `expired` (prazo vencido, `ingressos:expirar-pedidos`),
 *   `withdrawn` (desistência antes de pagar), `cancelled` (a equipe cancelou
 *   todos os ingressos do pedido pago)
 *
 * Regras:
 *   - o sócio compra para as pessoas do título dele (ele, o titular e os
 *     dependentes; preço de sócio); o não sócio compra sem conta, para uma ou
 *     mais pessoas, com preço de não sócio — e CPF de sócio ativo não entra
 *     nesse pedido;
 *   - um ingresso ativo por CPF por dia: no evento sem dias, um no evento; no
 *     de vários dias, uma diária por dia ou o passaporte (que cruza com
 *     todas). A mesma pessoa pode ter diárias de dias diferentes, até no
 *     mesmo pedido;
 *   - o preço sai do lote vigente, no servidor, e fica congelado no ingresso;
 *     um pedido de vários ingressos do mesmo tipo pode atravessar a virada
 *     de lote (cada ingresso leva o preço do seu lote);
 *   - pagamento que chega depois do prazo ainda vale se houver estoque; se
 *     não houver, `hold_expired` e o site estorna;
 *   - lugar marcado (mesa, bistrô, camarote: tipo com mapa): cada item leva o
 *     `seat_id` escolhido no mapa; o lugar é preso ao ingresso no dia
 *     (TicketSeatService::claim, índice único). O ingresso do lugar não é
 *     entrada: fica fora do "um por CPF" e da lotação, e o titular é o
 *     responsável. Lugar ocupado recusa sempre, também no balcão;
 *   - mesa cativa (`ticket_seats.captive_title`): até a liberação do evento,
 *     só um sócio daquela matrícula compra o lugar — recusa sempre
 *     (`seat_captive`), também no balcão. A cativa de não sócio (só o nome,
 *     04/12/2026) o site não vende; o balcão vende com confirmação.
 *
 * Toda ação grava uma linha em `ticket_order_logs` (TicketOrderLog): quem
 * emitiu, cobrou, trocou, cancelou. Usuário nulo = site ou rotina.
 *
 * No balcão do Lara (`$counter`), venda fora do período, acima do limite por
 * pedido, além do estoque ou da lotação e CPF de sócio em pedido de não sócio
 * viram aviso (ConfirmationRequired). O CPF repetido no evento continua
 * recusado.
 *
 * A trava da linha do evento (`lockForUpdate`) serializa pedidos e
 * pagamentos concorrentes do mesmo evento, para estoque, lotação e "um por
 * CPF" não escaparem por corrida. E-mail sai fora da transação.
 */
class TicketOrderService
{
    /** Emissão pelo Lara: pagamento recebido por fora, com baixa manual. */
    public const ISSUE_EXTERNAL = 'external';

    /** Emissão pelo Lara: cortesia, valor zerado. */
    public const ISSUE_COURTESY = 'courtesy';

    /** @var array<string, string> */
    public const ISSUE_LABELS = [
        self::ISSUE_EXTERNAL => 'Pagamento recebido por fora',
        self::ISSUE_COURTESY => 'Cortesia (sem cobrança)',
    ];

    /** Nome do ingresso de cortesia emitido sem nome. */
    public const ANONYMOUS_NAME = 'Cortesia';

    /** Cortesias em quantidade (sem nome e CPF) de uma vez só, no máximo. */
    public const MAX_COURTESY_BATCH = 500;

    /**
     * Só dentro do `quote`: o titular ainda sem CPF (a atendente está
     * digitando) entra no cálculo como a cortesia sem CPF, em vez de recusar.
     */
    private bool $lenientHolders = false;

    public function __construct(
        private TicketInventory $inventory,
        private MemberProfileLookup $profiles,
        private TicketNotifier $notifier,
        private RedeItauService $rede,
        private TicketSeatService $seats,
    ) {
    }

    /** O sócio do login, conferido no MultiClubes. */
    public function buyerFor(Member $member): TicketBuyer
    {
        $profile = $this->profiles->find(Cpf::digits($member->cpf), (string) $member->title);

        if (! $profile) {
            throw new TicketException(TicketException::MEMBER_NOT_FOUND, 'Não encontramos seu cadastro de sócio ativo. Procure a secretaria.');
        }

        return TicketBuyer::member($profile, $member);
    }

    /**
     * Cria o pedido, um item por pessoa. Para o sócio, cada item é alguém do
     * título dele (`holder_cpf`; vazio = ele mesmo) e o nome vem do cadastro
     * do clube. Para o não sócio, nome e CPF digitados.
     *
     * `$counter` (só pelo balcão): quem vende; regras viram aviso e, sem
     * `$force`, o pedido para em ConfirmationRequired. `$courtesy` (balcão,
     * permissão própria): ingressos a preço zero, já pagos (sem cupom).
     * `$couponCode`: cupom do evento, abatido de cada ingresso a que se aplica.
     * `$notify` = false deixa o e-mail com quem chamou (emissão no balcão).
     *
     * Lugar marcado: `seat_id` no item do tipo com mapa (ignorado nos outros).
     *
     * Cortesia do balcão para não sócio: o titular pode ficar sem CPF (nome
     * vazio = "Cortesia"), e quem recebe também — o pedido de 30 cortesias
     * para um patrocinador. Sem CPF, o ingresso fica fora do "um por CPF" e
     * entra só pelo código (QR); o e-mail sai só se houver endereço.
     *
     * @param  list<array{type_id: int, holder_name?: ?string, holder_cpf?: ?string, seat_id?: ?int}>  $items
     */
    public function create(TicketEvent $event, TicketBuyer $buyer, array $items, ?User $counter = null, bool $force = false, bool $courtesy = false, ?string $couponCode = null, bool $notify = true): TicketOrder
    {
        $warnings = [];
        $site = $counter === null;
        // Cortesia do balcão para não sócio: CPF opcional (ingresso sem nome).
        $anonymous = $courtesy && ! $site && ! $buyer->isMember();

        if ($buyer->cpf === null && ! $anonymous) {
            throw new TicketException(TicketException::INVALID_HOLDER, 'Informe o CPF de quem compra.', 422, ['field' => 'buyer_cpf']);
        }

        if ($items === []) {
            throw new TicketException(TicketException::TYPE_NOT_FOUND, 'Escolha ao menos um ingresso.');
        }

        if ($event->status === TicketEvent::STATUS_DRAFT || $event->status === TicketEvent::STATUS_CANCELLED) {
            if ($site) {
                throw new TicketException(TicketException::EVENT_NOT_FOUND, 'Evento não encontrado.', 404);
            }
            $warnings[] = 'O evento está ' . mb_strtolower(TicketEvent::STATUS_LABELS[$event->status]) . ': o site não vende.';
        } elseif (! $event->salesOpen()) {
            if ($site) {
                throw new TicketException(TicketException::SALES_CLOSED, 'As vendas deste evento não estão abertas.');
            }
            $warnings[] = 'As vendas pelo site estão fechadas para este evento.';
        }

        $event->loadMissing('types');
        $seatedTypes = $event->types->filter(fn (TicketType $t) => $t->isSeated())->pluck('id')->all();
        $seatCount = count(array_filter($items, fn ($item) => in_array((int) ($item['type_id'] ?? 0), $seatedTypes, true)));
        $entryCount = count($items) - $seatCount;

        if ($buyer->isMember()) {
            // O sócio compra para quem é do título dele (ele, o titular e os
            // dependentes), cada um com o nome do cadastro do clube.
            $items = $this->titleHolders($buyer, $items, $site, $warnings);
        } elseif ($entryCount > $event->max_per_order && ! $anonymous) {
            if ($site) {
                throw new TicketException(TicketException::LIMIT_PER_ORDER, "Este evento aceita até {$event->max_per_order} ingresso(s) por pedido.", 422, ['max' => $event->max_per_order]);
            }
            $warnings[] = "O pedido tem {$entryCount} ingressos; o site aceita até {$event->max_per_order} por pedido.";
        }

        // Lugares (mesa, bistrô…): o mesmo limite, para sócio e não sócio — o
        // sócio não tem aqui o limite natural do título, que só vale para pessoas.
        if ($seatCount > $event->max_per_order) {
            if ($site) {
                throw new TicketException(TicketException::LIMIT_PER_ORDER, "Este evento aceita até {$event->max_per_order} lugar(es) por pedido.", 422, ['max' => $event->max_per_order]);
            }
            $warnings[] = "O pedido tem {$seatCount} lugares; o site aceita até {$event->max_per_order} por pedido.";
        }

        $items = $this->normalizeHolders($items, $event->types->pluck('ticket_event_day_id', 'id')->all(), $seatedTypes, $anonymous || $this->lenientHolders);

        if (! $buyer->isMember()) {
            foreach ($items as $index => $item) {
                if ($item['holder_cpf'] !== null && $this->isActiveMember($item['holder_cpf'])) {
                    if ($site) {
                        throw new TicketException(
                            TicketException::HOLDER_IS_MEMBER,
                            "{$item['holder_name']} é sócio: o ingresso de sócio é comprado por ele mesmo, entrando no site com o login de sócio.",
                            422,
                            ['index' => $index],
                        );
                    }
                    $warnings[] = "{$item['holder_name']} é sócio e está num pedido de não sócio (preço de não sócio).";
                }
            }
        }

        $priceKind = $buyer->isMember() ? TicketLot::PRICE_MEMBER : TicketLot::PRICE_NON_MEMBER;

        $couponCode = $courtesy ? null : (filled($couponCode) ? TicketCoupon::normalizeCode($couponCode) : null);

        $order = DB::transaction(function () use ($event, $buyer, $items, $counter, $force, $courtesy, $site, $warnings, $priceKind, $couponCode, $seatedTypes) {
            $event = TicketEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $event->load(['days', 'types' => fn ($q) => $q->with('lots', 'day'), 'maps.seats']);

            // "Um por CPF" só nas entradas: o lugar marcado não é pessoa.
            $this->assertNoActiveTicket($event, array_values(array_map(fn (array $item) => [
                $item['holder_cpf'],
                $event->types->firstWhere('id', $item['type_id'])?->ticket_event_day_id,
            ], array_filter($items, fn (array $item) => $item['holder_cpf'] !== null && ! in_array($item['type_id'], $seatedTypes, true)))));

            // Um ingresso de cada vez: o pedido pode atravessar a virada de lote.
            $occupied = $this->inventory->occupiedByLot($event->types->flatMap->lots->pluck('id'));
            $allocations = [];
            $seats = $event->maps->flatMap->seats->keyBy('id');
            $occupants = $seatedTypes !== [] ? $this->inventory->seatOccupants($event) : [];
            $holds = $seatedTypes !== [] ? $this->inventory->seatHolds($event) : [];
            $chosen = [];
            $taken = [];

            foreach ($items as $index => $item) {
                /** @var TicketType|null $type */
                $type = $event->types->firstWhere('id', (int) $item['type_id']);

                if (! $type || (! $type->active && $site)) {
                    throw new TicketException(TicketException::TYPE_NOT_FOUND, 'Tipo de ingresso não encontrado neste evento.', 404, ['index' => $index]);
                }

                // A diária vende até o fim da sessão dela: depois disso o site
                // recusa e o balcão avisa (a cortesia atrasada costuma ser engano).
                if ($type->sessionOver()) {
                    if ($site) {
                        throw new TicketException(TicketException::SESSION_CLOSED, "A sessão {$type->day->label()} já terminou: os ingressos {$type->name} não são mais vendidos.", 409, ['type_id' => $type->id, 'day_id' => $type->ticket_event_day_id]);
                    }
                    $warnings[] = "{$type->fullName()}: a sessão já terminou ({$type->day->hoursLabel()}).";
                }

                $seat = $type->isSeated()
                    ? $this->pickSeat($event, $buyer, $type, $item, $index, $seats, $occupants, $holds, $chosen, $taken, $site, $warnings)
                    : null;

                $lot = $this->inventory->currentLot($type, $occupied);

                if (! $lot) {
                    if ($site) {
                        throw new TicketException(TicketException::SOLD_OUT, "Os ingressos {$type->name} estão esgotados no momento.", 409, ['type_id' => $type->id]);
                    }
                    $lot = $type->lots->where('active', true)->last() ?? $type->lots->last();
                    if (! $lot) {
                        throw new TicketException(TicketException::SOLD_OUT, "O tipo {$type->name} não tem lote cadastrado.", 409, ['type_id' => $type->id]);
                    }
                    $warnings[] = "{$type->name}: nenhum lote à venda agora; o ingresso entra no {$lot->name}, além da quantidade.";
                }

                $price = $lot->priceFor($priceKind);

                if ($price === null) {
                    if ($site || ! $courtesy) {
                        throw new TicketException(TicketException::MEMBERS_ONLY, "Os ingressos {$type->name} ({$lot->name}) são só para sócios.", 422, ['type_id' => $type->id]);
                    }
                    $price = 0.0;
                }

                $occupied[$lot->id] = ($occupied[$lot->id] ?? 0) + 1;
                $allocations[] = [
                    'item' => $item,
                    'type' => $type,
                    'lot' => $lot,
                    'seat' => $seat,
                    'list_price' => $price,
                    'discount' => 0.0,
                    'amount' => $courtesy ? 0.0 : $price,
                ];
            }

            // Lugar ocupado recusa sempre, também no balcão: não há venda dupla.
            if ($taken !== []) {
                throw $this->seats->taken($taken);
            }

            $coupon = $couponCode !== null
                ? $this->applyCoupon($event, $couponCode, $allocations, $priceKind, $site, $warnings, $buyer->cpf)
                : null;

            $people = array_filter($allocations, fn (array $a) => $a['seat'] === null);
            foreach ($this->inventory->capacityOverflow($event, array_values(array_map(fn (array $a) => $a['type']->ticket_event_day_id, $people))) as $full) {
                $where = $full['day'] ? ' em ' . $full['day']->label() : '';
                if ($site) {
                    throw new TicketException(TicketException::CAPACITY_FULL, "A lotação do evento{$where} acabou.", 409, ['left' => $full['left'], 'day_id' => $full['day']?->id]);
                }
                $warnings[] = "A lotação do evento{$where} é {$event->capacity} e já há {$full['taken']} lugar(es) ocupado(s): este pedido passa do limite.";
            }

            ConfirmationRequired::unless($force, $warnings);

            $total = round(array_sum(array_column($allocations, 'amount')), 2);
            $free = $total <= 0;
            $now = Carbon::now();

            $order = new TicketOrder([
                'ticket_event_id' => $event->id,
                'buyer_kind' => $buyer->kind,
                'member_id' => $buyer->memberId,
                'buyer_cpf' => $buyer->cpf,
                'buyer_name' => $buyer->name,
                'buyer_email' => $buyer->email,
                'buyer_phone' => $buyer->phone,
                'buyer_title' => $buyer->title,
                'total' => $total,
                'ticket_coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'discount_total' => round(array_sum(array_column($allocations, 'discount')), 2),
                'status' => $free ? TicketOrder::STATUS_PAID : TicketOrder::STATUS_PENDING_PAYMENT,
                'hold_until' => $free ? null : $now->copy()->addMinutes(max(1, (int) config('tickets.hold_minutes', 10))),
                'paid_at' => $free ? $now : null,
                'origin' => $site ? TicketOrder::ORIGIN_SITE : TicketOrder::ORIGIN_COUNTER,
                'courtesy' => $courtesy,
                'created_by' => $counter?->id,
            ]);
            if (! $buyer->isMember()) {
                $order->access_token = Str::random(40);
            }
            $order->save();

            foreach ($allocations as $allocation) {
                $ticket = $order->tickets()->create([
                    'ticket_event_id' => $event->id,
                    'ticket_type_id' => $allocation['type']->id,
                    'ticket_lot_id' => $allocation['lot']->id,
                    'ticket_seat_id' => $allocation['seat']?->id,
                    'price_kind' => $priceKind,
                    'list_price' => $allocation['list_price'],
                    'discount_amount' => $allocation['discount'],
                    'amount' => $allocation['amount'],
                    'holder_name' => $allocation['item']['holder_name'],
                    'holder_cpf' => $allocation['item']['holder_cpf'],
                    'code' => Ticket::newCode($event),
                    'status' => $free ? Ticket::STATUS_VALID : Ticket::STATUS_PENDING,
                ]);

                if ($allocation['seat']) {
                    $this->seats->claim($ticket, $allocation['type']->dayKey());
                }
            }

            TicketOrderLog::record($order, TicketOrderLog::CREATED, $counter, [
                'origin' => $order->origin,
                'courtesy' => $courtesy,
                'tickets' => count($allocations),
                'total' => $total,
            ]);

            return $order;
        });

        if ($notify && $order->status === TicketOrder::STATUS_PAID) {
            $this->notifier->notify($order->fresh(), TicketNotifier::PAID);
        }

        return $order->fresh(['tickets.type', 'tickets.lot', 'tickets.seat', 'event']);
    }

    /**
     * O lugar escolhido para um item de tipo de lugar marcado. Lugar ocupado
     * não recusa aqui: entra em `$taken`, para a recusa listar todos de uma
     * vez.
     *
     * @param  Collection<int, TicketSeat>  $seats  lugares do evento, por id
     * @param  array<int, array<int, Ticket>>  $occupants  day_key => [seat_id => ingresso]
     * @param  array<int, array<int, \App\Models\Ticket\TicketSeatHold>>  $holds  day_key => [seat_id => vendida por fora]
     * @param  array<string, bool>  $chosen  "lugar|dia" já no pedido
     * @param  list<int>  $taken
     * @param  list<string>  $warnings
     */
    private function pickSeat(TicketEvent $event, TicketBuyer $buyer, TicketType $type, array $item, int $index, Collection $seats, array $occupants, array $holds, array &$chosen, array &$taken, bool $site, array &$warnings): TicketSeat
    {
        $seatId = (int) ($item['seat_id'] ?? 0);

        if ($seatId === 0) {
            throw new TicketException(TicketException::SEAT_REQUIRED, "Escolha no mapa o lugar de {$type->name}.", 422, ['index' => $index, 'type_id' => $type->id]);
        }

        /** @var TicketSeat|null $seat */
        $seat = $seats->get($seatId);

        if (! $seat) {
            throw new TicketException(TicketException::SEAT_NOT_FOUND, 'Lugar não encontrado neste evento. Atualize o mapa e escolha de novo.', 422, ['index' => $index, 'seat_id' => $seatId]);
        }
        if (! $seat->soldBy($type)) {
            throw new TicketException(TicketException::SEAT_WRONG_TYPE, "O lugar {$seat->label} não é vendido como {$type->name}.", 422, ['index' => $index, 'seat_id' => $seatId]);
        }
        if (! $seat->active) {
            if ($site) {
                throw new TicketException(TicketException::SEAT_NOT_FOUND, "O lugar {$seat->label} não está à venda.", 422, ['index' => $index, 'seat_id' => $seatId]);
            }
            $warnings[] = "O lugar {$seat->label} está desativado no mapa.";
        }
        // Bloqueio do lugar (04/12/2026): total, só no site ou só no Lara,
        // sempre ou num período. Recusa sempre no canal bloqueado.
        if ($seat->blockedFor($site)) {
            throw new TicketException(TicketException::SEAT_NOT_FOUND, $site
                ? "O lugar {$seat->label} não está à venda."
                : "O lugar {$seat->label} está bloqueado ({$seat->blockLabel()}). Para vendê-lo, tire o bloqueio no desenho do mapa.",
                422, ['index' => $index, 'seat_id' => $seatId]);
        }

        // Mesa cativa: até o evento liberar, só o dono compra. De sócio: a
        // matrícula, recusa sempre (no balcão, para vender a outra pessoa,
        // tira-se a cativa antes). De não sócio (04/12/2026, só o nome, sem
        // documento): o site nunca vende; no balcão é um aviso — quem vende
        // confirma que é a pessoa. No site a palavra é "mesa reservada".
        if ($seat->captiveHeld($event) && ! $seat->captiveBelongsTo($buyer->isMember() ? $buyer->title : null)) {
            $release = $event->captiveReleaseAt();
            $until = $release ? ' até ' . $release->format('d/m/Y') : '';
            if ($seat->isGuestCaptive() && ! $site) {
                $warnings[] = "O lugar {$seat->label} é mesa cativa de {$seat->captiveOwnerLabel()}{$until}: confirme que quem compra é essa pessoa.";
            } else {
                throw new TicketException(TicketException::SEAT_CAPTIVE, $site
                    ? "O lugar {$seat->label} é uma mesa reservada{$until}. Escolha outro no mapa."
                    : "O lugar {$seat->label} é mesa cativa de {$seat->captiveOwnerLabel()}{$until}: só um sócio desse título compra. Para vender a outra pessoa, tire a cativa em Mapas › Mesas cativas.",
                    422, ['index' => $index, 'seat_id' => $seat->id, 'released_at' => $release?->toIso8601String()]);
            }
        }

        $key = $seat->id . '|' . $type->dayKey();
        if (isset($chosen[$key])) {
            throw new TicketException(TicketException::SEAT_TAKEN, "O lugar {$seat->label} aparece duas vezes no pedido.", 422, ['index' => $index, 'seat_ids' => [$seat->id]]);
        }
        $chosen[$key] = true;

        if (isset($occupants[$type->dayKey()][$seat->id])) {
            $taken[] = $seat->id;
        }

        // Vendida por fora: ocupada como um ingresso. O site recebe o seat_taken
        // de sempre; no Lara, a recusa diz de quem é e como soltar.
        $hold = $holds[$type->dayKey()][$seat->id] ?? null;
        if ($hold !== null) {
            if ($site) {
                $taken[] = $seat->id;
            } else {
                throw new TicketException(TicketException::SEAT_TAKEN, "O lugar {$seat->label} foi vendido por fora para {$hold->ownerLabel()}. Para vendê-lo a outra pessoa, tire a reserva em Mapas › Vendidas por fora.", 409, ['index' => $index, 'seat_ids' => [$seat->id]]);
            }
        }

        return $seat;
    }

    /**
     * Emissão pelo Lara: o pedido sai já resolvido, numa transação só.
     *
     *   - `external`: pagamento recebido por fora (dinheiro, Pix, maquininha):
     *     cria e dá a baixa manual (`$payment` com `payment_method`
     *     `manual_*`, `paid_at`, `manual_notes`). Pode usar cupom.
     *   - `courtesy`: cortesia, valor zerado, já paga, sem pagamento gravado.
     *
     * Regras do site viram aviso (`$force`). Um e-mail só, no fim.
     *
     * @param  list<array{type_id: int, holder_name?: ?string, holder_cpf?: ?string}>  $items
     */
    public function issueAtCounter(TicketEvent $event, TicketBuyer $buyer, array $items, User $user, string $mode, array $payment = [], ?string $couponCode = null, bool $force = false): TicketOrder
    {
        if ($mode === self::ISSUE_EXTERNAL && ! array_key_exists($payment['payment_method'] ?? '', SchedulePayment::MANUAL_METHODS)) {
            throw new InvalidArgumentException('Escolha a forma em que o pagamento foi recebido.');
        }
        if (! in_array($mode, [self::ISSUE_EXTERNAL, self::ISSUE_COURTESY], true)) {
            throw new InvalidArgumentException('Escolha como os ingressos são emitidos.');
        }

        $order = DB::transaction(function () use ($event, $buyer, $items, $user, $mode, $payment, $couponCode, $force) {
            $order = $this->create($event, $buyer, $items, $user, $force, $mode === self::ISSUE_COURTESY, $couponCode, notify: false);

            if ($order->status === TicketOrder::STATUS_PENDING_PAYMENT) {
                $this->recordManual($order, $payment, $user, $force, notify: false);
            }

            return $order;
        });

        $order = $order->fresh(['tickets.type', 'tickets.lot', 'event', 'payment']);
        $this->notifier->notify($order, TicketNotifier::PAID);

        return $order;
    }

    /**
     * O pedido calculado sem gravar nada (03/12/2026): o mesmo `create`, numa
     * transação que se desfaz no fim — preço do lote, cupom, lugar e lotação
     * saem pela régua de verdade, sem uma segunda conta que possa divergir.
     * Serve à tela Vender (total ao vivo) e ao site (`POST .../quote`).
     *
     * No site (`$counter` nulo), as recusas saem como no pedido
     * (TicketException). No balcão, os avisos voltam em `warnings` em vez de
     * parar em ConfirmationRequired. `$partialHolders`: titular sem CPF ainda
     * não recusa (o formulário do balcão está pela metade).
     *
     * @param  list<array{type_id: int, holder_name?: ?string, holder_cpf?: ?string, seat_id?: ?int}>  $items
     * @return array{total: float, discount_total: float, coupon_code: ?string, warnings: list<string>, items: list<array<string, mixed>>}
     */
    public function quote(TicketEvent $event, TicketBuyer $buyer, array $items, ?User $counter = null, ?string $couponCode = null, bool $partialHolders = false): array
    {
        $warnings = [];
        $this->lenientHolders = $partialHolders;

        DB::beginTransaction();
        try {
            try {
                $order = $this->create($event, $buyer, $items, $counter, false, false, $couponCode, notify: false);
            } catch (ConfirmationRequired $e) {
                $warnings = $e->warnings;
                $order = $this->create($event, $buyer, $items, $counter, true, false, $couponCode, notify: false);
            }

            return [
                'total' => (float) $order->total,
                'discount_total' => (float) $order->discount_total,
                'coupon_code' => $order->coupon_code,
                'warnings' => $warnings,
                'items' => $order->tickets->map(fn (Ticket $t) => [
                    'type_id' => $t->ticket_type_id,
                    'type' => $t->type?->fullName(),
                    'lot' => $t->lot?->name,
                    'seat_id' => $t->ticket_seat_id,
                    'seat' => $t->seat?->label,
                    'holder_name' => $t->holder_name,
                    'list_price' => (float) $t->list_price,
                    'discount_amount' => (float) $t->discount_amount,
                    'amount' => (float) $t->amount,
                ])->values()->all(),
            ];
        } finally {
            DB::rollBack();
            $this->lenientHolders = false;
        }
    }

    /**
     * Cortesias em quantidade ("Emitir 30 cortesias"): os itens de N
     * ingressos de um tipo de entrada, sem CPF, com o nome informado (vazio =
     * "Cortesia"). Para `issueAtCounter` em modo cortesia, com comprador não
     * sócio. Lugar marcado fica fora: cada mesa se escolhe no mapa.
     *
     * @return list<array{type_id: int, holder_name: string, holder_cpf: null}>
     */
    public function batchItems(TicketEvent $event, int $typeId, int $quantity, ?string $name = null): array
    {
        $type = $event->types()->find($typeId);

        if (! $type) {
            throw new TicketException(TicketException::TYPE_NOT_FOUND, 'Tipo de ingresso não encontrado neste evento.', 404);
        }
        if ($type->isSeated()) {
            throw new TicketException(TicketException::SEAT_REQUIRED, "{$type->name} é de lugar marcado: cada lugar se escolhe no mapa. Cortesias em quantidade são de entrada.");
        }
        if ($quantity < 1 || $quantity > self::MAX_COURTESY_BATCH) {
            throw new InvalidArgumentException('Emita de 1 a ' . self::MAX_COURTESY_BATCH . ' cortesias de uma vez.');
        }

        $name = trim((string) $name);

        return array_fill(0, $quantity, [
            'type_id' => $type->id,
            'holder_name' => mb_strlen($name) >= 3 ? $name : self::ANONYMOUS_NAME,
            'holder_cpf' => null,
        ]);
    }

    /**
     * O site confere o cupom antes do pedido: existe, está valendo, vale para
     * esse público em algum tipo ativo e ainda tem uso. Só informa — quem
     * decide o desconto é o pedido (`create`), que confere tudo de novo.
     */
    public function checkCoupon(TicketEvent $event, string $code, string $priceKind): TicketCoupon
    {
        $coupon = TicketCoupon::where('ticket_event_id', $event->id)->where('code', TicketCoupon::normalizeCode($code))->first();

        if (! $coupon || ! $coupon->active || ! $coupon->withinDates()) {
            throw new TicketException(TicketException::COUPON_INVALID, 'Cupom inválido ou fora do prazo.', 422);
        }

        $typeIds = $event->types()->active()->pluck('id');
        if (! $typeIds->contains(fn ($id) => $coupon->appliesTo((int) $id, $priceKind))) {
            throw new TicketException(TicketException::COUPON_NOT_APPLICABLE, $priceKind === TicketLot::PRICE_MEMBER
                ? 'Este cupom não vale para sócios.'
                : 'Este cupom não vale para não sócios.', 422);
        }

        if ($coupon->max_uses !== null && $coupon->usedCount() >= $coupon->max_uses) {
            throw new TicketException(TicketException::COUPON_EXHAUSTED, "O cupom {$coupon->code} esgotou.", 409, ['remaining' => 0]);
        }

        return $coupon;
    }

    /**
     * Confere e aplica o cupom nos ingressos em montagem (por referência).
     * No balcão, cupom inativo, fora das datas, sem uso sobrando ou já usado
     * pela conta vira aviso; cupom inexistente ou que não vale para nenhum
     * ingresso recusa sempre. Com `max_tickets_per_order`, só os primeiros
     * ingressos do pedido a que o cupom se aplica levam o desconto; os outros
     * pagam o preço do lote (não é recusa).
     *
     * @param  list<array<string, mixed>>  $allocations
     * @param  list<string>  $warnings
     */
    private function applyCoupon(TicketEvent $event, string $code, array &$allocations, string $priceKind, bool $site, array &$warnings, ?string $buyerCpf = null): TicketCoupon
    {
        $coupon = TicketCoupon::where('ticket_event_id', $event->id)->where('code', $code)->first();

        if (! $coupon) {
            throw new TicketException(TicketException::COUPON_INVALID, 'Cupom não encontrado para este evento.', 422, ['code' => $code]);
        }

        if (! $coupon->active || ! $coupon->withinDates()) {
            if ($site) {
                throw new TicketException(TicketException::COUPON_INVALID, 'Este cupom não está valendo agora.', 422, ['code' => $code]);
            }
            $warnings[] = "O cupom {$coupon->code} está " . ($coupon->active ? 'fora das datas dele' : 'desativado') . '.';
        }

        $applicable = array_keys(array_filter($allocations, fn (array $a) => $a['amount'] > 0 && $coupon->appliesTo($a['type']->id, $priceKind)));

        if ($applicable === []) {
            throw new TicketException(TicketException::COUPON_NOT_APPLICABLE, "O cupom {$coupon->code} não vale para estes ingressos.", 422, ['code' => $code]);
        }

        if (! $coupon->accountHasUse($buyerCpf)) {
            $message = $coupon->max_uses_per_account === 1
                ? "O cupom {$coupon->code} vale uma compra por conta, e esta conta já usou."
                : "O cupom {$coupon->code} vale {$coupon->max_uses_per_account} compras por conta, e esta conta já usou todas.";
            if ($site) {
                throw new TicketException(TicketException::COUPON_ACCOUNT_LIMIT, $message, 409, ['code' => $code, 'per_account' => $coupon->max_uses_per_account]);
            }
            $warnings[] = $message;
        }

        if ($coupon->max_tickets_per_order !== null) {
            $applicable = array_slice($applicable, 0, $coupon->max_tickets_per_order);
        }

        if ($coupon->max_uses !== null) {
            $remaining = max(0, $coupon->max_uses - $coupon->usedCount());
            if (count($applicable) > $remaining) {
                if ($site) {
                    throw new TicketException(TicketException::COUPON_EXHAUSTED, $remaining > 0
                        ? "O cupom {$coupon->code} só vale para mais {$remaining} ingresso(s)."
                        : "O cupom {$coupon->code} esgotou.", 409, ['code' => $code, 'remaining' => $remaining]);
                }
                $warnings[] = "O cupom {$coupon->code} tem {$remaining} uso(s) sobrando e o pedido usa " . count($applicable) . '.';
            }
        }

        foreach ($applicable as $index) {
            $discount = $coupon->discountFor((float) $allocations[$index]['amount']);
            $allocations[$index]['discount'] = $discount;
            $allocations[$index]['amount'] = round($allocations[$index]['amount'] - $discount, 2);
        }

        return $coupon;
    }

    /**
     * Pagamento pela eRede, avisado pelo site. O mesmo tid reenviado para o
     * mesmo pedido devolve o pagamento já gravado; o valor tem de ser
     * exatamente o total. Como nos torneios, o Lara confia no tid (não
     * consulta a eRede ao gravar).
     *
     * @param  array{payment_method: string, paid_amount: float|string, payment_integration_id: string, paid_at?: ?string}  $data
     * @return array{payment: TicketPayment, created: bool}
     */
    public function pay(TicketOrder $order, array $data): array
    {
        $tid = (string) $data['payment_integration_id'];

        $existing = TicketPayment::where('payment_integration_id', $tid)->first();
        if ($existing) {
            if ($existing->ticket_order_id !== $order->id) {
                throw new TicketException(TicketException::INVALID_STATUS, 'Este pagamento já foi usado para outro pedido.', 409);
            }

            return ['payment' => $existing, 'created' => false];
        }

        $payment = DB::transaction(function () use ($order, $data) {
            $order = $this->lockPayable($order);
            $this->assertAmount($order, (float) $data['paid_amount']);

            $payment = TicketPayment::create([
                'ticket_order_id' => $order->id,
                'payment_method' => $data['payment_method'],
                'paid_amount' => round((float) $data['paid_amount'], 2),
                'paid_at' => ! empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : Carbon::now(),
                'payment_integration_id' => $data['payment_integration_id'],
                'status' => TicketPayment::STATUS_PAID,
            ]);

            $this->markPaid($order, $payment);
            TicketOrderLog::record($order, TicketOrderLog::PAID_ONLINE, null, [
                'method' => $payment->payment_method,
                'method_label' => 'eRede · ' . (SchedulePayment::METHOD_LABELS[$payment->payment_method] ?? $payment->payment_method),
                'amount' => (float) $payment->paid_amount,
                'tid' => $payment->payment_integration_id,
            ]);

            return $payment;
        });

        $this->notifier->notify($payment->order()->first(), TicketNotifier::PAID);

        return ['payment' => $payment, 'created' => true];
    }

    /**
     * Baixa manual: a equipe registra o que foi pago fora da eRede. Registra
     * um fato já acontecido, então não exige vendas abertas; estoque estourado
     * (pedido expirado) vira aviso.
     *
     * @param  array{payment_method: string, paid_at?: ?string, manual_notes?: ?string}  $data
     */
    public function recordManual(TicketOrder $order, array $data, User $user, bool $force = false, bool $notify = true): TicketPayment
    {
        if (! array_key_exists($data['payment_method'] ?? '', SchedulePayment::MANUAL_METHODS)) {
            throw new InvalidArgumentException('Escolha a forma em que o pagamento foi recebido.');
        }

        $payment = DB::transaction(function () use ($order, $data, $user, $force) {
            $order = $this->lockPayable($order, $force);

            $payment = new TicketPayment([
                'ticket_order_id' => $order->id,
                'payment_method' => $data['payment_method'],
                'paid_amount' => round((float) $order->total, 2),
                'paid_at' => ! empty($data['paid_at']) ? Carbon::parse($data['paid_at']) : Carbon::now(),
                'status' => TicketPayment::STATUS_PAID,
            ]);
            $payment->is_manual = true;
            $payment->recorded_by = $user->id;
            $payment->manual_notes = $data['manual_notes'] ?? null;
            $payment->save();

            $this->markPaid($order, $payment);
            TicketOrderLog::record($order, TicketOrderLog::PAID_MANUAL, $user, [
                'method' => $payment->payment_method,
                'method_label' => SchedulePayment::MANUAL_METHODS[$payment->payment_method] ?? $payment->payment_method,
                'amount' => (float) $payment->paid_amount,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'notes' => $payment->manual_notes,
            ]);

            return $payment;
        });

        if ($notify) {
            $this->notifier->notify($payment->order()->first(), TicketNotifier::PAID);
        }

        return $payment;
    }

    /** Quem comprou desiste pelo site. Só antes de pagar: depois, é com a organização. */
    public function withdraw(TicketOrder $order): TicketOrder
    {
        if ($order->status === TicketOrder::STATUS_PAID) {
            throw new TicketException(TicketException::PAID_CONTACT_ORGANIZER, 'Seu pedido já está pago. Para cancelar, fale com a organização do evento.');
        }

        if ($order->status !== TicketOrder::STATUS_PENDING_PAYMENT) {
            throw new TicketException(TicketException::INVALID_STATUS, 'Este pedido não está mais ativo.');
        }

        DB::transaction(function () use ($order) {
            $order->update(['status' => TicketOrder::STATUS_WITHDRAWN, 'withdrawn_at' => Carbon::now()]);
            $order->tickets()->where('status', Ticket::STATUS_PENDING)->update(['status' => Ticket::STATUS_EXPIRED]);
            $this->seats->release($order->tickets()->pluck('id'));
            TicketOrderLog::record($order, TicketOrderLog::WITHDRAWN);
        });

        return $order;
    }

    /**
     * Expira os pedidos pendentes cujo prazo passou (`ingressos:expirar-pedidos`).
     * O estoque já estava livre desde o fim do prazo (`Ticket::occupying`);
     * aqui só a situação gravada acompanha.
     *
     * @return int pedidos expirados
     */
    public function expireOverdue(): int
    {
        $count = 0;

        TicketOrder::where('status', TicketOrder::STATUS_PENDING_PAYMENT)
            ->where('hold_until', '<=', Carbon::now())
            ->orderBy('id')
            ->chunkById(200, function (Collection $orders) use (&$count) {
                foreach ($orders as $order) {
                    DB::transaction(function () use ($order, &$count) {
                        // Só expira se continuar pendente: o pagamento pode ter chegado agora.
                        $updated = TicketOrder::whereKey($order->id)
                            ->where('status', TicketOrder::STATUS_PENDING_PAYMENT)
                            ->update(['status' => TicketOrder::STATUS_EXPIRED, 'expired_at' => Carbon::now()]);

                        if ($updated) {
                            Ticket::where('ticket_order_id', $order->id)->where('status', Ticket::STATUS_PENDING)->update(['status' => Ticket::STATUS_EXPIRED]);
                            $this->seats->release(Ticket::where('ticket_order_id', $order->id)->pluck('id'));
                            TicketOrderLog::record($order->id, TicketOrderLog::EXPIRED);
                            $count++;
                        }
                    });
                }
            });

        return $count;
    }

    /**
     * A equipe cancela um ingresso válido, caso a caso. Com `$refund`,
     * devolve pela eRede o valor deste ingresso — antes de cancelar: se a
     * eRede recusar, nada muda. Baixa manual não tem estorno pelo Lara.
     * Sem ingresso ativo no pedido, o pedido vira `cancelled`.
     *
     * @return float o valor estornado (0 sem estorno)
     */
    public function cancelTicket(Ticket $ticket, User $user, string $reason, bool $refund = false): float
    {
        return $this->cancelTickets($ticket->order, collect([$ticket]), $user, $reason, $refund);
    }

    /**
     * Cancela de uma vez os ingressos válidos de um pedido (todos, se
     * `$tickets` for null), com UM estorno na eRede pela soma deles. Um e-mail
     * só para quem comprou.
     *
     * @param  Collection<int, Ticket>|null  $tickets
     * @return float o valor estornado (0 sem estorno)
     */
    public function cancelTickets(TicketOrder $order, ?Collection $tickets, User $user, string $reason, bool $refund = false): float
    {
        $tickets ??= $order->tickets()->where('status', Ticket::STATUS_VALID)->get();

        if ($tickets->isEmpty()) {
            throw new TicketException(TicketException::TICKET_NOT_VALID, 'Não há ingresso válido para cancelar neste pedido.');
        }

        foreach ($tickets as $ticket) {
            if ($ticket->ticket_order_id !== $order->id || $ticket->status !== Ticket::STATUS_VALID) {
                throw new TicketException(TicketException::TICKET_NOT_VALID, $ticket->status === Ticket::STATUS_USED
                    ? "O ingresso de {$ticket->holder_name} já foi usado na entrada: não pode ser cancelado."
                    : "O ingresso de {$ticket->holder_name} não está válido.");
            }
        }

        $refunded = 0.0;
        $toRefund = round((float) $tickets->sum('amount'), 2);

        if ($refund && $toRefund > 0) {
            $payment = $order->payment;
            if (! $payment) {
                throw new InvalidArgumentException('Este pedido não tem pagamento para estornar.');
            }
            $refunded = $this->refund($payment, $toRefund, $user);
        }

        DB::transaction(function () use ($tickets, $order, $user, $reason, $refunded, $toRefund) {
            // O estorno se divide pelos ingressos na proporção do valor de cada
            // um (o pagamento cobre o pedido inteiro): relatório por tipo e lote.
            $left = $refunded;
            foreach ($tickets->values() as $i => $ticket) {
                $share = $i === $tickets->count() - 1 ? $left
                    : ($toRefund > 0 ? round($refunded * (float) $ticket->amount / $toRefund, 2) : 0.0);
                $left = round($left - $share, 2);

                $ticket->update([
                    'status' => Ticket::STATUS_CANCELLED,
                    'cancelled_at' => Carbon::now(),
                    'cancelled_by' => $user->id,
                    'cancel_reason' => $reason,
                    'refunded_amount' => $share,
                ]);
                TicketOrderLog::record($order, TicketOrderLog::CANCELLED, $user, [
                    'holder' => $ticket->holder_name,
                    'type' => $ticket->typeLabel(),
                    'amount' => (float) $ticket->amount,
                    'refunded' => $share,
                    'reason' => $reason,
                ], $ticket);
            }
            if ($refunded > 0) {
                TicketOrderLog::record($order, TicketOrderLog::REFUNDED, $user, ['amount' => $refunded]);
            }
            $this->seats->release($tickets->pluck('id'));

            if (! $order->tickets()->whereIn('status', Ticket::SOLD)->exists()) {
                $order->update([
                    'status' => TicketOrder::STATUS_CANCELLED,
                    'cancelled_at' => Carbon::now(),
                    'cancelled_by' => $user->id,
                    'cancel_reason' => $reason,
                ]);
            }
        });

        $this->notifier->notify($order->fresh(), TicketNotifier::CANCELLED, $tickets->map->fresh(['type', 'lot']), [
            'reason' => $reason,
            'refunded' => $refunded,
        ]);

        return $refunded;
    }

    /**
     * Troca o titular de um ingresso ainda não usado (a pessoa não vai mais e
     * passa para outra). Mantém tipo, lote, preço e código. O "um por CPF no
     * evento" vale para o novo titular. Ingresso de sócio é dele: trocar vira
     * aviso; CPF de sócio em pedido de não sócio, também.
     */
    public function changeHolder(Ticket $ticket, string $name, string $cpf, User $user, bool $force = false): Ticket
    {
        if (! in_array($ticket->status, [Ticket::STATUS_VALID, Ticket::STATUS_PENDING], true)) {
            throw new TicketException(TicketException::TICKET_NOT_VALID, 'Só ingresso válido ou aguardando pagamento troca de titular.');
        }

        $order = $ticket->order;
        // Cortesia de não sócio pode continuar (ou ficar) sem CPF, como na emissão.
        $anonymous = $order->courtesy && $order->isGuest() && $order->origin === TicketOrder::ORIGIN_COUNTER;
        [$holder] = $this->normalizeHolders([['type_id' => $ticket->ticket_type_id, 'holder_name' => $name, 'holder_cpf' => $cpf]], [], [], $anonymous);
        // Ingresso de lugar: o titular é o responsável pela mesa, fora do "um por CPF".
        $entry = ! $ticket->isSeat() && $holder['holder_cpf'] !== null;

        $who = fn (string $name, ?string $cpf) => $name . ' (' . ($cpf ? Cpf::mask($cpf) : 'sem CPF') . ')';
        $from = $who($ticket->holder_name, $ticket->holder_cpf);
        $to = $who($holder['holder_name'], $holder['holder_cpf']);

        if ($holder['holder_cpf'] === $ticket->holder_cpf) {
            if ($holder['holder_name'] !== $ticket->holder_name) {
                $ticket->update(['holder_name' => $holder['holder_name']]);
                TicketOrderLog::record($ticket->ticket_order_id, TicketOrderLog::HOLDER_CHANGED, $user, ['from' => $from, 'to' => $to], $ticket);
            }

            return $ticket;
        }

        $warnings = [];
        if (! $order->isGuest()) {
            // Pedido de sócio: o novo titular também tem de ser do título.
            if (! isset($this->titleMembers($order->buyer_title)[$holder['holder_cpf']])) {
                $warnings[] = "{$holder['holder_name']} não é do título {$order->buyer_title}: o ingresso, com preço de sócio, vai para alguém de fora.";
            }
        } elseif ($holder['holder_cpf'] !== null && $this->isActiveMember($holder['holder_cpf'])) {
            $warnings[] = "{$holder['holder_name']} é sócio e vai ficar com um ingresso de não sócio.";
        }

        DB::transaction(function () use ($ticket, $holder, $warnings, $force, $entry, $user, $from, $to) {
            $event = TicketEvent::whereKey($ticket->ticket_event_id)->lockForUpdate()->firstOrFail();
            if ($entry) {
                $this->assertNoActiveTicket($event, [[$holder['holder_cpf'], $ticket->type->ticket_event_day_id]]);
            }
            ConfirmationRequired::unless($force, $warnings);

            $ticket->update(['holder_name' => $holder['holder_name'], 'holder_cpf' => $holder['holder_cpf']]);
            TicketOrderLog::record($ticket->ticket_order_id, TicketOrderLog::HOLDER_CHANGED, $user, ['from' => $from, 'to' => $to], $ticket);
        });

        return $ticket->fresh();
    }

    /** Reenvia o e-mail do pedido (o "esqueci o link" do site; `$user` = pelo painel). */
    public function resendLink(TicketOrder $order, ?User $user = null): bool
    {
        $sent = $this->notifier->notify($order, $order->status === TicketOrder::STATUS_PAID ? TicketNotifier::PAID : TicketNotifier::LINK);

        if ($sent) {
            TicketOrderLog::record($order, TicketOrderLog::EMAIL_RESENT, $user, ['email' => $order->buyer_email]);
        }

        return $sent;
    }

    /**
     * Nome e CPF de cada titular: preenchidos, CPF válido e sem a mesma pessoa
     * duas vezes no mesmo dia do pedido (diárias de dias diferentes passam;
     * passaporte cruza com tudo).
     *
     * O ingresso de lugar marcado (`$seatedTypes`) fica fora da conta da
     * "mesma pessoa no mesmo dia": o responsável pela mesa também tem a
     * entrada dele. O `seat_id` do item segue junto.
     *
     * `$anonymous` (cortesia do balcão para não sócio): CPF vazio vira nulo e
     * nome vazio, "Cortesia"; CPF preenchido continua conferido.
     *
     * @param  array<int, ?int>  $typeDays  type_id => dia (null = todos os dias)
     * @param  list<int>  $seatedTypes
     * @return list<array{type_id: int, holder_name: string, holder_cpf: ?string, seat_id: ?int}>
     */
    private function normalizeHolders(array $items, array $typeDays, array $seatedTypes = [], bool $anonymous = false): array
    {
        $seen = [];

        foreach (array_values($items) as $index => $item) {
            $name = trim(preg_replace('/\s+/', ' ', (string) ($item['holder_name'] ?? '')));
            $cpf = Cpf::digits((string) ($item['holder_cpf'] ?? ''));

            if ($anonymous && $cpf === '') {
                $seatId = (int) ($item['seat_id'] ?? 0);
                $items[$index] = [
                    'type_id' => (int) ($item['type_id'] ?? 0),
                    'holder_name' => mb_strlen($name) >= 3 ? mb_substr($name, 0, 255) : self::ANONYMOUS_NAME,
                    'holder_cpf' => null,
                    'seat_id' => $seatId ?: null,
                ];
                continue;
            }

            if (mb_strlen($name) < 3) {
                throw new TicketException(TicketException::INVALID_HOLDER, 'Informe o nome de quem vai usar cada ingresso.', 422, ['index' => $index, 'field' => 'holder_name']);
            }
            if (! Cpf::isValid($cpf)) {
                throw new TicketException(TicketException::INVALID_HOLDER, "CPF inválido para {$name}.", 422, ['index' => $index, 'field' => 'holder_cpf']);
            }
            $typeId = (int) ($item['type_id'] ?? 0);
            if (! in_array($typeId, $seatedTypes, true)) {
                $day = $typeDays[$typeId] ?? null;
                foreach ($seen[$cpf] ?? [] as $other) {
                    if (TicketType::daysOverlap($day, $other)) {
                        throw new TicketException(TicketException::INVALID_HOLDER, "{$name} aparece em dois ingressos para o mesmo dia: cada pessoa tem um ingresso por dia.", 422, ['index' => $index, 'field' => 'holder_cpf']);
                    }
                }
                $seen[$cpf][] = $day;
            }

            $seatId = (int) ($item['seat_id'] ?? 0);
            $items[$index] = ['type_id' => $typeId, 'holder_name' => $name, 'holder_cpf' => $cpf, 'seat_id' => $seatId ?: null];
        }

        return array_values($items);
    }

    /**
     * As pessoas do título de quem compra (titular e dependentes ativos no
     * MultiClubes), por CPF. MultiClubes fora do ar: só o próprio comprador,
     * que já foi conferido no login.
     *
     * @return array<string, MemberProfile> cpf => perfil
     */
    public function titleMembers(?string $title, ?TicketBuyer $buyer = null): array
    {
        $family = [];

        if (filled($title)) {
            try {
                foreach ($this->profiles->byTitle((string) $title) as $profile) {
                    $family[Cpf::digits($profile->cpf)] = $profile;
                }
            } catch (\Throwable $e) {
                Log::warning('Ingressos: MultiClubes indisponível na busca do título; só o comprador.', ['title' => $title, 'error' => $e->getMessage()]);
            }
        }

        if ($buyer && ! isset($family[$buyer->cpf])) {
            $family[$buyer->cpf] = new MemberProfile($buyer->name, $buyer->cpf, (string) $buyer->title, null, null, $buyer->email, false);
        }

        return $family;
    }

    /**
     * Os titulares do pedido do sócio: cada item é uma pessoa do título (sem
     * CPF = o próprio comprador), com o nome do cadastro do clube. Pessoa de
     * fora do título: o site recusa (`holder_not_in_title`); o balcão avisa.
     *
     * @param  list<string>  $warnings
     */
    private function titleHolders(TicketBuyer $buyer, array $items, bool $site, array &$warnings): array
    {
        $family = $this->titleMembers($buyer->title, $buyer);

        foreach (array_values($items) as $index => $item) {
            $cpf = Cpf::digits((string) ($item['holder_cpf'] ?? '')) ?: $buyer->cpf;
            $items[$index]['holder_cpf'] = $cpf;

            if (isset($family[$cpf])) {
                $items[$index]['holder_name'] = $family[$cpf]->name;
                continue;
            }

            if ($site) {
                throw new TicketException(TicketException::HOLDER_NOT_IN_TITLE, 'O sócio compra para as pessoas do próprio título. Para outra pessoa, ela compra como não sócio (ou, se for sócia, pelo login dela).', 422, ['index' => $index]);
            }
            $warnings[] = ($item['holder_name'] ?? 'Uma pessoa') . " não é do título {$buyer->title} e vai ter ingresso com preço de sócio.";
        }

        return array_values($items);
    }

    /**
     * O CPF é de sócio de título ativo? MultiClubes fora do ar não trava a
     * venda ao não sócio: o pior caso é um sócio pagar o preço de não sócio.
     */
    private function isActiveMember(string $cpf): bool
    {
        try {
            return $this->profiles->byCpf($cpf) !== [];
        } catch (\Throwable $e) {
            Log::warning('Ingressos: MultiClubes indisponível na conferência de CPF de sócio; seguindo sem ela.', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Ninguém do pedido pode já ter ingresso ativo que cruze com o novo: no
     * mesmo dia, ou passaporte com qualquer dia.
     *
     * @param  list<array{0: string, 1: ?int}>  $holders  [cpf, dia do tipo (null = todos)]
     */
    private function assertNoActiveTicket(TicketEvent $event, array $holders, ?int $exceptOrderId = null): void
    {
        if ($holders === []) {
            return;
        }

        $existing = Ticket::occupying()
            ->people()
            ->with('type.day', 'type.event.days')
            ->where('ticket_event_id', $event->id)
            ->whereIn('holder_cpf', array_unique(array_column($holders, 0)))
            ->when($exceptOrderId, fn ($q) => $q->where('ticket_order_id', '!=', $exceptOrderId))
            ->get();

        foreach ($holders as [$cpf, $day]) {
            $taken = $existing->first(fn (Ticket $t) => $t->holder_cpf === $cpf && TicketType::daysOverlap($day, $t->type->ticket_event_day_id));

            if ($taken) {
                $label = $taken->type->validityLabel();

                throw new TicketException(
                    TicketException::ALREADY_HAS_TICKET,
                    "{$taken->holder_name} já tem ingresso para este evento" . ($label ? " ({$label})" : '') . '.',
                    409,
                    ['cpf' => Cpf::mask($taken->holder_cpf), 'day_id' => $taken->type->ticket_event_day_id],
                );
            }
        }
    }

    /**
     * O pedido travado e pronto para pagar: pendente (ou expirado pelo
     * prazo). Fora do prazo, confere de novo estoque, lotação e o "um por
     * CPF": sem lugar, `hold_expired` no site; com `$force` informado (baixa
     * manual), vira aviso.
     */
    private function lockPayable(TicketOrder $order, ?bool $force = null): TicketOrder
    {
        $event = TicketEvent::whereKey($order->ticket_event_id)->lockForUpdate()->firstOrFail();
        $order = TicketOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (! in_array($order->status, [TicketOrder::STATUS_PENDING_PAYMENT, TicketOrder::STATUS_EXPIRED], true)) {
            throw new TicketException(TicketException::INVALID_STATUS, 'Este pedido não está aguardando pagamento.', 409);
        }

        if ($order->holding()) {
            return $order;
        }

        $tickets = $order->tickets()->with('lot', 'type')->get();
        $problems = [];

        $occupied = $this->inventory->occupiedByLot($tickets->pluck('ticket_lot_id'), $order->id);
        foreach ($tickets->groupBy('ticket_lot_id') as $lotTickets) {
            $lot = $lotTickets->first()->lot;
            if ($lot->quantity !== null && ($occupied[$lot->id] ?? 0) + $lotTickets->count() > $lot->quantity) {
                $problems[] = "O {$lot->name} esgotou depois que o prazo do pedido venceu.";
            }
        }

        foreach ($tickets->map->type->unique('id')->filter(fn (TicketType $type) => $type->loadMissing('day')->sessionOver()) as $type) {
            $problems[] = "A sessão de {$type->fullName()} terminou depois que o prazo do pedido venceu.";
        }

        $people = $tickets->reject(fn (Ticket $t) => $t->isSeat());

        foreach ($this->inventory->capacityOverflow($event, $people->map(fn (Ticket $t) => $t->type->ticket_event_day_id)->values()->all(), $order->id) as $full) {
            $problems[] = 'A lotação do evento' . ($full['day'] ? ' em ' . $full['day']->label() : '') . ' acabou depois que o prazo do pedido venceu.';
        }

        try {
            $this->assertNoActiveTicket($event, $people->map(fn (Ticket $t) => [$t->holder_cpf, $t->type->ticket_event_day_id])->values()->all(), $order->id);
        } catch (TicketException $e) {
            $problems[] = $e->getMessage();
        }

        // O lugar volta a ser preso ao pedido; se outra pessoa já o pegou,
        // recusa sempre — nem a baixa manual vende o mesmo lugar duas vezes.
        $lost = [];
        foreach ($tickets->filter(fn (Ticket $t) => $t->isSeat()) as $ticket) {
            try {
                $this->seats->claim($ticket, $ticket->type->dayKey());
            } catch (TicketException) {
                $lost[] = $ticket->ticket_seat_id;
            }
        }
        if ($lost !== []) {
            throw new TicketException(TicketException::HOLD_EXPIRED, 'O prazo do pedido venceu e o lugar foi reservado por outra pessoa. O valor será estornado.', 409, [
                'detail' => [$this->seats->taken($lost)->getMessage()],
                'seat_ids' => $lost,
            ]);
        }

        $coupon = $order->coupon;
        $discounted = $tickets->where('discount_amount', '>', 0)->count();
        if ($coupon && $coupon->max_uses !== null && $discounted > 0 && $coupon->usedCount($order->id) + $discounted > $coupon->max_uses) {
            $problems[] = "O cupom {$coupon->code} esgotou depois que o prazo do pedido venceu.";
        }
        if ($coupon && $discounted > 0 && ! $coupon->accountHasUse($order->buyer_cpf, $order->id)) {
            $problems[] = "O cupom {$coupon->code} já foi usado por esta conta em outra compra depois que o prazo do pedido venceu.";
        }

        if ($force === null && $problems !== []) {
            throw new TicketException(TicketException::HOLD_EXPIRED, 'O prazo do pedido venceu e os ingressos não estão mais disponíveis. O valor será estornado.', 409, ['detail' => $problems]);
        }
        ConfirmationRequired::unless((bool) $force, $problems);

        return $order;
    }

    private function assertAmount(TicketOrder $order, float $paid): void
    {
        $total = round((float) $order->total, 2);

        if (abs(round($paid, 2) - $total) > 0.001) {
            throw new TicketException(TicketException::PAYMENT_MISMATCH, 'O valor pago não confere com o total do pedido.', 422, ['expected' => $total]);
        }
    }

    private function markPaid(TicketOrder $order, TicketPayment $payment): void
    {
        $order->update([
            'status' => TicketOrder::STATUS_PAID,
            'paid_at' => $payment->paid_at,
            'expired_at' => null,
        ]);

        Ticket::where('ticket_order_id', $order->id)
            ->whereIn('status', [Ticket::STATUS_PENDING, Ticket::STATUS_EXPIRED])
            ->update(['status' => Ticket::STATUS_VALID]);
    }

    /** Estorno pela eRede, até o disponível no pagamento (o estorno único do Financeiro). */
    private function refund(TicketPayment $payment, float $amount, User $user): float
    {
        return (new PaymentRefunder($this->rede))->refund($payment, $amount, $user->id, clamp: true);
    }
}
