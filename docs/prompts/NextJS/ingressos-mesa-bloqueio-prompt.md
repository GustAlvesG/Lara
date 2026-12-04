# Prompt para o agent do site (Next.js) — Ingressos: mesa vendida por fora e mesa bloqueada

> Sistema externo: **NextJS** (site de locação/reservas, o mesmo das Reservas e dos Torneios).
> Origem: O Lara, 04/12/2026. É a **atualização v12** do contrato em
> `docs/funcionalidades/ingressos-site-prompt.md` (o texto abaixo é o mesmo da seção v12).

---

O Lara ganhou duas ferramentas para as mesas. **Nenhuma rota, campo ou `reason` novo**: o que
muda é o que já vem nos campos de sempre. O site só precisa garantir os três pontos abaixo.

## 1. Mesa vendida por fora

A equipe pode guardar no Lara uma mesa que já foi vendida fora do sistema, só com o nome de
quem ficou com ela. Para o site:

- No mapa (`GET /events/{id}/maps/{mapId}` e `/member`) ela vem `status: "sold"`, como
  qualquer mesa vendida. O site não recebe o nome.
- Se alguém tentar comprá-la (mapa desatualizado), o pedido e o `quote` recusam com o
  `seat_taken` de sempre (409, `context.seat_ids`). Trate como hoje: recarregue o mapa e peça
  outra mesa.

## 2. Mesa bloqueada

Cada lugar pode ser bloqueado no Lara: para todos, só para o site ou só para o balcão, sempre
ou num período. Quando o bloqueio vale para o site:

- No mapa ela vem `status: "unavailable"` (como a mesa desativada). Não mostre o motivo — o
  Lara não manda.
- Compra que insista nela recusa `seat_not_found` (422, `context.seat_id`), com a mensagem
  "O lugar M12 não está à venda.". Mostre a mensagem, recarregue o mapa e peça outra mesa.
- O bloqueio por período começa e termina sozinho: o mapa já se recarrega a cada
  `refresh_after` segundos; não guarde a situação das mesas em cache por mais tempo que isso.
- `seats_free` do tipo não desconta a mesa bloqueada só para o site (o balcão ainda vende).
  Use `seats_free` só como informação; quem decide se dá para escolher é o `status` de cada
  lugar no mapa.

## 3. "De quem é esta mesa?" sem código

`GET /api/tickets/seat-lookup/{eventId}` pode responder `status: "sold"` com
`owner.code_hint: null` e `owner.sold_on: null` (a mesa vendida por fora não tem ingresso):

```json
{ "status": "sold",
  "owner": { "name": "João S.", "code_hint": null, "sold_on": null },
  "message": "M12 · Mesa: vendido para João S." }
```

Mostre só o nome quando `code_hint` vier nulo (sem "ingresso •••" vazio). Uma mesa bloqueada
sem dono vem `unavailable`, com a mensagem de sempre.

## O que não muda

- Rotas, autenticação, corpo do pedido, pagamento, cupom, "meus ingressos".
- Os `reason` existentes (`seat_taken`, `seat_not_found`, `seat_captive`).

## Como testar (homologação)

1. No Lara, Ingressos › evento › Mapas › **Vendidas por fora**: guarde a M1 para "João Silva".
   No site, a M1 aparece vendida; no `/mesas`, "M1" mostra "João S." sem código.
2. Em Mapas › Desenhar, clique na M2, **Bloqueio: Online**, Salvar desenho. No site a M2 fica
   indisponível; forçar o `seat_id` da M2 no pedido dá `seat_not_found`.
3. Mude para **Bloqueio: Local**: a M2 volta a ficar livre no site e vende normalmente.
4. **Total** com "Bloqueado de" daqui a 2 minutos: livre agora, indisponível depois do horário
   (sem recarregar a página, no próximo `refresh_after`).
