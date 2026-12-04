<?php

namespace App\Http\Controllers\Ticket;

use App\Authorization\Permissions as P;
use App\Exceptions\ConfirmationRequired;
use App\Exceptions\TicketException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Ticket\Concerns\ResolvesCounterBuyer;
use App\Models\Ticket\Ticket;
use App\Models\Ticket\TicketEvent;
use App\Models\Ticket\TicketMap;
use App\Models\Ticket\TicketOrder;
use App\Services\Finance\PaymentMethods;
use App\Services\MultiClubes\MemberProfile;
use App\Services\MultiClubes\MemberProfileLookup;
use App\Services\Ticket\TicketBuyer;
use App\Services\Ticket\TicketCaptiveService;
use App\Services\Ticket\TicketInventory;
use App\Services\Ticket\TicketOrderService;
use App\Services\Ticket\TicketPdf;
use App\Services\Ticket\TicketPresenter;
use App\Services\Ticket\TicketPrintService;
use App\Support\Cpf;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Ingressos › Vender (03/12/2026; habilidade `vender-ingressos`): a venda no
 * balcão, paga por fora (dinheiro, Pix, maquininha), numa tela só — o que
 * vende (quantidade por tipo, lugar no mapa), quem compra (o CPF decide se é
 * sócio), o total ao vivo (`quote`, a mesma régua do pedido) e a forma de
 * pagamento. Vendido, imprime na térmica e volta zerada para o próximo.
 *
 * Quem tem só `ingressos.vender` (a atendente) vê, reimprime, baixa o PDF e
 * reenvia o e-mail só das vendas dela; não cancela, não troca titular e não
 * mexe em pedido alheio (isso é `ingressos.vendas`). Cortesia continua na
 * tela Emitir.
 */
class TicketCounterController extends Controller
{
    use ResolvesCounterBuyer;

    /** Vendas recentes da pessoa na tela (de hoje, do evento). */
    private const RECENT = 15;

    public function __construct(private TicketOrderService $orders)
    {
    }

    /** Os eventos à venda; com um só, vai direto para ele. */
    public function pick(): View|RedirectResponse
    {
        $events = TicketEvent::query()
            ->whereIn('status', [TicketEvent::STATUS_PUBLISHED, TicketEvent::STATUS_DRAFT])
            ->where('ends_at', '>=', now())
            ->whereHas('types', fn ($q) => $q->active())
            ->orderBy('starts_at')
            ->get();

        if ($events->count() === 1) {
            return redirect()->route('tickets.counter.show', $events->first());
        }

        return view('tickets.counter.pick', ['events' => $events]);
    }

    public function show(Request $request, TicketEvent $event, TicketInventory $inventory, TicketCaptiveService $captives): View
    {
        $event->load(['days', 'types' => fn ($q) => $q->active()->with('lots', 'day', 'map'), 'coupons' => fn ($q) => $q->where('active', true)]);

        $summary = collect($inventory->summary($event))
            ->filter(fn (array $row) => $row['type']->active)
            ->values();

        return view('tickets.counter.show', [
            'event' => $event,
            'summary' => $summary,
            'methods' => PaymentMethods::MANUAL,
            'recent' => $this->recent($event, $request),
            'printOrder' => $request->session()->get('counter_print'),
            'old' => $this->oldSale($request),
            // As cativas guardadas: a tela mostra as de quem compra (04/12/2026).
            'captives' => $captives->forSale($event),
        ]);
    }

    /**
     * A venda que voltou com erro ou aviso, para a tela remontar o carrinho.
     * A `ref` de cada pessoa do título vira o CPF mascarado (a busca nova
     * cifra de novo, com outra `ref`).
     */
    private function oldSale(Request $request): ?array
    {
        $old = $request->old();
        if (! is_array($old) || empty($old['items'])) {
            return null;
        }

        $old['items'] = array_values(array_map(function ($item) {
            $item = (array) $item;
            try {
                $cpf = $this->refCpf($item['holder_ref'] ?? null);
            } catch (ValidationException) {
                $cpf = null;
            }
            unset($item['holder_ref']);

            return $item + ['holder_mask' => $cpf ? Cpf::mask($cpf) : null];
        }, (array) $old['items']));

        return array_intersect_key($old, array_flip([
            'buyer_kind', 'buyer_cpf', 'member_title', 'buyer_name', 'buyer_email', 'buyer_phone',
            'items', 'coupon_code', 'payment_method', 'received', 'manual_notes', 'print',
        ]));
    }

    /**
     * Quem compra, pelo CPF: sócio (as pessoas do título, com `ref` cifrada em
     * vez do CPF) ou não sócio. CPF em mais de um título: a lista de matrículas.
     */
    public function buyer(Request $request, TicketEvent $event, MemberProfileLookup $profiles): JsonResponse
    {
        $cpf = Cpf::digits((string) $request->query('cpf'));
        if (! Cpf::isValid($cpf)) {
            return response()->json(['message' => 'CPF inválido.'], 422);
        }

        try {
            $found = $profiles->byCpf($cpf);
        } catch (\Throwable $e) {
            return response()->json(['kind' => TicketOrder::BUYER_GUEST, 'offline' => true]);
        }

        $title = trim((string) $request->query('matricula'));
        if ($title !== '') {
            $found = array_values(array_filter($found, fn ($p) => $p->title === $title));
        }
        $titles = array_values(array_unique(array_map(fn ($p) => $p->title, $found)));

        if ($titles === []) {
            return response()->json(['kind' => TicketOrder::BUYER_GUEST]);
        }
        if (count($titles) > 1) {
            return response()->json(['kind' => TicketOrder::BUYER_MEMBER, 'titles' => $titles]);
        }

        $buyer = TicketBuyer::member($found[0]);
        $family = $this->orders->titleMembers($buyer->title, $buyer);
        $taken = Ticket::occupying()->people()
            ->where('ticket_event_id', $event->id)
            ->whereIn('holder_cpf', array_map(fn ($key) => str_pad((string) $key, 11, '0', STR_PAD_LEFT), array_keys($family)))
            ->pluck('holder_cpf')->unique()->all();

        return response()->json([
            'kind' => TicketOrder::BUYER_MEMBER,
            'title' => $buyer->title,
            'name' => $buyer->name,
            'email' => $buyer->email,
            'people' => collect($family)->map(function (MemberProfile $p, $key) use ($buyer, $taken) {
                $cpf = str_pad((string) $key, 11, '0', STR_PAD_LEFT);

                return [
                    'ref' => Crypt::encryptString('counter|' . $cpf),
                    'name' => $p->name,
                    'cpf' => Cpf::mask($cpf),
                    'titular' => $p->titular,
                    'is_buyer' => $cpf === $buyer->cpf,
                    'has_ticket' => in_array($cpf, $taken, true),
                ];
            })->sortByDesc('is_buyer')->values(),
        ]);
    }

    /** O mapa com a situação dos lugares (sem o nome de quem comprou). */
    public function map(Request $request, TicketEvent $event, TicketMap $map, TicketPresenter $presenter): JsonResponse
    {
        $event->load('days');
        $day = $event->hasDays() ? ($event->days->firstWhere('id', $request->integer('dia')) ?? $event->days->first()) : null;

        return response()->json($presenter->seatMap($map, $day));
    }

    /** O total ao vivo: preço do lote, cupom e avisos, sem gravar nada. */
    public function quote(Request $request, TicketEvent $event): JsonResponse
    {
        try {
            [$buyer, $items, $data] = $this->sale($request, quote: true);
            $quote = $this->orders->quote($event, $buyer, $items, $request->user(), $data['coupon_code'] ?? null, partialHolders: true);
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        } catch (TicketException|InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($quote);
    }

    public function store(Request $request, TicketEvent $event): RedirectResponse
    {
        [$buyer, $items, $data] = $this->sale($request);

        $notes = trim((string) ($data['manual_notes'] ?? ''));
        if ($data['payment_method'] === 'manual_cash' && filled($data['received'] ?? null)) {
            $notes = trim('Recebido em dinheiro: R$ ' . number_format((float) $data['received'], 2, ',', '.') . ($notes !== '' ? ". {$notes}" : ''));
        }

        try {
            $order = $this->orders->issueAtCounter(
                $event, $buyer, $items, $request->user(), TicketOrderService::ISSUE_EXTERNAL,
                ['payment_method' => $data['payment_method'], 'manual_notes' => $notes !== '' ? $notes : null],
                $data['coupon_code'] ?? null,
                $request->boolean('force'),
            );
        } catch (TicketException|InvalidArgumentException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        $count = $order->tickets()->count();
        $message = "Venda {$order->id}: {$count} ingresso(s), R$ " . number_format((float) $order->total, 2, ',', '.')
            . ($order->buyer_email ? ", enviados para {$order->buyer_email}." : '.');

        return redirect()->route('tickets.counter.show', $event)
            ->with('success', $message)
            ->with('counter_print', $request->boolean('print') ? $order->id : null);
    }

    /** Reimprime na térmica (conta a via, como no pedido). */
    public function print(Request $request, TicketOrder $order, TicketPrintService $printer): View
    {
        $this->authorizeOrder($request, $order);

        try {
            $tickets = $printer->prepare($order->loadMissing('event'), array_map('intval', (array) $request->input('ticket_ids', [])), $request->user());
        } catch (TicketException|InvalidArgumentException $e) {
            abort(409, $e->getMessage());
        }

        return view('tickets.print.thermal', ['order' => $order, 'tickets' => $tickets, 'by' => $request->user()]);
    }

    public function pdf(Request $request, TicketOrder $order, TicketPdf $pdf)
    {
        $this->authorizeOrder($request, $order);
        abort_unless($order->status === TicketOrder::STATUS_PAID, 404);

        return $pdf->download($order);
    }

    public function resend(Request $request, TicketOrder $order): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $sent = $this->orders->resendLink($order, $request->user());

        return back()->with($sent ? 'success' : 'error', $sent ? "E-mail reenviado para {$order->buyer_email}." : 'O e-mail não saiu (sem endereço, endereço inválido ou falha no envio).');
    }

    /**
     * Comprador e itens da venda. `buyer_kind` vem da busca pelo CPF; o sócio
     * leva a `ref` de cada pessoa do título, o não sócio nome e CPF de cada
     * ingresso. Lugar marcado: `seat_id` (o responsável é quem compra).
     *
     * @return array{0: TicketBuyer, 1: list<array<string, mixed>>, 2: array<string, mixed>}
     */
    private function sale(Request $request, bool $quote = false): array
    {
        $guest = $request->input('buyer_kind') !== TicketOrder::BUYER_MEMBER;

        $data = $request->validate([
            'buyer_kind' => ['required', Rule::in([TicketOrder::BUYER_MEMBER, TicketOrder::BUYER_GUEST])],
            'buyer_cpf' => 'required|string|max:20',
            'member_title' => 'nullable|string|max:20',
            'buyer_name' => [$guest && ! $quote ? 'required' : 'nullable', 'string', 'max:255'],
            'buyer_email' => 'nullable|email|max:255',
            'buyer_phone' => 'nullable|string|max:30',
            'items' => 'required|array|min:1|max:50',
            'items.*.type_id' => 'required|integer',
            'items.*.holder_ref' => 'nullable|string|max:1000',
            'items.*.holder_name' => [$guest && ! $quote ? 'required' : 'nullable', 'string', 'max:255'],
            'items.*.holder_cpf' => [$guest && ! $quote ? 'required' : 'nullable', 'string', 'max:20'],
            'items.*.seat_id' => 'nullable|integer',
            'coupon_code' => 'nullable|string|max:40',
            'payment_method' => [$quote ? 'nullable' : 'required', Rule::in(PaymentMethods::manualKeys())],
            'received' => 'nullable|numeric|min:0|max:100000',
            'manual_notes' => 'nullable|string|max:400',
        ], [], [
            'buyer_cpf' => 'CPF de quem compra',
            'buyer_name' => 'nome de quem compra',
            'items' => 'ingressos',
            'items.*.holder_name' => 'nome do titular',
            'items.*.holder_cpf' => 'CPF do titular',
            'payment_method' => 'forma de pagamento',
        ]);

        $cpf = Cpf::digits($data['buyer_cpf']);
        if (! Cpf::isValid($cpf)) {
            throw ValidationException::withMessages(['buyer_cpf' => 'CPF de quem compra é inválido.']);
        }

        if ($guest) {
            $buyer = TicketBuyer::guest($cpf, (string) ($data['buyer_name'] ?? '') ?: 'Comprador', $data['buyer_email'] ?? null, $data['buyer_phone'] ?? null);
        } else {
            $buyer = $this->memberBuyer($cpf, $data['member_title'] ?? null, 'buyer_cpf');
        }

        $items = array_map(function (array $item) use ($guest, $quote) {
            $row = ['type_id' => (int) $item['type_id'], 'seat_id' => isset($item['seat_id']) ? (int) $item['seat_id'] : null];

            if ($guest) {
                $row['holder_name'] = (string) ($item['holder_name'] ?? '');
                $row['holder_cpf'] = Cpf::digits((string) ($item['holder_cpf'] ?? '')) ?: null;
            } else {
                $row['holder_name'] = null;
                $row['holder_cpf'] = $this->refCpf($item['holder_ref'] ?? null);
            }

            return $row;
        }, array_values($data['items']));

        // No cálculo, o titular ainda pela metade (sem nome ou com o CPF
        // incompleto) entra sem CPF: não recusa enquanto a atendente digita.
        if ($quote && $guest) {
            $items = array_map(fn (array $row) => $row['holder_cpf'] !== null && Cpf::isValid($row['holder_cpf']) && mb_strlen(trim($row['holder_name'])) >= 3
                ? $row
                : array_merge($row, ['holder_cpf' => null]), $items);
        }

        return [$buyer, $items, $data];
    }

    /** O CPF da `ref` cifrada da busca do título; vazio = quem compra. */
    private function refCpf(?string $ref): ?string
    {
        if (blank($ref)) {
            return null;
        }

        try {
            [$prefix, $cpf] = explode('|', Crypt::decryptString($ref), 2) + [null, null];
        } catch (DecryptException) {
            throw ValidationException::withMessages(['items' => 'Pessoa do título inválida: busque o CPF do sócio de novo.']);
        }

        if ($prefix !== 'counter' || ! Cpf::isValid((string) $cpf)) {
            throw ValidationException::withMessages(['items' => 'Pessoa do título inválida: busque o CPF do sócio de novo.']);
        }

        return $cpf;
    }

    /** As vendas da pessoa hoje, neste evento, com o que dá para refazer. */
    private function recent(TicketEvent $event, Request $request)
    {
        return $event->orders()
            ->with(['tickets.type', 'payment'])
            ->where('origin', TicketOrder::ORIGIN_COUNTER)
            ->where('courtesy', false)
            ->where('created_by', $request->user()->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->orderByDesc('id')
            ->limit(self::RECENT)
            ->get();
    }

    /** Quem só vende mexe só nas próprias vendas; `ingressos.vendas` mexe em todas. */
    private function authorizeOrder(Request $request, TicketOrder $order): void
    {
        $user = $request->user();

        abort_unless(
            $user->can(P::INGRESSOS_VENDAS) || ((int) $order->created_by === (int) $user->id && $order->origin === TicketOrder::ORIGIN_COUNTER),
            403,
        );
    }
}
