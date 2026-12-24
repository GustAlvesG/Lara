# Ingressos

> Módulo novo, feito em 27/10/2026 (fases F1 a F8). Este documento registra as decisões e o
> funcionamento; o passo a passo para quem opera está no [guia](../guias/ingressos.md), o
> contrato para o site no [prompt do Next.js](ingressos-site-prompt.md) e a mudança da
> guarita no [prompt da portaria](../ingressos-prompt-portaria.md).

## O que é

Venda de **ingressos de eventos** do clube (bailes, shows, festas) em **lotes**. O Lara é o
backend com todas as regras e configurações; a venda acontece no **site de locação** (o
mesmo Next.js das reservas e dos torneios), com pagamento pela **eRede**. O Lara também
emite ingressos pagos por fora e cortesias, e faz o check-in.

```
Evento ─┬─ Tipo de ingresso (Pista, Mesa, Infantil…)
        │      └─ Lotes: quantidade + janela de datas + preço sócio + preço não sócio
        ├─ Cupons de desconto (porcentagem ou valor fixo por ingresso)
        └─ Pedidos ─┬─ Ingressos (um por pessoa, nominal: nome + CPF, código + QR)
                    └─ Pagamento (eRede, baixa manual ou nenhum: cortesia/grátis)
```

## Para quem

- **Sócio** (site, login do sócio — titular ou dependente): compra para **as pessoas do título
  dele** (ele, o titular e os dependentes), um ingresso para cada, com preço de sócio.
- **Não sócio** (site, **sem conta**): compra para uma ou mais pessoas, com preço de não
  sócio; acessa o pedido pelo link que recebe por e-mail.
- **Equipe do clube** (painel do Lara): cadastra evento, tipos, lotes e cupons; acompanha os
  pedidos; **emite ingressos pagos por fora** e **cortesias**; dá baixa manual; troca
  titular; cancela com estorno; vê o financeiro.
- **Portaria**: faz o check-in na tela do Lara ou no **Monitor de Acesso** dos terceirizados.

## Regras decididas (27/10/2026)

| # | Decisão |
|---|---|
| 1 | **Lote por tipo**: cada tipo de ingresso tem os seus lotes; cada lote tem quantidade, janela de datas, **preço sócio** e **preço não sócio**. |
| 2 | **O sócio compra para todos do título dele** (mudado em 27/10/2026; antes era só para ele): qualquer pessoa do título — titular ou dependente — compra, no login dela, para qualquer pessoa do mesmo título, pelo preço de sócio. Ninguém de fora do título entra no pedido de sócio. |
| 3 | **Não sócio compra sem conta** (CPF, nome, e-mail, telefone); o pedido é acessado pelo token do link. |
| 4 | **Ingresso nominal**: nome e CPF de quem entra — salvo a **cortesia do não sócio** emitida no Lara (decisão 17), que pode sair sem CPF. |
| 5 | **Sem meia-entrada** por enquanto (ver *Para implementação futura*). |
| 6 | **Check-in pelo Lara e pelo Monitor de Acesso** dos terceirizados. |
| 7 | **O Lara não confere o tid na eRede**: confia no que o site envia, como nos torneios. |
| 8 | **Cupom de desconto** que abate valor fixo ou porcentagem do ingresso. |
| 9 | **Emissão pelo Lara com pagamento por fora** (baixa manual no ato). |
| 10 | **Cortesia** com valor zerado. |
| 11 | **Evento de vários dias** (27/10/2026): ingresso **diário** ou **passaporte** para todos os dias. Nem todo evento de vários dias tem passaporte, mas tem de ser possível. |
| 12 | **Lugar marcado** (28/10/2026): mesas, bistrôs e camarotes escolhidos **num mapa**, sem venda dupla, no site e no Lara. A mesa é **só a mesa** (cada pessoa compra a entrada à parte); **lugar por dia**; mapas por evento e por tipo (mesas, bistrôs, camarotes) com **áreas de orientação** desenhadas (palco, piscina, banheiros); preço diferente no mesmo mapa por **categoria**; a compra da mesa **não exige** ter entrada. |
| 13 | **Ingresso físico** (28/10/2026) na impressora térmica USB de **80 mm**, pelo navegador (driver do Windows), sem programa instalado. |
| 14 | **Rastreio** (28/10/2026): quem emitiu, cobrou, trocou, cancelou e imprimiu cada pedido. "Pela web" = a venda no Lara, pela equipe; a do site aparece como "Site". |
| 15 | **Mesa cativa** (28/10/2026): o lugar guardado para uma **matrícula**; só um sócio desse título compra; **liberada para a venda geral N dias antes** do evento (N **por evento**); vale para **todos os dias**; copiar o mapa **leva as cativas junto, com aviso**; dá para tirar a cativa pela tela. **Desde 04/12/2026 também de não sócio, só pelo nome** (não temos o CPF dessas pessoas): o site não vende, o balcão vende com confirmação. **No site o nome é "mesa reservada"**: a palavra "cativa" não aparece lá. **Desde 04/12/2026 (F24) o Lara vende qualquer cativa** (de sócio também) no balcão e na emissão, com confirmação; só o site recusa. |
| 16 | **Relatório de caixa** (28/10/2026): as vendas do balcão por dia, por pessoa e por forma de pagamento, para o fechamento do financeiro. **Só o relatório** (sem "fechar caixa"). Cada funcionário vê **o próprio**; o financeiro vê **o de todos**. |
| 17 | **Cortesia sem CPF e em quantidade** (28/10/2026): a cortesia não precisa de CPF e sai em grande quantidade de uma vez ("Emitir 30 cortesias"); sem CPF, o PDF é baixado ou o ingresso vai para a térmica. |
| 18 | **Sessões** (23/11/2026, depois da Clínica de Tênis de 20–21/11): evento com vários horários no mesmo dia. Cada horário é um "dia" (`TicketEventDay`) com a mesma data; o Lara agrupa por data e põe o horário no rótulo. A mesma pessoa **pode** comprar mais de uma sessão do mesmo dia. |
| 19 | **A diária vende até o fim da sessão (do dia) dela** (23/11/2026): um ingresso da sessão de sexta 18h foi comprado pelo site no sábado 00h22. Site recusa `session_closed`; balcão avisa. Decidido **fim** (não início) da sessão. |
| 20 | **Código `YY-NNNNN`** (23/11/2026): as iniciais do evento (sem de/da/dos/e… e sem números) + 5 números (`CT-48291`). O `ING-XXXXXXXX` misturava letras e números e os porteiros não digitavam (só 1 de 17 ingressos teve entrada registrada). O antigo continua valendo. |
| 21 | **Dashboard do evento no Lara** (23/11/2026, Ingressos › evento › Dashboard): no modelo do dashboard de Ingressos do site, mas com **pagos e cortesias sempre separados**. |
| 22 | **Permissão "só vender"** (03/12/2026, `ingressos.vender`): a atendente vende no balcão (pagamento por fora), reimprime, baixa o PDF e reenvia o e-mail **só das vendas dela** e vê o próprio caixa. Não vê pedidos alheios, não cancela, não troca titular nem lugar, não dá baixa em pedido do site. Cancelar a própria venda errada também não: quem cancela é `ingressos.vendas`. |
| 23 | **Fechamento do dia da atendente na térmica** (03/12/2026): quantidade por evento, tipo e lote, formas de pagamento, valores, cupons, cortesias e cancelados, na impressora de 80 mm. |
| 24 | **QR permanente "de quem é esta mesa?"** (03/12/2026): **um QR só, para todos os eventos** (nada de reimprimir 60 QR a cada evento). Leu o QR → o site mostra os eventos **de hoje** → a pessoa escolhe o evento, o **tipo** (Mesa, Bistrô… os que o evento tiver) e digita o **número**. O Lara diz se o lugar está livre, reservado ou vendido e, vendido, para quem: **nome abreviado** ("Maria S.") e **final do código** ("CT-•••91"). Sem CPF nem nome inteiro: a tela é pública. |
| 25 | **Resumo financeiro do evento** (03/12/2026): site × balcão, quem recebeu no balcão, por dia, cortesias com o valor de face, pendentes; em tela e em **PDF** para arquivar. Sem e-mail automático (por ora). |
| 26 | **Venda simplificada** (03/12/2026): tela **Vender** do balcão (quantidade por tipo, o CPF decide se é sócio, total ao vivo, troco, impressão automática) e o **cálculo do total antes de pagar** para o site (`quote`). Na venda do balcão ao não sócio o **e-mail é opcional** (a térmica entrega); o CPF de cada titular continua obrigatório (ingresso nominal). |
| 27 | **Limites do cupom** (04/12/2026): **compras por conta** (`max_uses_per_account`; conta = CPF de quem compra; o cupom novo vem com **1** no formulário, vazio = sem limite; os cupons de antes ficaram sem limite) e **ingressos com desconto por compra** (`max_tickets_per_order`; só os primeiros ingressos do pedido a que o cupom se aplica levam o desconto, na ordem do pedido; os outros pagam o preço do lote, sem recusa). No site, conta que já usou → `coupon_account_limit`; no balcão, aviso. Prompt do site v11. |
| 28 | **Mesa vendida por fora e bloqueio de lugar** (04/12/2026). O primeiro evento começou a ser vendido antes de estar no Lara: a mesa vendida fora é guardada com **só o nome e se é sócio** (`ticket_seat_holds`) — sai da venda no site e no Lara e aparece com o nome na ocupação e no "De quem é esta mesa?", **sem gerar ingresso** (não entra no financeiro, nas cortesias nem no check-in; a entrada da pessoa é outro ingresso). E cada lugar pode ser **bloqueado**: **total** (ninguém vende), **online** (o site não vende; O Lara vende), **local** (O Lara não vende; o site vende), sempre ou **por período** (de/até, cada ponta opcional). Prompt do site v12. |

Decorrências fixadas na implementação:

- **Um ingresso ativo por CPF por dia** (pendente no prazo, válido ou usado): no evento sem
  dias, um no evento; no de vários dias, uma diária por dia **ou** o passaporte (que cruza com
  todos os dias). A mesma pessoa pode ter diárias de dias diferentes, até no mesmo pedido.
- **Pessoas do título** = titular e dependentes de título ativo no MultiClubes
  (`MemberProfileLookup::byTitle(matrícula de quem compra)`). O nome do ingresso é o do
  cadastro do clube. O site escolhe as pessoas pela `ref` de `GET /api/tickets/my-title`
  (CPF e matrícula cifrados, como nos convites dos torneios); sem `ref`, o ingresso é do
  próprio comprador. Pessoa de fora do título: `holder_not_in_title`. Se o MultiClubes estiver
  fora do ar, o título fica só com o comprador. `max_per_order` não vale para o sócio (o
  limite é o tamanho do título, um por CPF).
- **CPF de sócio ativo não entra em pedido de não sócio** (`holder_is_member`): o sócio compra
  com o login, pelo preço de sócio. Se o MultiClubes estiver fora do ar, a conferência é
  pulada (fica no log): o pior caso é um sócio pagar o preço mais caro.
- **Lote sem preço de não sócio** = só para sócios (`members_only`).
- Pedido de **valor zero** (lote grátis, cupom de 100%, cortesia) já nasce pago.

### Evento de vários dias: diária e passaporte

O evento de um dia (ou de uma noite que passa da meia-noite) não muda nada: não tem dias
cadastrados e o ingresso vale o evento. Para o evento de **vários dias**:

- A equipe cadastra os **dias** (`TicketEventDay`): nome opcional ("Sábado"; vazio = "Sáb
  13/02"), início e fim — o dia pode passar da meia-noite. O dia fica dentro do período do
  evento e não cruza com outro dia (fim de um = início do outro não cruza).
- **Sessões** (desde 23/11/2026): dois ou mais "dias" que **começam na mesma data** são
  sessões daquela data (`TicketEventDay::isSession()`). Nada muda no modelo — cada sessão tem
  as diárias, a lotação, o "um por CPF" e a entrada dela —, só a apresentação: o rótulo leva o
  horário (`label()` → "Sáb 21/11 · 09:00–10:30"; com nome, "Manhã (21/11 · 09:00–10:30)"),
  o painel agrupa por data ("Dias e sessões", `optgroup` no "Vale para"), e a API manda
  `date`, `date_label`, `time_label`, `is_session` e `closed` em cada dia, mais `dates`
  (`[{date, label, days: [ids]}]`) no evento. `isSession()` consulta os outros dias uma vez
  por instância (não use `chaperone()` na relação `days`: vira referência circular e estoura
  a memória no `toArray`).
- **Fim da venda da diária** (desde 23/11/2026): `TicketType::salesEndsAt()` = o fim do dia
  ou sessão; `sessionOver()` = já passou. No `create`, site recusa `session_closed` (409,
  `context.type_id`, `context.day_id`) e balcão avisa (`ConfirmationRequired`); no
  pagamento tardio (fora do prazo), entra nos problemas do `lockPayable` (site:
  `hold_expired`, o site estorna). O `TicketInventory::summary` devolve `session_closed` e
  tira o lote à venda; o JSON do tipo leva `session_closed` e `sales_ends_at`. O passaporte e
  o evento sem dias seguem o fim da venda do evento.
- Cada **tipo** de ingresso tem **"Vale para"**: um dia (a **diária** daquele dia) ou nenhum
  (o **passaporte**, todos os dias). O passaporte só existe se a equipe criar um tipo sem dia:
  o evento pode ter só diárias. Cada diária e o passaporte têm os próprios lotes e preços
  (ex.: "Pista" no sábado, "Pista" no domingo e "Passaporte"). `TicketType::validity()`:
  `event` (evento sem dias), `day`, `passport`.
- O dia de um tipo **não muda depois de vendido** (mudaria quando vale o que já foi pago):
  crie outro tipo. Dia com diária não é apagado; o evento não encolhe deixando um dia de fora.
- **Lotação por dia**: com `capacity`, cada dia comporta `capacity` pessoas, contando as
  diárias dele **e** os passaportes. O passaporte só cabe se couber em todos os dias.
- **Um por CPF por dia** (acima). Diária de sábado + diária de domingo para a mesma pessoa
  pode; diária + passaporte, não.
- **Entrada**: a diária entra uma vez, no dia dela; o passaporte entra **uma vez em cada dia**.
  A janela de cada dia abre `TICKETS_CHECKIN_HOURS_BEFORE` antes do início do dia e fecha no fim
  dele.

### Lugar marcado: mesas, bistrôs, camarotes (desde 28/10/2026)

Alguns tipos são de **lugar marcado**: quem compra escolhe no mapa a mesa, o bistrô ou o
camarote exato.

- **Mapa** (`TicketMap`, tela **Mapas** do evento): uma área de desenho de `width × height`
  unidades, com imagem de fundo opcional (a planta do salão), os **lugares** (`TicketSeat`:
  rótulo, categoria, forma redonda/quadrada/retangular, posição, tamanho, quantas pessoas
  cabem, ativo) e as **áreas de orientação** (palco, pista, piscina, bar, banheiros — só
  desenho, não clicáveis nem vendidas). Um evento pode ter vários mapas (Mesas, Bistrôs,
  Camarotes). Dá para **copiar** o mapa de outro evento (lugares, áreas, tamanho e fundo).
- **Tipo de lugar marcado**: o tipo que aponta para um mapa (`ticket_map_id`) vende os
  lugares dele — todos, ou só os da **categoria** (`seat_category`). Assim o mesmo mapa tem
  preços diferentes: "Mesa Vip" vende a categoria Vip, "Mesa" a Comum. Os preços e a
  quantidade continuam nos lotes do tipo; o tipo esgota quando acabam os lugares livres no
  dia **ou** o lote.
- **A mesa é só a mesa**: o ingresso do lugar não é entrada. Fica **fora** do "um por CPF por
  dia", da **lotação** do evento e da **portaria** (lido pelo código, aparece negado
  `ticket_seat_only`; na busca por CPF nem aparece). O titular do ingresso é o **responsável**
  pelo lugar e pode ter a entrada dele no mesmo pedido. A compra da mesa não exige entrada.
- **Lugar por dia**: no evento de vários dias, o tipo de lugar é sempre diária (não há
  passaporte de mesa); "Mesa Sábado" e "Mesa Domingo" usam o mesmo mapa e a mesma Mesa 12 é
  vendida uma vez em cada dia.
- Dois tipos não vendem o mesmo lugar no mesmo dia (mesmo mapa e categorias que se cruzam;
  categoria vazia cruza com todas): o cadastro recusa. O mapa e a categoria do tipo **não
  mudam depois de vendido**.
- **Limite por pedido**: `max_per_order` vale separado para entradas e para lugares; nos
  lugares, também para o sócio (que não tem aqui o limite natural do título).
- **Sem venda dupla** — duas proteções:
  1. a trava da linha do evento (`lockForUpdate`), a mesma do estoque;
  2. o **índice único** `(ticket_seat_id, day_key)` de `ticket_seat_claims` (`day_key` = dia
     da diária, 0 no evento sem dias). `TicketSeatService::claim()` grava a linha; se ela já é
     de outro ingresso que ainda ocupa, recusa `seat_taken`.
- **Ocupa o lugar** quem ocupa estoque (`Ticket::occupying`): pago, ou pendente no prazo. O
  pendente vencido solta o lugar na hora, mesmo antes de `ingressos:expirar-pedidos`: a linha
  morta é apagada quando outra pessoa pede o lugar. Desistência, expiração e cancelamento
  apagam a linha na hora (`release`).
- **Pagamento tardio**: o `lockPayable` prende o lugar de novo; se outra pessoa já o pegou,
  recusa `hold_expired` (com `context.seat_ids`) — **sempre**, também na baixa manual
  confirmada: nem o balcão vende o mesmo lugar duas vezes.
- No balcão (Emitir), lugar ocupado **recusa** (não é aviso); lugar desativado é aviso.
- **Trocar lugar** (tela do pedido, `ingressos.vendas`): outro lugar livre do mesmo tipo, no
  mesmo dia; tipo, lote, valor e código não mudam. A troca não guarda o lugar anterior.
- **Desenho**: lugar que já teve ingresso fica com cadeado — não é apagado e não muda de
  rótulo nem de categoria (o rótulo está nos ingressos e no PDF); desative. Mapa usado por
  tipo, ou com lugar que teve ingresso, não é apagado.
- O site recarrega o mapa a cada `refresh_after` (15 s) enquanto a pessoa escolhe; a
  garantia é a do pedido (`seat_taken`), não a tela. Não há pré-reserva ao clicar: o lugar só
  fica preso quando o pedido é criado (o mesmo prazo de 10 min do estoque).

### Mesa cativa (`TicketCaptiveService`, desde 28/10/2026)

- **O que é**: um lugar do mapa guardado para uma **matrícula** (`ticket_seats.captive_title`,
  com o nome do titular em `captive_name`, do MultiClubes). Até a liberação, só um **sócio
  desse título** compra o lugar — qualquer pessoa do título, no login dela, como na decisão 2.
  Vale para **todos os dias** do evento.
- **Liberação por evento**: `ticket_events.captive_release_days` = N. As cativas viram lugar
  comum à **0h do dia, N dias antes de `starts_at`** (`TicketEvent::captiveReleaseAt()`).
  Nulo = não liberam sozinhas (só tirando a cativa). Calculado na hora, sem rotina agendada:
  `TicketSeat::captiveFor($event)` devolve a matrícula enquanto vale, `null` depois.
- **Venda**: no **site**, `pickSeat` recusa (`seat_captive`, 422, `context.seat_id`,
  `context.released_at`) quem não é da matrícula; não sócio nunca compra cativa pelo site
  antes da liberação. No **Lara** (balcão e emissão), desde 04/12/2026 (F24), qualquer cativa
  se escolhe: quem compra não sendo o dono, vira **aviso** ("mesa cativa de matrícula 1001
  (Ana Souza) e quem compra não é desse título: confirme a venda para outra pessoa") e quem
  vende confirma ("Vender mesmo assim"). Na tela Mesas cativas a cativa fica "Vendida a outra
  pessoa". A troca de lugar continua recusando a cativa de outra matrícula (não tem
  confirmação). A matrícula compara sem zeros à esquerda (`TicketSeat::sameTitle`).
- **No mapa**: a situação `captive` aparece para todo mundo, menos para quem é da matrícula
  (`GET /api/tickets/events/{id}/maps/{mapId}/member`, com o JWT), que a vê `free` com
  `captive_mine: true`. O painel mostra a matrícula e o nome; no balcão a equipe pode
  escolher a cativa — o servidor confere a matrícula de quem compra.
- **Tela "Mesas cativas"** (por mapa, `ingressos.gerenciar`): o prazo de liberação do evento,
  guardar um lugar para uma matrícula (o MultiClubes confere e traz o nome; fora do ar, fica
  o nome digitado), a lista com a situação (comprada pela matrícula, aguardando, liberada,
  vendida a outra pessoa) e **Tirar cativa** (uma ou todas).
- **Cópia do mapa**: as cativas vêm junto; a tela avisa quantas vieram, para conferir.
- O ★ no editor marca a cativa.
- **Cativa de não sócio (desde 04/12/2026)**: só o nome, em `captive_name`, **sem matrícula**
  (`captive_title` nulo). Não há CPF dessas pessoas, então o Lara não reconhece o dono
  sozinho:
  - **site**: nunca vende (`status: captive` para todos, inclusive para sócio logado;
    pedido recusa `seat_captive`);
  - **balcão**: vira **aviso** ("mesa cativa de não sócio José Lima: confirme que quem compra
    é essa pessoa"); quem vende confirma ("Confirmar mesmo assim") e a venda sai. Desde a F24
    a cativa de sócio também (aviso próprio, acima);
  - **troca de lugar** (no Lara): permitida para a cativa de não sócio.
  - Na lista da tela, "Comprada pelo dono" = vendida no balcão (`created_by` preenchido)
    antes da liberação; depois disso, "Vendida a outra pessoa".
  - Sem migration: cativa de não sócio = `captive_name` preenchido e `captive_title` nulo.
    Regra única: `TicketSeat::isCaptive()`, `isGuestCaptive()`, `captiveHeld($event)`,
    `captiveBelongsTo($title)` e o escopo `captive()`; `captiveFor()` continua devolvendo só a
    matrícula.
- **No site, "mesa reservada"**: nenhuma mensagem do canal site diz "cativa". O `seat_captive`
  no site diz "O lugar M12 é uma mesa reservada até 20/12/2026. Escolha outro no mapa." (sem
  dizer de quem é).
- No Lara (painel, balcão, editor) a cativa aparece com o dono: "matrícula 1001 (Ana)" ou
  "não sócio José Lima" (`TicketSeat::captiveOwnerLabel()`). O JSON do mapa do Lara (painel e
  balcão, `site: false`) leva `captive_title`, `captive_name` e `captive_owner`; o do site não.
- **Venda local da cativa (04/12/2026, F25)**, em Vender, Emitir e Vendidas por fora:
  - **aviso no clique**: no mapa de escolha (`TicketSeatMap.viewer`, modo `pick`), clicar numa
    cativa abre "M1 é mesa cativa de … Escolher esta mesa?", salvo se quem compra é o dono
    (`opts.isCaptiveOwner`: sócio pela matrícula; não sócio pelo nome igual). O aviso do
    servidor na venda continua;
  - **cativas de quem compra**: `TicketCaptiveService::forSale($event)` lista as cativas ainda
    guardadas, com os tipos que vendem cada lugar e se ainda está à venda (vazia depois da
    liberação). Vender e Emitir mostram as do comprador (sócio pela matrícula, não sócio pelo
    nome; `TicketSeatMap.captives.ownedBy`) com **Pôr na venda** / **Pôr no pedido**. Em
    Emitir, o sócio precisa da matrícula preenchida;
  - **Vendidas por fora**: a sugestão dos lugares diz "cativa de …", o nome digitado mostra as
    cativas com esse nome (**Usar esta mesa**) e guardar uma cativa pede a confirmação
    "Guardar mesmo sendo mesa cativa" (`confirm_captive`; sem ela, erro com o dono).

### Ordem das mesas fora do desenho (desde 04/12/2026)

Fora do mapa, as mesas aparecem em **ordem natural**: M1, M2, M3… M10 (não M1, M10, M2), sem
diferença de maiúscula. Regra única: `TicketSeat::compareLabels()` / `TicketSeat::sortByLabel()`
(`strnatcasecmp`); **não use `orderBy('label')`** do banco. Usam essa ordem: a escolha de lugar
e a lista de Mesas cativas, a lista e as sugestões de Vendidas por fora (por mesa, depois o
dia), a listagem de nomes (no tipo com lugar, pela mesa; na entrada, pelo nome), os ingressos
na tela do pedido (entradas primeiro, depois as mesas), os lugares escolhidos na tela Vender,
as mensagens que listam lugares e o `seats` do JSON do mapa (painel e site; o desenho usa
x/y, então nada muda nele). Só o mapa segue o desenho. No JavaScript, a mesma ordem é
`localeCompare(…, 'pt-BR', { numeric: true, sensitivity: 'base' })`.

### Mesa vendida por fora e bloqueio de lugar (desde 04/12/2026)

**Vendida por fora** (`TicketSeatHold`, `TicketSeatHoldService`): a mesa vendida antes de o
evento estar no Lara, ou por outro canal, de que só se sabe o **nome** e **se é sócio**.

- Tela **Vendidas por fora** (por mapa, `ingressos.vendas`; atalhos em Mapas e na Ocupação):
  lugares por rótulo separados por vírgula ("M12, M13", ou só o número quando um lugar só tem
  aquele número), nome, sócio/não sócio, observação e, no evento de vários dias, o **dia** ou
  **todos os dias**. Lista com quem guardou e quando; **Tirar** devolve o lugar à venda.
- Grava com o evento travado (`lockForUpdate`) e o índice único `(ticket_seat_id, day_key)`.
  Recusa lugar que já tem ingresso que ocupa (`Ticket::occupying`) e o já guardado; desde
  04/12/2026, também o desativado e o bloqueado no Lara (`blockedFor(site: false)`: total ou
  só local; o bloqueado só no site pode). A lista de sugestões da tela mostra só os lugares
  que ainda podem ser guardados no dia escolhido (`TicketSeatHoldService::availableLabels`,
  por `day_key` e, no evento de vários dias, `all` = livres em todos os dias).
- **Ocupa como um ingresso**: `TicketInventory::seatHolds()` entra no `seats_free`; o mapa
  (`TicketSeatService::layout`) mostra `sold`; `pickSeat` recusa — o site recebe o
  `seat_taken` de sempre, O Lara recebe o nome ("vendido por fora para João Silva (sócio)");
  `claim()` recusa também (troca de lugar, pagamento tardio). No painel, o JSON do mapa traz
  `external` (`name`, `member`, `note`); o do site, não.
- "De quem é esta mesa?": `sold` com `owner.name` abreviado e `code_hint`/`sold_on` **nulos**
  (não há ingresso).
- **Não é ingresso**: sem código, sem QR, fora do financeiro, do dashboard, da listagem e do
  check-in. O lugar guardado não é apagado no desenho nem o mapa é apagado (tire a reserva
  antes). A cópia do mapa **não** leva as reservas (são do evento).

**Bloqueio do lugar** (`ticket_seats.block_mode`, `block_from`, `block_until`): no painel do
lugar, no desenho do mapa (campo **Bloqueio**, ⛔ no editor).

| Modo | Site | O Lara (Vender, Emitir, troca de lugar) |
|---|---|---|
| `total` | não vende | não vende |
| `online` | não vende | vende |
| `local` | vende | não vende |

- **Período** opcional (de/até, cada ponta opcional; fim antes do início é recusado). Fora do
  período o lugar é comum. Calculado na hora (`TicketSeat::blockedFor($site)`), sem rotina.
- No canal bloqueado o mapa mostra `unavailable` e `pickSeat` recusa `seat_not_found` (422) —
  no site "não está à venda"; no Lara, com o bloqueio e onde tirá-lo. É recusa, não aviso: para
  vender, tira-se o bloqueio. Quem já comprou continua com o lugar.
- O bloqueio **total** tira o lugar do `seats_free`; o de um canal só, não (o outro ainda vende).
- O JSON do mapa no Lara traz `block` (o texto, só enquanto vale); o do site não diz por quê.
- Cópia do mapa: o bloqueio **sem período** vem junto; o com período, não (as datas eram do
  outro evento).

### Lote vigente

O site vende, para cada tipo, o lote de **menor ordem** (`sequence`) que está **ativo**,
**dentro da janela** (datas do lote; vazias = a janela do evento) e **com sobra**. O lote
fecha pela data ou quando esgota, o que vier primeiro, e o seguinte abre na hora — se a
janela dele já começou. Se não, o tipo aparece sem lote à venda e com `next_lot` (o próximo
que vai abrir pela data).

**Lote sem limite** (`quantity` vazio, desde 28/10/2026): não esgota; fecha pela data ou
pelo **Virar lote agora**. A lotação do evento continua valendo.

**Virar lote agora** (`TicketSetupService::turnLots`, botão na tela do evento, permissão
`ingressos.gerenciar`): em cada tipo ativo com lote à venda, o lote vigente ganha `ends_at` =
agora e abre o seguinte — o primeiro de ordem maior que está ativo, não acabou e tem sobra; se
ele só abriria mais tarde, o `starts_at` vem para agora. Tipo no último lote continua nele;
sem nenhum tipo para virar, recusa. Sempre pede confirmação, listando o que vira e os preços
novos. Pedidos pendentes não mudam (o ingresso guarda o lote em que coube).

Um pedido com vários ingressos do mesmo tipo pode **atravessar a virada**: cada ingresso
leva o lote e o preço em que coube (ex.: último do 1º lote a R$ 80 + um do 2º lote a R$ 100).

### Estoque e reserva temporária

Ocupa lugar o ingresso **pago** (válido ou usado) e o **pendente de pedido dentro do prazo**
(`Ticket::occupying`). O pedido nasce `pending_payment` com `hold_until` = agora +
`TICKETS_HOLD_MINUTES` (padrão 10). Passado o prazo, o lugar volta à venda na hora (mesmo
antes do comando), e `ingressos:expirar-pedidos` (a cada minuto) grava `expired`.

Pagamento que chega **depois do prazo** ainda é aceito se o lote, a lotação, o "um por CPF"
e os usos do cupom ainda comportarem; se não, recusa `hold_expired` e **o site estorna** na
eRede.

A **lotação** (`capacity`) do evento soma todos os tipos; vazia = sem limite. No evento de
vários dias, vale **por dia** (diárias do dia + passaportes). A linha do
evento é travada (`lockForUpdate`) em pedido e pagamento: dois compradores não levam o
último lugar.

### Preço

Sempre do lote vigente, calculado **no servidor**; o que o site manda não vale. Fica
congelado no ingresso: `list_price` (preço do lote), `discount_amount` (cupom) e `amount`
(o cobrado), com `price_kind` (`member`/`non_member`). Mudar o preço do lote vale só para as
próximas vendas.

### Cupom de desconto (`TicketCoupon`)

- Do evento, com **código** único no evento (guardado em maiúsculas, sem espaços; letras,
  números, hífen e sublinhado).
- **Porcentagem** (`percent`, até 100) do preço do lote, ou **valor fixo** (`fixed`) em
  reais — abatido de **cada ingresso** a que se aplica, nunca abaixo de zero.
- Vale para os **tipos** escolhidos (nenhum = todos) e para um **público**: sócios e não
  sócios, só sócios ou só não sócios.
- **Prazo** opcional (início e fim) e **limite de usos** opcional, contado em **ingressos com
  desconto** que ocupam lugar (pagos ou pendentes no prazo). Pendente vencido devolve o uso.
- **Compras por conta** (`max_uses_per_account`, desde 04/12/2026): quantos pedidos a mesma
  conta — o **CPF de quem compra** (`buyer_cpf`) — faz com o cupom. Conta como uso o pedido
  com ao menos um ingresso com desconto que ocupa lugar; pendente vencido devolve. O cupom
  novo nasce com 1 pelo formulário; vazio = sem limite. Comprador sem CPF (cortesia anônima)
  não é contado. O pagamento tardio reconfere (`lockPayable`).
- **Ingressos com desconto por compra** (`max_tickets_per_order`, desde 04/12/2026): só os N
  primeiros ingressos do pedido a que o cupom se aplica levam o desconto (na ordem do pedido);
  os outros pagam o preço do lote. Ex.: 50% com limite 1 e dois ingressos = um pela metade e
  um inteiro. Não é recusa. O `max_uses` conta só os que levaram o desconto.
- No site, cupom inexistente, desativado ou fora do prazo → `coupon_invalid`; que não vale
  para nenhum ingresso do pedido → `coupon_not_applicable`; sem uso que cubra o pedido →
  `coupon_exhausted` (`context.remaining`); conta que já usou o tanto permitido →
  `coupon_account_limit` (409, `context.per_account`). No Lara, desativado, fora do prazo, sem
  uso ou já usado pela conta viram aviso; inexistente e "não se aplica" recusam.
- O pedido guarda `ticket_coupon_id`, `coupon_code` (cópia) e `discount_total`.
- Cupom usado em pedido não é apagado: é desativado.

### Emissão pelo Lara (`TicketOrderService::issueAtCounter`)

Tela **Emitir ingressos** (a partir dos Pedidos do evento). Dois modos, numa transação só e
com um e-mail no fim:

| Modo | Permissão | O que acontece |
|---|---|---|
| **Pagamento recebido por fora** (`external`) | `ingressos.vendas` + `ingressos.pagamentos.baixa-manual` | Cria o pedido pelo preço do lote vigente (com cupom, se houver) e dá a **baixa manual** na hora: forma (dinheiro, Pix, cartão na maquininha, transferência, outro), data e observação. |
| **Cortesia** (`courtesy`) | `ingressos.vendas` + `ingressos.cortesias` | Ingressos a **valor zero**, já pagos, **sem** pagamento gravado e sem cupom. `ticket_orders.courtesy` = true; `list_price` guarda o valor de face para o financeiro. |

Quem compra: **sócio** pelo CPF (dados e e-mail do MultiClubes; com o CPF em mais de um
título, pede a matrícula), com um ingresso para cada pessoa do título informada pelo CPF (o
nome vem do cadastro; CPF vazio = o próprio sócio), ou **não sócio** (nome, CPF, e-mail,
telefone e um titular por ingresso). O pedido sai com `origin = secretaria` e quem emitiu
(`created_by`).

**Cortesia sem CPF e em quantidade** (desde 28/10/2026). Na cortesia para **não sócio**:

- o CPF de quem recebe é opcional (pode ser "Patrocinador X") e cada ingresso pode sair sem
  CPF; nome vazio vira **"Cortesia"** (`TicketOrderService::ANONYMOUS_NAME`);
- formato **"Em quantidade"** (`courtesy_format=batch`): N ingressos de um tipo de **entrada**
  de uma vez (até `MAX_COURTESY_BATCH` = 500; `batchItems`), sem nome nem CPF (ou com um nome
  para todos). Mesa não sai em quantidade (cada lugar se escolhe no mapa). O limite por pedido
  (`max_per_order`) não vale para a cortesia de não sócio; estoque e lotação continuam;
- o ingresso sem CPF fica fora do "um por CPF", não aparece na busca por CPF do check-in nem
  da portaria e **entra pelo código** (QR), uma vez;
- sem e-mail, nada é enviado: **PDF** para baixar ou **Imprimir (térmica)** no pedido;
- `tickets.holder_cpf` e `ticket_orders.buyer_cpf` aceitam nulo **só** por isso: venda (pelo
  site ou paga no balcão) continua exigindo CPF (`invalid_holder`).

### Histórico do pedido (`TicketOrderLog`, desde 28/10/2026)

`ticket_order_logs` guarda **quem, quando e o quê** de cada pedido: criado (no site ou no
Lara, cortesia, quantos, total), pago pela eRede, baixa manual (forma, valor, observação),
titular trocado (de → para, CPF mascarado), lugar trocado (de → para), ingresso cancelado
(titular, valor, estorno, motivo), estorno, desistência, expiração, e-mail reenviado e
ingresso impresso (via). Usuário nulo = o site ou a rotina de expirar. A tela do pedido
mostra o **Histórico**; a lista de pedidos filtra por **Vendido por** (quem emitiu ou recebeu
a baixa; "Site"); o CSV do financeiro tem as colunas **Vendido por** e **Recebido por**.
Pedidos de antes de 28/10/2026 não têm histórico (o `created_by`/`recorded_by` deles continua
valendo).

### Ingresso físico na impressora térmica (`TicketPrintService`, desde 28/10/2026)

Botão **Imprimir (térmica)** no pedido pago (todos os válidos) e **Imprimir só este** por
ingresso. É um POST que abre numa aba nova a página de 80 mm
(`tickets/print/thermal.blade.php`): preto no branco, 72 mm de largura útil, **um ingresso
por página** (o driver corta no fim de cada página), com evento, data, tipo, lugar (mesa:
"LUGAR — NÃO É ENTRADA"), nome, CPF (se houver), o QR e o código (`CT-48291`; o mesmo do PDF: o
check-in não muda). A janela de impressão abre sozinha e a aba fecha depois.

Cada impressão conta a via (`tickets.print_count`, `printed_at`): da segunda em diante sai
**"2ª VIA"**, e toda impressão vai para o histórico. Só ingresso válido de pedido pago.

**No computador da impressora** (uma vez): instalar o driver da térmica, deixá-la como
**impressora padrão**, papel **80 mm** (rolo) com margem zero e "cortar no fim da página"
(ou do documento) nas preferências do driver. Para imprimir **sem a janela de impressão**,
abrir o Lara por um atalho do Chrome com `--kiosk-printing` (ex.:
`chrome.exe --kiosk-printing https://…/ingressos`): a impressão vai direto para a padrão.
No Chrome normal, na janela: destino = a térmica, margens = nenhuma, sem cabeçalho e rodapé.

### No Lara, só aviso

Como nos torneios, o balcão do Lara não recusa: avisa e pede **Confirmar mesmo assim**
(`ConfirmationRequired`).

| Regra | Site | Lara |
|---|---|---|
| Evento em rascunho/cancelado | `event_not_found` | aviso |
| Fora da janela de vendas | `sales_closed` | aviso |
| Diária de sessão (ou dia) que já terminou | `session_closed` | aviso |
| Acima de `max_per_order` | `limit_per_order` | aviso |
| Sem lote à venda | `sold_out` | aviso; entra no último lote ativo, além da quantidade |
| Lotação | `capacity_full` | aviso |
| CPF de sócio em pedido de não sócio | `holder_is_member` | aviso |
| Cupom desativado, fora do prazo ou sem uso | `coupon_*` | aviso |
| CPF já com ingresso no evento (no mesmo dia, ou passaporte) | `already_has_ticket` | **recusa** |
| Pessoa de fora do título no pedido de sócio | `holder_not_in_title` | aviso (preço de sócio para alguém de fora) |
| Baixa manual de pedido vencido sem estoque | — | aviso |
| Troca de titular de ingresso de sócio, ou para CPF de sócio em pedido de não sócio | — | aviso |
| Check-in fora da janela de entrada | — | aviso (o monitor nega) |
| Quantidade do lote abaixo do ocupado | — | aviso (nada é cancelado; o lote só esgota) |
| Mudar preço de lote com venda | — | aviso |
| Situação fora do caminho normal, cancelar com venda, voltar a rascunho com venda | — | aviso |

Recusa de verdade no painel: **apagar tipo, lote ou cupom já usado** (desative) e
**publicar evento sem tipo ativo com lote ativo**.

### Cancelamento e estorno

- Pelo site, só **desistência de pedido pendente** (`withdrawn`). Pago: `paid_contact_organizer`.
- A equipe cancela os **ingressos marcados** do pedido (ou todos os válidos) —
  `cancelTickets` — com ou sem estorno pela eRede. O estorno é **um só**, pela soma dos
  cancelados (`RedeItauService::refund`), **antes** de gravar: se a eRede recusar, nada muda.
  O valor se divide pelos ingressos na proporção de cada um (`tickets.refunded_amount`); o
  pagamento acumula em `ticket_payments.refunded_amount`. Baixa manual não tem estorno pelo
  Lara.
- Sem ingresso válido ou usado no pedido, o pedido vira `cancelled`.
- Ingresso **usado** não é cancelado.
- Cancelar o evento **não estorna sozinho** (o Lara avisa).

### Troca de titular

Ingresso válido ou pendente pode passar para outra pessoa (nome e CPF), mantendo tipo, lote,
preço e **código**. O "um por CPF por dia" vale para o novo titular. Num pedido de sócio,
passar para alguém de fora do título é aviso; CPF de sócio num pedido de não sócio, também.

### Check-in (`TicketCheckinService`)

- **Locais de acesso (24/12/2026)** — ver [locais-de-acesso.md](locais-de-acesso.md). O
  ingresso vale nos locais do **tipo**, senão nos do **evento** (nenhum = só o Clube). No
  **Clube** vale tudo o que está abaixo (uma entrada por dia, `ticket_checkins`, status
  `usado`). No **Parque Aquático** o ingresso válido entra, sai e volta dentro da janela: cada
  entrada é uma linha de `ticket_area_entries`, o status não muda e ter entrado (ou não) no
  Clube não conta. Ingresso que não vale no local: `ticket_area_not_allowed`. A tela de
  check-in tem o seletor **Local**; o Monitor manda o local da portaria. O site recebe `areas`
  nos tipos e nos ingressos.

- **Uma entrada por ingresso por dia**: cada entrada é uma linha de `ticket_checkins`
  (`day_key` = id do dia, 0 no evento sem dias) com índice único (ingresso, dia) — dois
  registros ao mesmo tempo não passam os dois. O ingresso vira `used` na primeira entrada;
  `checked_in_at`, `checked_in_by` (nulo no monitor) e `checkin_source` (`lara`/`monitor`)
  guardam a **última**. O ingresso do evento sem dias e a diária entram uma vez; o
  **passaporte**, uma vez em cada dia ("já entrou hoje" no segundo registro do mesmo dia).
- **Janela de entrada**: de `TICKETS_CHECKIN_HOURS_BEFORE` (padrão 3) horas antes do início
  até o fim — do evento, ou do dia (a diária no dia dela; o passaporte no dia que estiver
  aberto). Fora dela, o Lara pede confirmação (passaporte forçado fora de qualquer dia conta
  no dia mais próximo); o monitor nega (`ticket_outside_window`).
- Pelo **CPF**, quando a pessoa tem mais de um ingresso no evento (diárias), vem só o mais
  relevante: o que entra agora; senão o já usado; senão o fora da janela.
- Busca pelo **código** (o QR; `CT-48291`, aceita minúsculas, espaço, sem hífen, **só os 5
  números** — nos eventos com a entrada aberta, ou no evento escolhido na tela —, e o antigo
  `ING-…`) ou pelo **CPF**
  do titular.
- **Tela do Lara** (`/ingressos/checkin`, `ingressos.checkin`): escolhe o evento (os com a
  entrada aberta, mais os próximos); campo com foco para leitor de QR ou digitação; Enter
  registra, "Só consultar" não grava; contador "X de Y entraram" (no evento de vários dias,
  do dia aberto ou do próximo: diárias do dia + passaportes); botão **Ler QR** com a
  câmera onde o navegador tem `BarcodeDetector`. Código de outro evento: avisa e não registra.
- **Monitor de Acesso** (`CompanyService`): o ingresso entra na busca por **CPF** como mais
  uma linha (`type: ticket`, etiqueta "Ingresso", só eventos com a entrada aberta); o
  **código** (`CT-48291`, `ct48291`, `48291`, o antigo `ING-…`) também é alvo (`validate-access`,
  `register-access`); código que não acha nada grava `ticket_not_found` no histórico (desde
  23/11/2026); o botão usa
  `POST /api/company-access/register-ticket-access` (`ticket_id`). Registrar **faz o
  check-in**; a linha volta atualizada (negada se outro registro passou na frente). Tudo cai
  no histórico (`company_access_logs.ticket_id`, etiqueta "Ingresso").

| `reason` (monitor e histórico) | Texto |
|---|---|
| `ticket_access_granted` | Ingresso válido |
| `ticket_already_used` | Ingresso já utilizado |
| `ticket_not_valid` | Ingresso não está válido (pendente, cancelado ou expirado) |
| `ticket_outside_window` | Ingresso fora do horário de entrada do evento |
| `ticket_not_found` | Código de ingresso que não existe (gravado no histórico desde 23/11/2026) |

### Situações

```
Pedido:   pending_payment ──(eRede | baixa manual)──► paid ──(todos cancelados)──► cancelled
              ├──(prazo)──► expired ──(pagamento tardio com estoque)──► paid
              └──(desistência)──► withdrawn
          (valor zero: cortesia, lote grátis, cupom 100% → nasce paid)
Ingresso: pending ──► valid ──(check-in)──► used
              └──► expired          └──► cancelled
Evento:   draft ──► published ──► finished      (cancelled a partir de qualquer um)
```

Desde 12/11/2026: o site só vê o evento `published` (`TicketEvent::VISIBLE`); encerrado,
rascunho e cancelado dão 404 `event_not_found` na vitrine, no mapa, no cupom e no pedido
(os pedidos já feitos seguem em "meus ingressos"). No painel, a lista sem filtro mostra
`TicketEvent::MAIN_LIST` — publicados primeiro, depois rascunhos; encerrados e cancelados
saem pelo filtro de situação (`status=all` = todas).

## Modelagem

Migrations `2026_10_27_100000_create_ticket_tables` (as 7 tabelas),
`2026_10_27_110000_add_ticket_id_to_company_access_logs` e
`2026_10_27_120000_add_ticket_event_days` (dias, dia do tipo, entradas; copia para
`ticket_checkins` as entradas já gravadas no ingresso) e
`2026_10_28_100000_make_ticket_lot_quantity_nullable` (lote sem limite) e
`2026_10_28_110000_create_ticket_guest_access_codes` (códigos de "meus ingressos") e
`2026_10_28_120000_create_ticket_maps` (lugar marcado) e
`2026_10_28_140000_add_ticket_logs_print_captive` (histórico, vias impressas, mesa cativa,
CPF nulo na cortesia) e `2026_12_04_110000_add_account_and_order_limits_to_ticket_coupons`
(limites do cupom) e `2026_12_04_120000_add_ticket_seat_holds_and_blocks` (vendida por fora,
bloqueio do lugar), idempotentes, FKs com nome curto; models em `app/Models/Ticket/`.

| Tabela | Papel |
|---|---|
| `ticket_events` | `title`, `description`, `rules`, `image` (`ImageSource`), `venue`, `starts_at`/`ends_at`, `sales_starts_at`/`sales_ends_at`, `capacity` (nulo = sem limite), `max_per_order`, `status` (`draft`, `published`, `finished`, `cancelled`). SoftDeletes. |
| `ticket_event_days` | Dias do evento de vários dias: evento, `name` (opcional), `starts_at`/`ends_at`. |
| `ticket_types` | Evento, `ticket_event_day_id` (diária; nulo = passaporte no evento com dias, ou o ingresso do evento sem dias), `name`, `description`, `sort_order`, `active`. |
| `ticket_lots` | Tipo, `name`, `sequence`, `quantity` (nulo = sem limite), `starts_at`/`ends_at` (nulos = janela do evento), `price_member`, `price_non_member` (nulo = só sócios), `active`. |
| `ticket_coupons` | Evento, `code` (único no evento), `description`, `kind` (`percent`/`fixed`), `value`, `audience` (`all`/`member`/`non_member`), `ticket_type_ids` (JSON; nulo = todos), `max_uses`, `max_uses_per_account` e `max_tickets_per_order` (nulos = sem limite, desde 04/12/2026), `starts_at`/`ends_at`, `active`, `created_by`. |
| `ticket_orders` | Evento, `buyer_kind` (`member`/`guest`), `member_id`, cópia de CPF/nome/e-mail/telefone/matrícula de quem compra, `total`, `ticket_coupon_id`/`coupon_code`/`discount_total`, `status`, `hold_until`, `access_token` (cifrado, só não sócio), `origin` (`site`/`secretaria`), `courtesy`, `created_by`, carimbos de pago/expirado/desistência/cancelamento. |
| `ticket_payments` | Um por pedido: eRede (tid em `payment_integration_id`) ou baixa manual (`is_manual`, `recorded_by`, `manual_notes`, fora do fillable), estorno. |
| `tickets` | Pedido, evento, tipo, lote, `price_kind`, `list_price`, `discount_amount`, `amount`, `holder_name`, `holder_cpf` (só dígitos), `code` (único; `YY-NNNNN` desde 23/11/2026, antes `ING-XXXXXXXX`), `status`, check-in (`checked_in_at`, `checked_in_by`, `checkin_source`), `refunded_amount`, cancelamento. |
| `ticket_area_entries` | Cada entrada no Parque Aquático (entrada múltipla, desde 24/12/2026): ingresso, `access_area_id`, dia (`day_key`), `entered_at`, `entered_by`, `source`. |
| `ticket_checkins` | Cada entrada: ingresso, `ticket_event_day_id`, `day_key` (dia ou 0; único com o ingresso), `checked_in_at`, `checked_in_by`, `source`. |
| `ticket_guest_access_codes` | Código de "meus ingressos" do não sócio: `cpf`, `email` (minúsculo), `code_hash` (HMAC), `attempts`, `expires_at`, `used_at`, `ip`. |
| `ticket_maps` | Mapa de lugares do evento: `name`, `background` (`ImageSource`), `width`/`height` (unidades da área de desenho), `areas` (JSON: `label`, `shape` rect/ellipse, `x`, `y`, `w`, `h`, `color`), `sort_order`. |
| `ticket_seats` | Lugar do mapa: `label` (único no mapa), `category`, `shape` (circle/square/rect), `x`/`y` (centro), `w`/`h`, `places`, `active`. |
| `ticket_seat_claims` | O lugar preso a um ingresso num dia: `ticket_seat_id`, `ticket_id` (único), `day_key` (dia ou 0). Único `(ticket_seat_id, day_key)`. |
| `ticket_types.ticket_map_id` / `seat_category` | O tipo de lugar marcado (mapa e, se for só parte, a categoria). |
| `tickets.ticket_seat_id` | O lugar do ingresso de lugar marcado. |
| `company_access_logs.ticket_id` | O ingresso conferido no Monitor de Acesso (nulo nos outros acessos). |
| `ticket_order_logs` | Histórico do pedido: `ticket_order_id`, `ticket_id` (opcional), `user_id` (nulo = site ou rotina), `action`, `details` (JSON), `created_at`. Índice `(user_id, created_at)`. |
| `tickets.print_count` / `printed_at` | Vias impressas na térmica e a última. |
| `ticket_seats.captive_title` / `captive_name` | Mesa cativa: a matrícula e o nome do titular. |
| `ticket_events.captive_release_days` | Dias antes do início em que as cativas liberam (nulo = não liberam sozinhas). |
| `tickets.holder_cpf` / `ticket_orders.buyer_cpf` | Nulos só na cortesia de não sócio sem CPF. |
| `ticket_seat_holds` | Mesa vendida por fora: evento, `ticket_seat_id`, `day_key` (dia ou 0), `holder_name`, `member`, `note`, `created_by`/`created_by_name`. Único `(ticket_seat_id, day_key)`. Desde 04/12/2026. |
| `ticket_seats.block_mode` / `block_from` / `block_until` | Bloqueio do lugar: `total`, `online`, `local` (nulo = sem bloqueio) e o período opcional. Desde 04/12/2026. |

O **código** do ingresso tem 8 caracteres de um alfabeto sem 0/O e 1/I/L (é digitado na
portaria); `Ticket::normalizeCode()` aceita minúsculas, espaço, hífen e sem o `ING`.

## Permissões

No catálogo `App\Authorization\Permissions`, grupo **Ingressos**, sem setor: depois do
deploy, dê aos setores pertinentes pela tela de Setores.

| Permissão | O que libera |
|---|---|
| `ingressos.gerenciar` | Eventos, tipos de ingresso e lotes (criar, editar, situação) |
| `ingressos.vendas` | Pedidos e ingressos: consultar, reenviar e-mail, PDF, trocar titular, cancelar; abre a emissão |
| `ingressos.vender` | **Só vender** (desde 03/12/2026, a atendente): a tela **Vender** (pagamento por fora), reimprimir, PDF e reenvio **só das próprias vendas** (`created_by` = a pessoa, origem balcão), o próprio Caixa e o fechamento na térmica. Nada de Pedidos, Emitir, cancelar, trocar titular ou lugar. |
| `ingressos.pagamentos.baixa-manual` | Baixa manual de pedido pendente e emissão com pagamento por fora |
| `ingressos.cortesias` | Emissão de cortesia |
| `ingressos.pagamentos.estornar` | Estornar na eRede ao cancelar |
| `ingressos.cupons` | Cupons de desconto do evento |
| `ingressos.checkin` | Tela de check-in do Lara (o Monitor de Acesso não pede permissão) |
| `ingressos.financeiro` | Relatório financeiro e CSV (tela Financeiro › Ingressos; grupo Financeiro no catálogo desde 13/11/2026) |
| `ingressos.dashboard` | Dashboard do evento (pagos e cortesias separados, entradas, por sessão, por dia, por tipo e por forma; só números), desde 23/11/2026. |
| `ingressos.listagem` | Listagem dos compradores do evento (nome, **CPF inteiro** e ingresso, por dia e tipo), em PDF e CSV (desde 20/11/2026). Separada de `vendas` porque o CPF sai sem máscara. |
| `ingressos.caixa.todos` | Relatório de caixa de **todas** as pessoas, com o site (eRede) e o filtro por pessoa — o fechamento do financeiro. Sem ela, quem tem `vendas`, `pagamentos.baixa-manual` ou `cortesias` vê só o próprio caixa (Gate `ver-caixa-financeiro`, que desde 13/11/2026 inclui a baixa manual de Reservas e Torneios). Grupo Financeiro no catálogo. |

A lista de eventos e a tela do evento abrem para quem tem **qualquer** uma delas (Gate
`acessar-ingressos`, no `AppServiceProvider`); o que cada um faz lá dentro segue a própria
permissão.

A tela **Vender** usa a habilidade composta `vender-ingressos` (`Permissions::ANY_OF`):
`ingressos.vender` **ou** `ingressos.pagamentos.baixa-manual` (quem já recebia por fora no
balcão). Reimprimir, PDF e reenvio pela tela Vender (`tickets.counter.print/pdf/resend`) conferem
no controller: a própria venda, ou `ingressos.vendas` para qualquer uma.

## Telas

Menu **Ingressos**: **Vender** (`vender-ingressos`, desde 03/12/2026), **Eventos** (`acessar-ingressos`) e **Check-in** (`ingressos.checkin`).
O relatório financeiro e o Caixa mudaram em 13/11/2026 para o módulo **Financeiro**
(**Financeiro › Ingressos**, `ingressos.financeiro`; **Financeiro › Caixa**, `ver-caixa-financeiro`) — ver
[financeiro.md](financeiro.md).

- **Vender** (`/ingressos/vender` → `/ingressos/{id}/vender`, `vender-ingressos`): a venda do balcão
  numa tela só — ver *Venda no balcão (tela Vender)*.
- **QR das mesas** (`/ingressos/qr-mesas`, `gerenciar`, botão na lista de eventos): a página A4
  para imprimir o QR permanente (cartaz + seis cartões) — ver *QR das mesas*.
- **Lista de eventos** (`/ingressos`) com busca e filtro de situação; vendidos e lotação.
- **Novo/editar evento** (`/ingressos/novo`, `/ingressos/{id}/editar`): nome, local,
  descrição, regras, datas do evento e das vendas, lotação, ingressos por pedido, imagem.
  Desde 30/11/2026 a seção Imagem indica o tamanho ideal, **1600 × 900 px (16:9)**, e um
  script mede o arquivo escolhido e avisa se a proporção foge de 16:9 (tolerância 3%) ou se
  a largura é menor que 1200 px. É só orientação: o upload não recusa outros tamanhos. O site
  mostra a imagem em 16:9 no cartão e no detalhe (contrato em
  [ingressos-site-prompt.md](ingressos-site-prompt.md), "Telas").
- **Tela do evento** (`/ingressos/{id}`): situação, vendas, lotação (por dia, no evento de
  vários dias), pedidos pendentes; botões de Pedidos, Emitir, Dashboard, Cupons, Check-in, Listagem (PDF
  e CSV), Financeiro e Editar conforme a permissão. **Dias e sessões** (criar, editar, apagar; agrupados por data; só `gerenciar`). Por
  tipo: a etiqueta da validade (diária do dia ou passaporte), "Vale para" no cadastro, botão
  **Virar lote agora** (só `gerenciar`), o
  lote à venda (restantes e os dois preços) ou o próximo a abrir; a tabela de lotes; editar e
  apagar lote e tipo, novo lote, novo tipo (só `gerenciar`).
- **Cupons** (`/ingressos/{id}/cupons`): lista com desconto, público, tipos, prazo e usos;
  novo, editar (com ativo), apagar (só sem uso).
- **Pedidos** (`/ingressos/{id}/pedidos`): busca por nome, CPF, código do ingresso (ou só os 5 números) ou número do
  pedido; filtro de situação.
- **Pedido** (`/ingressos/pedidos/{id}`): quem comprou, valor, cupom, origem; ingressos com
  código, valor (de/por), situação e entrada; trocar titular; pagamento; baixa manual do
  pendente ou expirado; cancelar os marcados (com estorno, se permitido); reenviar e-mail; PDF.
- **Emitir ingressos** (`/ingressos/{id}/emitir`): modo (pago por fora ou cortesia), sócio
  ou não sócio, titulares, forma de pagamento e cupom; preços do lote à venda.
- **Check-in** (`/ingressos/checkin`). O **Financeiro** está em `/financeiro/ingressos`,
  `/financeiro/ingressos/{id}` e CSV (os endereços `/ingressos/financeiro` antigos redirecionam).
- **Mapas** (`/ingressos/{id}/mapas`, `gerenciar`): lista, novo mapa (em branco ou copiando
  outro), apagar. **Desenhar** (`/ingressos/{id}/mapas/{mapa}`): dados do mapa (nome,
  tamanho, imagem de fundo, "Ajustar o tamanho à imagem") e o editor — ferramentas
  Selecionar e mover (Shift soma, arrastar no vazio seleciona vários, setas movem, Delete
  apaga), Lugar (clique põe um lugar com o próximo rótulo do prefixo), Área de orientação
  (arrastar desenha) e Grade de lugares (fileiras × colunas); painel com rótulo, categoria,
  forma, tamanho, lugares, ativo, alinhar e espaçar; zoom. O desenho vai inteiro em "Salvar
  desenho" (`public/js/tickets/seat-map.js`, SVG sem biblioteca). Desde 04/12/2026:
  **desfazer/refazer** (Ctrl+Z, Ctrl+Y ou Ctrl+Shift+Z, botões; foto do desenho antes de cada
  mudança, até 100 passos, setas e digitação no mesmo campo viram um passo; só no navegador,
  some ao recarregar), **guias** (a 8 unidades do centro de outro lugar, o lugar arrastado ou
  posto gruda na mesma linha/coluna, com linha tracejada; Alt desliga), **alinhar pelas bordas**
  (Topo, Meio, Base; Esquerda, Centro, Direita), **espaçar** igual ou com **espaço fixo** entre
  bordas, **encaixe** (livre, 5, 10, 25, 50) e **linhas de grade**; Ctrl+A seleciona todos, Esc
  limpa.
- **Ocupação** (`/ingressos/{id}/mapas/{mapa}/ocupacao?dia=`, `vendas`): o mapa com a
  situação de cada lugar, o responsável ao passar o mouse e o pedido ao clicar; atualiza
  sozinho. Na tela do evento, o tipo de lugar mostra os lugares livres e o link.
- Na **Emissão**, o tipo de lugar ganha o botão "Escolher no mapa"; no **Pedido**, o lugar
  aparece no ingresso e há **Trocar lugar** (mapa).
- **Mesas cativas** (`/ingressos/{id}/mapas/{mapa}/cativas`, `gerenciar`): prazo de
  liberação, guardar lugar para matrícula (sócio) ou só para o nome (não sócio, desde
  04/12/2026), lista com a situação, tirar cativa (uma ou todas).
- **Caixa** (`/financeiro/caixa?de=&ate=&pessoa=`, `ver-caixa-financeiro`; era `/ingressos/caixa`):
  ver *Relatório de caixa*; PDF e CSV.
- No **Pedido**: **Imprimir (térmica)** e **Histórico**; nos **Pedidos**, filtro **Vendido
  por**; na **Emissão**, o bloco **Cortesias** (uma por pessoa ou em quantidade).

## Venda no balcão (tela Vender; desde 03/12/2026, `TicketCounterController`)

A venda presencial paga por fora (dinheiro, Pix, maquininha, transferência), numa tela só
(`tickets/counter/show.blade.php` + `public/js/tickets/counter.js`, sem build):

1. **Quem compra**: o CPF. `GET /ingressos/{id}/vender/comprador?cpf=&matricula=` consulta o
   MultiClubes: sócio → as pessoas do título (`ref` cifrada `counter|cpf`, CPF mascarado,
   `has_ticket`); CPF em mais de um título → `titles`; senão, não sócio. MultiClubes fora do ar →
   não sócio (`offline`).
2. **O que vende**: no não sócio, **−/+** por tipo de entrada (uma linha de titular por ingresso;
   o primeiro já é "quem compra"); no sócio, o tipo de cada pessoa do título. Mesa, bistrô,
   camarote: o mapa (`GET /ingressos/{id}/vender/mapas/{mapa}?dia=`, o JSON do site, **sem**
   nome de quem comprou), um lugar por clique; o responsável é quem compra.
3. **Total ao vivo**: `POST /ingressos/{id}/vender/calcular` → `TicketOrderService::quote` (o
   mesmo `create`, numa transação **desfeita** no fim: preço do lote, cupom, lugar e lotação pela
   régua de verdade, nada gravado, nenhum lugar preso). Os avisos do balcão voltam em
   `warnings`; com aviso, o botão vira **Vender mesmo assim** (manda `force=1`). Titular ainda
   pela metade (`partialHolders`) entra sem CPF no cálculo, em vez de recusar.
4. **Pagamento**: botões das formas de `PaymentMethods::MANUAL`; no dinheiro, **valor recebido** e
   troco (o recebido vai para `manual_notes`: "Recebido em dinheiro: R$ …").
5. **Vender** (`POST /ingressos/{id}/vender`) → `issueAtCounter(..., ISSUE_EXTERNAL)`. Volta à tela
   zerada; com **Imprimir na térmica ao vender** (lembrado no navegador), a página manda o
   `POST .../vender/pedidos/{id}/imprimir` para um **iframe escondido** (sem aba nova, que o
   bloqueador de pop-up barraria) e a impressão abre sozinha.

Embaixo, **Minhas vendas de hoje** (as do evento, `created_by` = a pessoa): Imprimir de novo (2ª
via), PDF e Reenviar e-mail. Erro de validação ou aviso: a tela remonta o carrinho do
`old()` (a `ref` vira o CPF mascarado, para casar com a busca nova). Cortesia continua no
**Emitir**. E-mail do não sócio é opcional; o nome e o CPF de cada titular, não.

## QR das mesas: "de quem é esta mesa?" (desde 03/12/2026, `TicketSeatLookup`)

Um **QR só, permanente**, para todos os eventos: aponta para
`{TICKETS_SITE_URL}{TICKETS_SEAT_LOOKUP_PATH}` (padrão `/mesas`) — a tela do **site**, que pergunta
ao Lara. Não depende do evento nem do lugar (os mapas são copiados e os lugares mudam de id), então
não se reimprime a cada evento. A página para imprimir (cartaz + seis cartões, A4) é
`GET /ingressos/qr-mesas` (`tickets.seat-lookup.qr`, `gerenciar`).

1. `GET /api/tickets/seat-lookup` → os eventos **de hoje** com tipo de lugar ativo: evento
   (`published`/`finished`) ou dia/sessão que **começa hoje** ou **está acontecendo agora** (o
   baile que passa da meia-noite), com os dias de hoje e os tipos de lugar de cada dia.
2. A pessoa escolhe o evento e o tipo e digita o número.
   `GET /api/tickets/seat-lookup/{eventId}?type_id=&seat=` → a situação pelo
   `TicketSeatService::layout` (a mesma do mapa): `sold`, `held` (pendente no prazo), `free`
   (também a cativa sem comprador) ou `unavailable`. O número casa com o rótulo sem diferença de
   maiúscula, espaço ou hífen ("m 12" = "M12") ou, se só um lugar do tipo tem aquele número, pelo
   número ("12" acha "M12" e "Mesa 12").
3. Vendido: `owner.name` = primeiro nome + inicial do último sobrenome (`TicketSeatLookup::shortName`,
   "Maria S."), `owner.code_hint` = prefixo + `•••` + os 2 últimos (`codeHint`, "CT-•••91") e
   `owner.sold_on`. **Nunca** CPF, e-mail, telefone ou o nome inteiro: a tela é pública.
   Mesa **vendida por fora** (04/12/2026): `sold`, com o nome abreviado e `code_hint`/`sold_on`
   nulos. Lugar bloqueado para o site sai `unavailable`.

Recusas: `event_not_found` (404, evento que não é de hoje), `type_not_found` (404),
`seat_not_found` (404, `context.labels` = os rótulos do tipo). 60/min a lista, 30/min a consulta.

## Listagem dos compradores (desde 20/11/2026; `TicketHolderList`)

Botões **Listagem (PDF)** e **Listagem (CSV)** na tela do evento (`ingressos.listagem`):
`GET /ingressos/{id}/listagem/pdf` e `/ingressos/{id}/listagem/csv`
(`TicketHolderListController`, rotas `tickets.holders.pdf` e `tickets.holders.csv`).

- Entram só os ingressos **pagos** (`Ticket::SOLD`: válidos e utilizados), cortesias
  incluídas; pendentes, expirados e cancelados ficam de fora.
- Nome e CPF são os do **titular** do ingresso (quem entra), não os de quem pagou o pedido.
  O CPF sai **inteiro** (`Cpf::format`), porque a lista é para conferir na porta; cortesia sem
  CPF aparece como "sem CPF".
- **Agrupamento**: por dia e, dentro do dia, por tipo (ordem do cadastro), nomes em ordem
  alfabética. Evento de vários dias: um grupo por dia (as diárias, na ordem do calendário) e,
  por último, "Passaporte (todos os dias)". Evento sem dias: um grupo só, com a data do evento.
- **Ingresso** = o código (`CT-48291`); no lugar marcado, o código e o lugar (`CT-48291 · M12`).
- PDF (A4, dompdf, `tickets/holders/pdf.blade.php`) com totais por dia e por tipo; CSV com
  `;` e BOM, colunas Dia; Tipo de ingresso; Nome; CPF; Ingresso.

## Dashboard do evento (desde 23/11/2026; `TicketEventDashboard`)

Botão **Dashboard** na tela do evento (`/ingressos/{id}/dashboard`, `tickets.dashboard`,
permissão `ingressos.dashboard`). No modelo do dashboard de Ingressos do site
([dashboards-site.md](dashboards-site.md)), na régua do financeiro, mas com **pagos e
cortesias separados** em tudo — o "Ingressos vendidos" do site soma os dois.

- **Pago** = válido ou usado de pedido sem `courtesy` (o lote grátis e o cupom de 100% do
  site contam aqui, com valor zero). **Cortesia** = válido ou usado de pedido `courtesy`.
- Blocos: **Ingressos pagos** (quantidade, líquido, recebido, ticket médio; sócio × não sócio;
  site × secretaria; face − cupons), **Cortesias** (quantidade, valor de face = `list_price`
  do lote em que entraram, % do total emitido, pedidos, sem CPF), **Entradas** (usados ÷
  total, separado por pagos e cortesias; mesa fora), cancelados e estornado, ocupação (com
  lotação), **Por dia e sessão** (pagos, cortesias, entradas por `ticket_checkins.day_key`,
  líquido e vagas; passaporte conta em todos), **Ingressos por dia de venda** (colunas
  empilhadas pagos + cortesias, pago pelo `paid_at`, cortesia pela emissão; tooltip e tabela),
  **Por tipo e lote** (sócio, não sócio, cortesias, qtd. do lote, líquido) e **Recebido por
  forma** (`TicketFinanceService::byMethod`).
- Só números e nomes de tipo/lote: nada de nome ou CPF.
- Gráfico sem CDN (barras em HTML). Cores das séries validadas para daltonismo e contraste
  (claro `#b8325a`/`#a87300`, escuro `#d65a80`/`#c08a1f`), com legenda e tabela.
- O dashboard do **site** não mudou (o `TicketDashboardService` continua igual).

## Relatório financeiro (`TicketFinanceService`)

Conta **por ingresso**: vendidos = válidos + usados; o cancelado entra só com o estorno dele.

| Bloco | Conteúdo |
|---|---|
| Totais | vendidos, entraram, cortesias, valor de face (sem cortesias), descontos, pago, estornado, **recebido** (pago − estornado), cancelados |
| Por tipo e lote | tipo, lote, público (sócio/não sócio), ingressos, cortesias, descontos, cobrado |
| Por forma de pagamento | eRede (site) e cada forma de baixa manual: pedidos, pago, estornado |
| Cupons | ingressos com desconto e total abatido, por código |
| Site × balcão (03/12/2026, `channels`) | por origem do pedido: pedidos, ingressos vendidos (sem cortesia), cobrado, pago, estornado, recebido |
| Cortesias e pendentes (`extras`) | cortesias com o valor de face (o que deixou de entrar); pedidos pendentes **no prazo** agora (pedidos, ingressos, total) — fora dos totais |
| Quem recebeu no balcão (`bySeller`) | por `recorded_by` da baixa manual: vendas, ingressos, recebido e as formas — para conferir com o fechamento de cada pessoa |
| Recebido por dia (`byDay`) | por `ticket_payments.paid_at`: pagamentos, pago, estornado |
| CSV | um ingresso por linha (pagos, usados e cancelados), separador `;`, com BOM para o Excel; CPF do titular mascarado |
| **Resumo (PDF)** (03/12/2026, `GET /financeiro/ingressos/{id}/pdf`, `tickets.finance.pdf`) | tudo acima numa folha A4 para arquivar (`tickets/finance/pdf.blade.php`); só números e o nome de quem recebeu — nada de CPF |

A lista (`/financeiro/ingressos`) mostra os eventos do ano (`?ano=`), menos os rascunhos.
O CSV traz também **Vendido por** (quem emitiu no Lara; "Site") e **Recebido por** (quem
registrou a baixa manual).

Os mesmos números, sem dado pessoal, também vão para os **dashboards do site** (12/11/2026),
só para o sócio com perfil administrador: `TicketDashboardService` e `/api/dashboard/tickets/*`.
Ver [dashboards-site.md](dashboards-site.md).

## Relatório de caixa (desde 28/10/2026; `App\Services\Finance\CashReport` desde 13/11/2026)

> Desde 13/11/2026 o caixa é do módulo [Financeiro](financeiro.md) e junta também as baixas
> manuais de Reservas e Torneios (lançamento "Recebimento", com a origem). Cortesia e
> cancelamento continuam só dos ingressos; o bloco Site (eRede) sai por origem. O que segue
> descreve a parte dos ingressos.

O que cada pessoa recebeu **no balcão**, por **dia** e **forma de pagamento**, juntando todos
os eventos — para o fechamento de caixa do financeiro. Período de um dia (padrão: hoje) até
62 dias.

| Lançamento | Na conta de | Quando | Valor |
|---|---|---|---|
| **Venda** = baixa manual (emissão com pagamento por fora, ou pedido do site pago na secretaria) | quem registrou (`recorded_by`) | `paid_at` | `paid_amount`, na forma (dinheiro, Pix, maquininha, transferência, outro) |
| **Cortesia** emitida no Lara | quem emitiu (`created_by`) | `paid_at` | só a quantidade |
| **Cancelamento** de ingresso pago por baixa manual | quem cancelou (`cancelled_by`) | `cancelled_at` | só informa: a devolução, se houve, foi **por fora** (baixa manual não tem estorno pelo Lara), então **não sai** do total recebido |
| **Site (eRede)** | — (bloco à parte, só na visão de todos) | `paid_at` | pago e estornado; não passa pelo caixa de ninguém |

Tela: totais do período por forma; por dia, uma linha por pessoa (cada forma, total, vendas ·
ingressos, cortesias, cancelados); o bloco do site; os **lançamentos** um a um (com link do
pedido). **PDF** com as linhas de assinatura ("quem entrega o caixa" / "quem confere") e
**CSV** (`;`, BOM). Sem `ingressos.caixa.todos`, a pessoa vê só o próprio caixa (o filtro
`pessoa` é ignorado) e não vê o bloco do site. **É só relatório**: não há "fechar caixa" nem
trava do dia.

**Fechamento (térmica)** (03/12/2026, `GET /financeiro/caixa/termica`, mesmos filtros): a tira de
80 mm do fim do dia — formas, total, **dinheiro na gaveta**, por origem (se houver Reservas ou
Torneios), por evento os ingressos por tipo e lote (`CashReport::ticketBreakdown`: quantidade,
valor, face − cupom), cortesias, cancelados, o site (só na visão de todos) e as linhas de
assinatura. Na tela Vender, o botão **Fechamento do dia** abre o de hoje.

## API do site (`Api\TicketApiController`)

Todas pedem o `api_token` (`Authorization: Bearer`). **L** = JWT do sócio no header
`Session`. **G** = token do pedido do não sócio no header `Ticket-Order-Token`. **A** = acesso
temporário de "meus ingressos" no header `Ticket-Access-Token`. Recusas de
regra: `{message, reason, context?}` (`App\Exceptions\TicketException`).

| Método | Rota | | O que faz |
|---|---|---|---|
| GET | `/api/tickets/events` | | Só publicados (desde 12/11/2026; antes também os encerrados), com tipos ativos, lote vigente (`price_member`, `price_non_member`, `members_only`, `remaining` — `null` = lote sem limite), `next_lot`, `capacity_left`, `sales_open`; `multi_day` e `days` (`id`, `name`, `label`, `starts_at`, `ends_at`, `capacity_left`); no tipo, `validity` (`event`/`day`/`passport`) e `day_id`. |
| GET | `/api/tickets/events/{id}` | | O mesmo, com `rules`. Rascunho e cancelado: 404 `event_not_found`. Desde 28/10/2026, no evento `has_map` e `maps` (`id`, `name`); no tipo `kind` (`entry`/`seat`), `map_id`, `seat_category`, `seats_free`. |
| GET | `/api/tickets/events/{id}/maps/{mapId}` | | Lugar marcado: o mapa (`width`, `height`, `background_url`, `areas`), os tipos que vendem os lugares no dia (com o lote) e cada lugar (`id`, `label`, `category`, `shape`, `x`, `y`, `w`, `h`, `places`, `status` `free`/`held`/`sold`/`unavailable`, `type_id`), `refresh_after`. `?day_id=` obrigatório no evento de vários dias (`day_required`); mapa que nenhum tipo ativo usa: 404 `map_not_found`. 120/min. |
| POST | `/api/tickets/events/{id}/coupon-check` | | `{code, buyer_kind: member\|guest}` → o cupom (`kind`, `value`, `label`, `audience`, `type_ids`, `ends_at`); só informa. 20/min. |
| GET | `/api/tickets/events/{id}/maps/{mapId}/member` | L | O mesmo mapa visto pelo sócio do JWT (desde 28/10/2026): a mesa cativa da matrícula dele sai `free` com `captive_mine: true`; as outras cativas, `captive`. Sem `Session`: 400; JWT inválido: 401. 120/min. |
| GET | `/api/tickets/my-title` | L | Pessoas do título do sócio logado: `{title, people: [{ref, name, cpf (mascarado), titular, is_me, has_ticket}]}`; `?event_id=` marca quem já tem ingresso no evento (`has_ticket`) e, no evento de vários dias, em quais dias (`days_taken`; o passaporte cobre todos). 30/min. |
| POST | `/api/tickets/events/{id}/orders` | L | Sócio: `{tickets: [{type_id, holder_ref?, seat_id?}], coupon_code?}` → 201 pedido (sem `holder_ref` = o próprio sócio; `seat_id` no tipo de lugar marcado). `{type_id}` sozinho continua aceito (um ingresso, para ele). |
| GET | `/api/tickets/my-orders` | L | Pedidos do sócio (inclusive os emitidos pela secretaria). |
| GET | `/api/tickets/orders/{id}` | L | Pedido do sócio (alheio: 404 `order_not_found`). |
| POST | `/api/tickets/orders/{id}/payment` | L | `{payment_method, paid_amount, payment_integration_id, paid_at?}` → 201 (200 no reenvio do mesmo tid). |
| DELETE | `/api/tickets/orders/{id}` | L | Desiste (só pendente). |
| GET | `/api/tickets/orders/{id}/pdf` | L | PDF dos ingressos (só pago; senão 409 `invalid_status`). |
| POST | `/api/tickets/events/{id}/quote` | L | O total antes de pagar (03/12/2026): o mesmo corpo do `orders` do sócio → `{total, discount_total, coupon_code, items: [{type_id, type, lot, seat_id, seat, list_price, discount_amount, amount}]}`. Nada é gravado nem preso; as recusas são as do pedido. 30/min. |
| POST | `/api/tickets/events/{id}/guest-quote` | | O mesmo para o não sócio, com o corpo do `guest-orders`. 30/min. |
| GET | `/api/tickets/seat-lookup` | | "De quem é esta mesa?" (03/12/2026): eventos de hoje com lugar marcado — `{events: [{id, title, venue, starts_at, ends_at, days: [{id, label}], types: [{id, name, map_name, seat_category, day_id, day_label}]}]}`. 60/min. |
| GET | `/api/tickets/seat-lookup/{eventId}?type_id=&seat=` | | A situação do lugar: `{event, day, type, map, seat: {label, category, places}, status: sold\|held\|free\|unavailable, owner: {name, code_hint, sold_on}\|null, message}`. 30/min. |
| POST | `/api/tickets/events/{id}/guest-orders` | | Não sócio: `{buyer: {cpf, name, email, phone?}, tickets: [{type_id, holder_name, holder_cpf, seat_id?}], coupon_code?}` → 201 pedido **com `access_token`** (a única vez que ele sai). 10/min. |
| GET | `/api/tickets/guest-orders/{id}` | G | Pedido (token errado ou ausente: 404 `order_not_found`). |
| POST | `/api/tickets/guest-orders/{id}/payment` | G | Igual ao do sócio. |
| DELETE | `/api/tickets/guest-orders/{id}` | G | Desiste (só pendente). |
| GET | `/api/tickets/guest-orders/{id}/pdf` | G | PDF dos ingressos. |
| POST | `/api/tickets/guest-access/code` | | "Meus ingressos" do não sócio: `{cpf, email}` → manda um código de 6 dígitos ao e-mail, **só** se houver pedido de não sócio com esse CPF e e-mail (resposta sempre igual, com `expires_in_minutes`). 5/min. |
| POST | `/api/tickets/guest-access/verify` | | `{cpf, email, code}` → `{access_token, expires_at}` (acesso de 2 h). Recusas: `access_code_invalid` (`context.attempts_left`), `access_code_expired`. 10/min. |
| GET | `/api/tickets/guest-access/orders` | A | Pedidos de não sócio daquele CPF + e-mail, do mais novo ao mais antigo (até 50), **cada um com o `access_token` do pedido** — ver, pagar, desistir e PDF seguem pelas rotas `/guest-orders/{id}`. Sem acesso ou vencido: 401 `access_expired`. |
| POST | `/api/tickets/guest-orders/resend-link` | | `{cpf, email}` → reenvia o link dos pedidos ativos (até 5, de eventos não acabados). Resposta sempre igual. 5/min. |

O pedido traz `total`, `discount_total`, `coupon_code`, `courtesy`, `origin` e
`event.days`; cada ingresso, `list_price`, `discount_amount`, `amount`, `validity`, `day` (a
diária) e `entries` (cada entrada, `day_id` e `checked_in_at`); desde 28/10/2026, `kind`
(`entry`/`seat`) e `seat` (`id`, `label`, `category`, `places`, `map`). O ingresso sai com `code` e `qr_code` (SVG em data
URI) **só quando pago**; o CPF do titular e de quem compra sai mascarado.

Reasons: `event_not_found` (404), `sales_closed`, `session_closed` (409, `context.type_id`,
`context.day_id`; desde 23/11/2026), `type_not_found` (404), `sold_out` (409,
`context.type_id`), `capacity_full` (409, `context.left`, `context.day_id`), `members_only`,
`limit_per_order` (`context.max`), `already_has_ticket` (409, `context.cpf`,
`context.day_id`), `invalid_holder` (`context.index`,
`context.field`), `holder_is_member` (`context.index`), `holder_not_in_title`
(`context.index`), `member_not_found`,
`order_not_found` (404), `invalid_status` (409), `hold_expired` (409, `context.detail`),
`payment_mismatch` (`context.expected`), `paid_contact_organizer`, `coupon_invalid`,
`coupon_not_applicable`, `coupon_exhausted` (409, `context.remaining`), `coupon_account_limit`
(409, `context.per_account`, desde 04/12/2026), `access_code_invalid`
(`context.attempts_left`), `access_code_expired`, `access_expired` (401), `ticket_not_found`,
`already_used`, `ticket_not_valid`, `outside_window`, `other_event`; lugar marcado:
`map_not_found` (404), `day_required`, `seat_required` (`context.index`, `context.type_id`),
`seat_not_found` (`context.index`, `context.seat_id`), `seat_wrong_type`, `seat_taken` (409,
`context.seat_ids`), `seat_not_entry` (check-in de ingresso de mesa); mesa cativa (desde
28/10/2026): `seat_captive` (422, `context.index`, `context.seat_id`, `context.released_at`).

Mapa (desde 28/10/2026): cada lugar traz também `captive` (cativa ainda guardada) e
`captive_mine`, e a situação ganha `captive`; o mapa traz `captive_release_at` (quando as
cativas viram lugar comum; `null` = só tirando).

Sem o header `Session`, o `JwtMiddleware` responde **400**; com JWT inválido, **401**.

### "Meus ingressos" do não sócio (`TicketGuestAccessService`, desde 28/10/2026)

O não sócio não tem conta. Para ver todos os pedidos dele no site:

1. Informa **CPF e e-mail** da compra. Se houver pedido de não sócio com os dois (e-mail sem
   diferença de maiúsculas), o Lara manda um **código de 6 dígitos** ao e-mail (template
   `emails.tickets.access-code`). A resposta ao site é sempre a mesma: quem testa CPFs não
   descobre quem comprou.
2. O código vale **10 minutos**, **uma vez**, com **5 tentativas**; pedir outro invalida o
   anterior; no máximo **5 códigos por hora** por CPF + e-mail. Guardado só como HMAC
   (`ticket_guest_access_codes`).
3. Código certo → **acesso de 2 horas**: token cifrado (CPF, e-mail, validade), sem tabela,
   no header `Ticket-Access-Token`. Ele só lista os pedidos; cada pedido sai com o próprio
   `access_token`, e o resto segue pelas rotas `/guest-orders/{id}`.

Por que o código: o QR do ingresso é a entrada no evento — saber CPF e e-mail não basta, a
pessoa tem de provar que lê o e-mail. Quem é só titular (comprou outra pessoa) não acha o
ingresso por aqui: o acesso é de quem comprou.

## E-mails (`TicketNotifier`, template `emails.tickets.status`)

| Tipo | Quando |
|---|---|
| `tickets.paid` | Pedido pago (eRede, baixa manual, emissão pelo Lara, valor zero, cortesia): lista os ingressos com os códigos, o desconto do cupom ("Cortesia" no total, se for) e, para o não sócio, o botão **Ver meus ingressos** com o link `{TICKETS_SITE_URL}/ingressos/pedido/{id}?token=…`. |
| `tickets.cancelled` | Ingressos cancelados pela equipe, com motivo e valor estornado (um e-mail por cancelamento). |
| `tickets.link` | "Perdi o link" ou reenvio pelo painel de pedido ainda pendente. |
| `tickets.access_code` | Código de 6 dígitos de "meus ingressos" do não sócio (template próprio, `emails.tickets.access-code`). |

Vai para o e-mail de quem comprou (o do MultiClubes para o sócio, ou o do cadastro do site).
Sem `TICKETS_SITE_URL`, o e-mail sai sem o link. Na emissão pelo Lara sem e-mail, entregue o
PDF (botão no pedido).

## Configuração (`config/tickets.php`)

| Variável | Padrão | Uso |
|---|---|---|
| `TICKETS_HOLD_MINUTES` | 10 | Minutos em que o pedido pendente segura o estoque. |
| `TICKETS_SITE_URL` | vazio | Endereço do site de locação, para o link do pedido do não sócio. |
| `TICKETS_CHECKIN_HOURS_BEFORE` | 3 | Horas antes do início do evento em que a entrada abre (fecha no fim). |
| `TICKETS_SEAT_LOOKUP_PATH` | `/mesas` | Caminho, no site, da tela "de quem é esta mesa?" que o QR permanente abre (`{TICKETS_SITE_URL}{caminho}`). Mudou, reimprima o QR. |

Agendado: `ingressos:expirar-pedidos` a cada minuto (`routes/console.php`).

## Dados de teste (`php artisan ingressos:dados-teste`)

Para homologação. **Recusa produção** (ambiente `production` ou banco `lara`). Grava direto
nas tabelas: não manda e-mail nem chama eRede ou MultiClubes. Tudo leva o prefixo
`[TESTE]`; rodar de novo apaga o anterior e recria; `--so-limpar` só apaga (com tipos, lotes,
cupons, pedidos e ingressos dos eventos `[TESTE]`).

| Evento | O que tem |
|---|---|
| Baile de Verão (vendas abertas) | Pista com o 1º lote quase esgotado (vira para o 2º), Mesa só para sócios, Infantil grátis; cupons `TESTE10` (10%), `MESA30` (R$ 30, só sócios, só Mesa) e `ESGOTADO` (uso gasto); pedidos pagos (eRede, com cupom, Pix no balcão, cortesia, grátis), pendente, expirado e um cancelado em parte com estorno |
| Show de Hoje (check-in) | Entrada aberta agora; 3 ingressos válidos (códigos e CPFs impressos no fim) e 1 já usado — para testar o check-in no Lara e no Monitor de Acesso |
| Festival de Dois Dias | Evento de vários dias: entrada do Dia 1 aberta agora, Dia 2 amanhã; diária de cada dia e passaporte (lotação 300 por dia); um passaporte pago (código impresso no fim — entra hoje e de novo amanhã) e uma diária de cada dia |
| Réveillon (lugar marcado) | Mapas Mesas (Vip V1–V12 e Comum M1–M21, preços diferentes no mesmo mapa; palco, pista, piscina, bar, banheiros), Bistrôs (B1–B18) e Camarotes (C1–C6); V1 e V2 vendidas, V7 reservada (pendente por 60 min), B1 vendido, M5 com pedido expirado (livre); V3 e V4 mesas cativas das matrículas 900001 e 900002 e V5 do não sócio "Convidado Cativa Teste" (liberam 10 dias antes); 20 cortesias sem CPF para "Patrocinador Teste" |
| Rascunho, Encerrado, Cancelado | Um de cada (o encerrado com ingressos usados) |

`--socio=<CPF de uma conta do site>` dá a essa pessoa um pedido pendente (prazo de 60 min)
para pagar pelo site; `--usuario=<id>` escolhe quem aparece nas emissões e baixas.

## Fases

| Fase | Conteúdo | Situação |
|---|---|---|
| F1 | Migration, models, permissões, `TicketException`, lote vigente e estoque (`TicketInventory`) | feita (27/10/2026) |
| F2 | Painel: eventos, tipos, lotes, situação, menu | feita (27/10/2026) |
| F3 | `TicketOrderService` (pedido com reserva, limites, preço), expiração agendada, API do site (sócio e não sócio) | feita (27/10/2026) |
| F4 | Pagamento eRede, baixa manual, códigos, QR, PDF, e-mails | feita (27/10/2026) |
| F5 | Cupons; pedidos no painel (busca, detalhe, baixa manual, troca de titular, cancelamento com um estorno só); emissão pelo Lara (pagamento por fora e cortesia) | feita (27/10/2026) |
| F6 | Check-in no Lara (leitor de QR, câmera) e no Monitor de Acesso (CPF e código `ING-`, histórico) | feita (27/10/2026) |
| F7 | Financeiro e CSV, `ingressos:dados-teste` | feita (27/10/2026) |
| F8 | Fechamento: docs, guia, prompt do site (v2, com cupom), prompt da portaria, suíte | feita (27/10/2026) |
| F9 | Sócio compra para todo o título (prompt v3) | feita (27/10/2026) |
| F10 | Evento de vários dias: dias, diária e passaporte, lotação e entrada por dia (prompt do site v4, nota no prompt da portaria) | feita (27/10/2026) |
| F11 | Lote sem limite de ingressos e "Virar lote agora" (prompt do site v5) | feita (28/10/2026) |
| F12 | "Meus ingressos" do não sócio no site: CPF + e-mail + código por e-mail (prompt do site v6) | feita (28/10/2026) |
| F13 | Lugar marcado: mapas (lugares, áreas, cópia), tipo de lugar por mapa e categoria, sem venda dupla (trava + índice único), escolha no mapa na emissão, troca de lugar, ocupação, fora da portaria (prompt do site v7, nota no prompt da portaria) | feita (28/10/2026) |
| F14 | Rastreio: histórico do pedido (`ticket_order_logs`), filtro "Vendido por", colunas no CSV | feita (28/10/2026) |
| F15 | Relatório de caixa (tela, PDF, CSV; próprio × todos, `ingressos.caixa.todos`) | feita (28/10/2026) |
| F16 | Ingresso físico na térmica de 80 mm (vias, "2ª VIA"); cortesia sem CPF e em quantidade | feita (28/10/2026) |
| F17 | Mesa cativa (matrícula, liberação N dias antes por evento, tela, cópia com aviso, `seat_captive`; prompt do site v8, nota no prompt da portaria) | feita (28/10/2026) |
| F18 | Listagem dos compradores (nome, CPF e ingresso por dia e tipo; PDF e CSV; `ingressos.listagem`) | feita (20/11/2026) |
| F20 | Fechamento em completude (03/12/2026): permissão `ingressos.vender` (só vender), tela **Vender** com total ao vivo (`quote`) e impressão automática, fechamento do dia na térmica, QR permanente "de quem é esta mesa?" (`/api/tickets/seat-lookup`), resumo financeiro do evento (site × balcão, quem recebeu, por dia; PDF), `quote` na API do site; prompt do site v10 | feita (03/12/2026) |
| F21 | Limites do cupom: compras por conta (padrão 1 no formulário) e ingressos com desconto por compra; `coupon_account_limit`; prompt do site v11 | feita (04/12/2026) |
| F23 | Mesa cativa de não sócio (só o nome; site não vende, balcão vende com confirmação); no site, "mesa reservada" em vez de "mesa cativa"; prompt do site v13 | feita (04/12/2026) |
| F24 | Mesas em ordem natural (M1, M2… M10) em toda lista, tabela, menu e mensagem, fora do desenho; o Lara (balcão e emissão) vende qualquer cativa com confirmação, inclusive a de sócio; prompt do site v14 | feita (04/12/2026) |
| F25 | Venda local da cativa: aviso no clique do mapa, "Mesas cativas de quem compra" em Vender e Emitir, aviso e busca pelo nome em Vendidas por fora (com confirmação) | feita (04/12/2026) |
| F22 | Mesa vendida por fora (nome + sócio, sem ingresso; tela Vendidas por fora) e bloqueio do lugar (total, online, local, por período) no desenho; prompt do site v12 | feita (04/12/2026) |
| F19 | Correções do primeiro evento: sessões no mesmo dia, diária vende até o fim da sessão (`session_closed`), código `YY-NNNNN` (digitado com ou sem letras, só os números), `ticket_not_found` no histórico da portaria, dashboard do evento (`ingressos.dashboard`); prompt do site v9 e prompt da portaria | feita (23/11/2026) |

## Depois do deploy

1. As migrations e o seed de permissões rodam pelo `deploy_hml.sh` / `deploy_prod.sh`.
2. Tela de **Setores**: dar `ingressos.*` aos setores pertinentes (quem organiza eventos:
   `gerenciar`, `vendas`, `cupons`, `cortesias`; secretaria: `vendas`, `pagamentos.baixa-manual`;
   portaria/entrada: `checkin`; financeiro: `financeiro`, `pagamentos.estornar`,
   `caixa.todos`; quem acompanha o evento: `dashboard`; **atendentes: só `vender`** — desde
   03/12/2026).
3. `.env`: `TICKETS_SITE_URL` (e `TICKETS_HOLD_MINUTES`, `TICKETS_CHECKIN_HOURS_BEFORE`, se
   não forem os padrões); depois `php artisan config:cache`.
4. Conferir que o scheduler roda (`ingressos:expirar-pedidos`).
5. Entregar o [prompt do site](ingressos-site-prompt.md) ao agente do Next.js e o
   prompt da portaria ([docs/prompts/LaraExternos/](../prompts/LaraExternos/)) ao agente do app da guarita
   (lugar marcado: a atualização v7 do site e a de 28/10/2026 da portaria; mesa cativa: a v8
   do site e a nota "cortesia sem CPF" da portaria; sessões, fim da venda e código novo: a v9
   do site e [ingressos-codigo-portaria-prompt.md](../prompts/LaraExternos/ingressos-codigo-portaria-prompt.md);
   QR das mesas e total antes de pagar: a v10 do site,
   [ingressos-mesas-quote-prompt.md](../prompts/NextJS/ingressos-mesas-quote-prompt.md);
   limites do cupom: a v11,
   [ingressos-cupom-limites-prompt.md](../prompts/NextJS/ingressos-cupom-limites-prompt.md);
   vendida por fora e bloqueio do lugar: a v12,
   [ingressos-mesa-bloqueio-prompt.md](../prompts/NextJS/ingressos-mesa-bloqueio-prompt.md);
   "mesa reservada" no lugar de "mesa cativa": a v13,
   [ingressos-mesa-reservada-prompt.md](../prompts/NextJS/ingressos-mesa-reservada-prompt.md);
   mesas em ordem M1, M2… M10 nas listas: a v14,
   [ingressos-ordem-mesas-prompt.md](../prompts/NextJS/ingressos-ordem-mesas-prompt.md)).
6. Em homologação, `php artisan ingressos:dados-teste` para testar o site e a portaria.
7. No computador da impressora térmica: driver, impressora padrão, papel 80 mm e, se quiser
   imprimir sem a janela, o atalho do Chrome com `--kiosk-printing` (ver *Ingresso físico*).
8. Imprimir uma vez o **QR das mesas** (Ingressos › Eventos › QR das mesas) depois que a tela
   `/mesas` do site estiver no ar (prompt v10) e `TICKETS_SITE_URL` preenchido.

## Para implementação futura

- **Meia-entrada.** A Lei 12.933/2013 obriga meia-entrada (estudante, idoso, PcD, jovem de
  baixa renda) em eventos culturais e esportivos com cobrança, com cota de 40%. Decidido em
  27/10/2026 deixar de fora por enquanto; se entrar, vira um tipo de ingresso com comprovação
  no check-in e controle da cota.
- **Estorno em lote do evento inteiro** (ao cancelar o evento): hoje é pedido a pedido, na
  tela do pedido. Para muitos pedidos, o caminho é um job em fila, um estorno por pedido.
- ~~**Histórico de troca de titular**~~: feito em 28/10/2026 (histórico do pedido).
- **Fechar caixa** (a pessoa informa o dinheiro contado, o Lara mostra a diferença e trava o
  dia): decidido em 28/10/2026 que, por ora, é só o relatório.
- **Resumo financeiro por e-mail** ao encerrar o evento (03/12/2026: por ora, tela e PDF em
  Financeiro › Ingressos). Se entrar, é um e-mail para uma lista configurável, com o PDF do
  `TicketFinanceController::pdf` anexado, disparado na transição para `finished`.
- **Impressão direta por ESC/POS** (QZ Tray), com corte por comando e sem a janela: fica
  para se o `--kiosk-printing` não atender.
