# Prompt para o agent do site (Next.js) — Ingressos: limites do cupom de desconto

> Sistema externo: **NextJS** (site de locação/reservas, o mesmo das Reservas e dos Torneios).
> Origem: O Lara, 04/12/2026. É a **atualização v11** do contrato em
> `docs/funcionalidades/ingressos-site-prompt.md` (o texto abaixo é o mesmo da seção v11).

---

O cupom de desconto dos ingressos ganhou dois limites. Tudo é **aditivo**: nenhuma rota
mudou, nenhum campo saiu. **Quem calcula o desconto continua sendo O Lara**: o site só precisa
mostrar o que vem no `quote`/pedido e explicar a recusa nova.

## 1. Os dois limites

- **Compras por conta**: quantas compras a mesma conta pode fazer com o cupom. "Conta" = o
  **CPF de quem compra** (o sócio logado, ou o CPF do comprador não sócio). Conta como uso a
  compra paga ou ainda dentro do prazo de pagamento; compra que venceu sem pagar devolve o
  uso. Os cupons novos vêm com **1**.
- **Ingressos com desconto por compra**: quantos ingressos de uma compra levam o desconto.
  Ex.: cupom de 50% com limite 1 e uma compra de 2 ingressos → um sai pela metade e o outro
  pelo preço cheio. Os primeiros ingressos do pedido (na ordem do array `tickets` que o site
  manda) são os que levam o desconto. **Isso não é recusa**: o pedido é criado normalmente.

## 2. `coupon-check` mostra os limites

`POST /api/tickets/events/{id}/coupon-check` ganhou dois campos (nulo = sem limite):

```json
{ "code": "METADE", "description": "Metade do preço", "kind": "percent", "value": 50,
  "label": "50%", "audience": "all", "type_ids": null, "ends_at": null,
  "per_account": 1, "tickets_per_order": 1 }
```

Mostre junto do cupom aplicado, por exemplo: "50% em 1 ingresso por compra · 1 uso por
pessoa". O `coupon-check` **não** sabe quem compra: ele não diz se a conta já usou o cupom.
Isso aparece no `quote` e no pedido.

## 3. Desconto só em parte dos ingressos

No `quote` (`POST /events/{id}/quote` e `/guest-quote`) e no pedido, cada item já traz
`list_price`, `discount_amount` e `amount`. Com o limite por compra, alguns itens vêm com
`discount_amount: 0`. Mostre o desconto **por linha** ("de R$ 80,00 por R$ 40,00" só na linha
que teve desconto), e não "50% em tudo". Se a pessoa aumentar a quantidade, o total ao vivo
deixa claro que o ingresso a mais sai pelo preço cheio.

## 4. Recusa nova: `coupon_account_limit`

| `reason` | Status | Quando | Mostre |
|---|---|---|---|
| `coupon_account_limit` | 409 | A conta (CPF de quem compra) já usou o cupom o número de vezes permitido (`context.per_account`). | No campo do cupom: "Você já usou este cupom" (ou "…as N vezes que ele permite") e deixe seguir **sem o cupom**. |

Vem no `quote` e na criação do pedido (`orders` / `guest-orders`), como as outras recusas do
cupom (`coupon_invalid`, `coupon_not_applicable`, `coupon_exhausted`). Inclua na tabela de
mensagens do checkout.

## O que não muda

- Rotas, autenticação, corpo do pedido, pagamento, "meus ingressos".
- `coupon_exhausted` continua sendo o limite total do cupom (somando todas as compras).

## Como testar (homologação)

1. No Lara (Ingressos › evento › Cupons), crie `METADE`: 50%, 1 compra por conta, 1 ingresso
   com desconto por compra.
2. No site, como não sócio, coloque 2 ingressos com `METADE`: o `quote` traz um item com
   desconto e outro sem; o total é 1,5 × o preço. O `coupon-check` mostra `per_account: 1` e
   `tickets_per_order: 1`.
3. Crie o pedido e pague (ou deixe pendente, dentro do prazo). Comece outra compra com o
   **mesmo CPF** e o mesmo cupom: `coupon_account_limit`. Com outro CPF, funciona.
4. Deixe um pedido vencer sem pagar: o mesmo CPF volta a poder usar o cupom.
