# Prompt para o agent do site (Next.js) — Ingressos: "De quem é esta mesa?", total antes de pagar e compra mais simples

> Sistema externo: **NextJS** (site de locação/reservas, o mesmo das Reservas e dos Torneios).
> Origem: O Lara, 03/12/2026. É a **atualização v10** do contrato em
> `docs/funcionalidades/ingressos-site-prompt.md` (o texto abaixo é o mesmo da seção v10).

---

O Lara ganhou três coisas que o site precisa usar. Tudo é **aditivo**: nenhuma rota saiu,
nenhum campo mudou de tipo, as recusas antigas continuam. Todas as rotas novas ficam no mesmo
grupo das outras de ingressos: pedem o `api_token` do site (`Authorization: Bearer`) e, como as
outras, são chamadas **pelo servidor do Next** (o navegador do visitante não alcança O Lara;
o token nunca vai para o navegador).

## 1. Tela nova `/mesas`: "De quem é esta mesa?"

**Por quê:** em evento com mesa marcada, às vezes duas pessoas dizem que compraram a mesma
mesa e cobram de um funcionário a solução. O Lara não vende o mesmo lugar duas vezes no mesmo
dia; quase sempre a confusão é de dia (mesa de sábado × de domingo) ou de mapa (Mesa 12 do
salão × Bistrô 12). O clube vai colar nas mesas **um QR Code só, permanente**, que abre
`{site}/mesas`. A própria pessoa confere de quem é a mesa.

O QR não muda de evento para evento: a tela **sempre** começa pelos eventos de hoje. O caminho
é `/mesas` (se precisar de outro, avise: o Lara imprime o QR a partir de
`TICKETS_SEAT_LOOKUP_PATH`).

**Página pública, sem login, pensada para o celular** (é aberta pela câmera, em pé, no salão).
Três passos numa tela só:

1. **Evento de hoje.** `GET /api/tickets/seat-lookup` →

   ```json
   {
     "events": [
       {
         "id": 12, "title": "Réveillon 2027", "venue": "Salão Nobre",
         "starts_at": "2026-12-31T22:00:00-03:00", "ends_at": "2027-01-01T05:00:00-03:00",
         "days": [],
         "types": [
           { "id": 40, "name": "Mesa Vip", "map_name": "Mesas", "seat_category": "Vip", "day_id": null, "day_label": null },
           { "id": 41, "name": "Bistrô", "map_name": "Bistrôs", "seat_category": null, "day_id": null, "day_label": null }
         ]
       }
     ]
   }
   ```

   "Hoje" = o evento (ou o dia/sessão do evento de vários dias) que **começa hoje** ou que
   **está acontecendo agora** (o baile que passa da meia-noite continua aparecendo de
   madrugada). Só vêm eventos com algum tipo de lugar marcado. Com um evento só, já deixe
   escolhido. Lista vazia: "Nenhum evento com mesas hoje."

2. **Tipo.** Os `types` do evento escolhido, como botões grandes (`name`; se houver
   `day_label`, mostre-o junto — no evento de vários dias pode haver "Mesa · Sáb 13/02" e
   "Mesa · Dom 14/02"). Um tipo só: já escolhido.

3. **Número.** Um campo de texto (o rótulo pode ter letras: "M12", "V3"), com o botão
   **Ver**. `GET /api/tickets/seat-lookup/{eventId}?type_id=40&seat=12` →

   ```json
   {
     "event": { "id": 12, "title": "Réveillon 2027" },
     "day": null,
     "type": { "id": 40, "name": "Mesa Vip" },
     "map": { "id": 7, "name": "Mesas" },
     "seat": { "label": "V12", "category": "Vip", "places": 6 },
     "status": "sold",
     "owner": { "name": "Maria S.", "code_hint": "RE-•••91", "sold_on": "2026-12-02" },
     "message": "V12 · Mesa Vip: vendido para Maria S. (ingresso RE-•••91)."
   }
   ```

   O Lara acha o lugar pelo rótulo sem diferença de maiúscula, espaço ou hífen ("v 12" =
   "V12") ou, quando só um lugar do tipo tem aquele número, pelo número ("12" acha "V12").

**O resultado**, grande e claro, com o lugar, o tipo, o mapa e o dia (quando houver):

| `status` | Mostre |
|---|---|
| `sold` | "**Vendida para Maria S.**" e "Ingresso RE-•••91 — confira com o ingresso de quem está na mesa." |
| `held` | "Reservada: o pagamento está em andamento." (sem nome) |
| `free` | "Ninguém comprou este lugar." |
| `unavailable` | "Ninguém comprou este lugar (ele não está à venda)." |

`owner` só vem em `sold`. **Não peça nem mostre nada além disso** (o Lara não manda CPF, e-mail,
telefone nem o nome inteiro, de propósito: a tela é pública). Não guarde o resultado em cache
por mais de alguns segundos: ponha um botão **Consultar de novo** e **Outra mesa** (volta ao
passo 3 com o mesmo evento e tipo).

**Recusas** (`{message, reason, context?}`):

| `reason` | Status | Mostre |
|---|---|---|
| `seat_not_found` | 404 | `message` ("Não achamos o lugar…") e, se quiser, os rótulos que existem (`context.labels`) para a pessoa tocar num deles. |
| `type_not_found` | 404 | "Esse tipo não existe neste evento hoje." Volte ao passo 2. |
| `event_not_found` | 404 | "Este evento não acontece hoje." Recarregue a lista. |
| 429 | — | "Muitas consultas seguidas. Espere um minuto." (30 consultas por minuto; a lista, 60.) |

## 2. O total antes de pagar (`quote`)

Duas rotas novas calculam o pedido **pela mesma régua do pedido** (lote vigente, cupom, lugar,
lotação, "um por CPF"), **sem gravar nada e sem prender lugar nem estoque**:

| Método | Rota | Quem | Corpo |
|---|---|---|---|
| POST | `/api/tickets/events/{id}/quote` | sócio (header `Session` com o JWT) | o mesmo de `POST /api/tickets/events/{id}/orders` |
| POST | `/api/tickets/events/{id}/guest-quote` | não sócio | o mesmo de `POST /api/tickets/events/{id}/guest-orders` |

Resposta 200:

```json
{
  "total": 260.0,
  "discount_total": 20.0,
  "coupon_code": "VERAO10",
  "items": [
    { "type_id": 3, "type": "Pista", "lot": "2º lote", "seat_id": null, "seat": null, "list_price": 100.0, "discount_amount": 10.0, "amount": 90.0 },
    { "type_id": 3, "type": "Pista", "lot": "2º lote", "seat_id": null, "seat": null, "list_price": 100.0, "discount_amount": 10.0, "amount": 90.0 },
    { "type_id": 9, "type": "Mesa", "lot": "1º lote", "seat_id": 55, "seat": "M12", "list_price": 80.0, "discount_amount": 0.0, "amount": 80.0 }
  ]
}
```

As **recusas são as mesmas do pedido** (`sold_out`, `capacity_full`, `already_has_ticket`,
`coupon_*`, `seat_taken`, `limit_per_order`, `session_closed`…), com o mesmo `reason` e
`context`. Use o `quote` para mostrar o total e os problemas **antes** de criar o pedido e de ir
para a eRede. Ele não reserva nada: o pedido (`orders` / `guest-orders`) continua sendo quem
prende o lugar por 10 minutos, e pode recusar se alguém comprou no meio-tempo. Limite: 30 por
minuto — chame com *debounce* (uns 400 ms depois da última mudança), nunca a cada tecla.

## 3. Compra mais simples (o fluxo que o clube quer)

O clube pediu que a compra online seja fluida e fácil. Com o que a API já tem, mais o `quote`:

1. **Uma tela de escolha**: todos os tipos do evento com o preço do lote atual e botões **−/+**
   (no lugar de escolher ingresso por ingresso). Mesa/bistrô/camarote: o mapa na mesma tela.
2. **Sócio**: as pessoas do título (`GET /api/tickets/my-title?event_id=`) em caixinhas para
   marcar, com o tipo de cada uma; quem já tem ingresso (`has_ticket`, `days_taken`) aparece
   marcado e desabilitado.
3. **Não sócio**: o comprador já vem como **o primeiro titular** ("o ingresso é para mim",
   marcado por padrão). Guarde no navegador (`localStorage`) só nome, e-mail e telefone **de
   quem compra**, para a próxima compra; nunca os dados das outras pessoas.
4. **Total ao vivo** com o `quote` (seção 2): linhas por tipo e lote, o desconto do cupom e o
   total, com a recusa explicada no lugar certo (ex.: `already_has_ticket` na linha da pessoa,
   `seat_taken` no lugar). O botão de pagar só libera com o `quote` sem erro.
5. **Contador do prazo** depois de criar o pedido (`hold_until`): "Seus ingressos estão
   guardados por 9:42".
6. **Confirmação com o QR na própria tela** depois do pagamento (o pedido pago já traz `code` e
   `qr_code` de cada ingresso), além do e-mail e do PDF.
7. **Mensagens claras** para cada `reason` (a lista completa está no contrato), sem "erro
   inesperado" genérico.

Não precisa ser tudo de uma vez: os itens 1, 3 e 4 são os que mais encurtam a compra.

## O que não muda

- Rotas, autenticação, o `api_token`, o JWT do sócio, os campos e as recusas antigas.
- O pedido, o pagamento, "meus ingressos" e o mapa (`/events/{id}/maps/{mapId}`) seguem iguais.
- O check-in não é do site.

## Como testar (homologação)

1. No Lara, crie um evento que comece hoje (ou esteja acontecendo agora), com um mapa de mesas
   e um tipo de lugar marcado; publique e venda uma mesa a "Maria Aparecida da Silva".
2. Abra `/mesas` no celular: o evento aparece; escolha o tipo, digite o número da mesa vendida
   → "Vendida para Maria S." com o final do código; uma mesa livre → "Ninguém comprou"; um
   número que não existe → a mensagem e os rótulos.
3. Um evento daqui a 20 dias **não** aparece em `/mesas`.
4. Na compra, monte um pedido com cupom: o total do `quote` bate com o do pedido criado depois.
   Venda a mesma mesa por outra aba antes de pagar: o `quote` passa a responder `seat_taken`.
