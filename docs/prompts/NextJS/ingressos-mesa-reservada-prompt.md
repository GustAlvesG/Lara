# Prompt para o agent do site (Next.js) — Ingressos: "mesa reservada"

> Sistema externo: **NextJS** (site de locação/reservas, o mesmo das Reservas e dos Torneios).
> Origem: O Lara, 04/12/2026. É a **atualização v13** do contrato em
> `docs/funcionalidades/ingressos-site-prompt.md` (o texto abaixo é o mesmo da seção v13).
> Se ainda não fez a v12 ([ingressos-mesa-bloqueio-prompt.md](ingressos-mesa-bloqueio-prompt.md)), faça-a antes.

---

O site deixa de usar a palavra "cativa": **em todo o site, o nome é "mesa reservada"**. O
Lara também passou a guardar mesas para quem **não é sócio** (só pelo nome). Para o site,
essas mesas são iguais às outras reservadas: aparecem reservadas e **não são vendidas pelo
site**, porque a pessoa compra no balcão do clube.

**Nenhuma rota, campo ou `reason` novo.** Os nomes dos campos (`captive`, `captive_mine`,
`captive_release_at`, `seat_captive`) continuam os mesmos; muda só o texto que a pessoa lê.

## 1. Trocar o texto: "mesa cativa" → "mesa reservada"

Em todo lugar onde a v8 mandou escrever "cativa", troque:

| Onde | Antes (v8) | Agora |
|---|---|---|
| Lugar com `status: "captive"` no mapa | "Mesa cativa — reservada para um sócio" | **"Mesa reservada"** (com a dica "libera em {data}" quando `captive_release_at` vier e ainda não tiver passado). Continua sem clique. |
| Mesa do sócio logado (`captive_mine: true`) | "Sua mesa cativa — garanta até {data}" | **"Sua mesa reservada — garanta até {data}"** |
| Recusa `seat_captive` | marcar o lugar como "mesa cativa" | marcar como **"mesa reservada"** |

Não diga "reservada para um sócio": agora ela pode ser de alguém que não é sócio. Confira
também legendas, tooltips, textos de ajuda e mensagens de erro próprias do site.

A mensagem do `seat_captive` que o Lara manda já vem sem "cativa": "O lugar M12 é uma mesa
reservada até 20/12/2026. Escolha outro no mapa." (sem a data quando não há prazo). Antes
ela dizia "mesa cativa, reservada para outro sócio".

## 2. O que não muda

- O mapa, a rota do sócio (`/member`), o `seat_captive` (422, `context.seat_id`,
  `context.released_at`), o pedido, o pagamento, o cupom e "meus ingressos".
- A mesa reservada para um não sócio vem `status: "captive"`, `captive: true`,
  `captive_mine: false` para todo mundo, inclusive para sócio logado. O site não a vende.
- Depois da liberação (`captive_release_at`), a mesa reservada não comprada vem `free` para
  todos, como antes.
- O site não marca nem tira mesas reservadas: isso é feito no Lara.

## Como testar (homologação)

Rode `php artisan ingressos:dados-teste` e abra o Réveillon (mapa Mesas). V3 e V4 estão
reservadas para matrículas e V5 para um não sócio.

1. Visitante: V3, V4 e V5 aparecem como "Mesa reservada", sem clique.
2. Force, por fora do site, um `guest-orders` com a V5: 422 `seat_captive`, com a mensagem
   sem a palavra "cativa".
3. Procure "cativa" no código e nos textos do site: não deve sobrar nenhum texto visível.
