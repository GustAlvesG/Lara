# Prompt para o agent do site (Next.js): Ingressos, ordem das mesas

> Sistema externo: **NextJS** (site de locação/reservas, o mesmo das Reservas e dos Torneios).
> Origem: O Lara, 04/12/2026. É a **atualização v14** do contrato em
> `docs/funcionalidades/ingressos-site-prompt.md` (o texto abaixo é o mesmo da seção v14).
> Se ainda não fez a v13 ([ingressos-mesa-reservada-prompt.md](ingressos-mesa-reservada-prompt.md)), faça-a antes.

---

O Lara passou a mandar as mesas **em ordem natural**: M1, M2, M3… M10 (antes vinham na ordem
em que foram desenhadas). O clube quer essa ordem em **toda lista, menu, busca e tabela** de
mesas; só o mapa segue o desenho.

**Nenhuma rota, campo ou `reason` novo.**

1. O `seats` de `GET /api/tickets/events/{id}/maps/{mapId}` (e de `.../member`) já chega em
   M1, M2… M10. O desenho usa `x`/`y`, então nada muda nele.
2. Onde o site lista mesas fora do desenho, como a lista de lugares escolhidos, o resumo do
   pedido, "meus ingressos", um seletor ou uma busca de mesa, ou o `context.labels` do
   `seat_not_found` na tela `/mesas`, ordene pelo rótulo em ordem natural, sem diferença de
   maiúscula:
   `a.localeCompare(b, 'pt-BR', { numeric: true, sensitivity: 'base' })`. Não use a ordem
   alfabética simples (que dá M1, M10, M2).
3. Teste: um mapa com M1, M2 e M10 aparece como M1, M2, M10 em todas as listas do site.
