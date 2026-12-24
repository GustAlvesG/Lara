---
modulo: Ingressos
palavras: ingresso, ingressos, vender, venda, vender no balcão, atendente, troco, fechamento do dia, de quem é a mesa, qr das mesas, mesa duplicada, resumo financeiro, dashboard, painel do evento, sessão, sessões, horário, código do ingresso, listagem, lista de compradores, lista de nomes, evento, festa, show, baile, lote, tipo de ingresso, mesa, bistrô, camarote, mapa de mesas, mesa cativa, cativa de não sócio, mesa reservada, vendida por fora, mesa bloqueada, bloquear mesa, bloqueio, só no site, só no balcão, cupom, desconto, limite do cupom, cupom por conta, cortesia, emitir, balcão, check-in, entrada, portaria, QR code, pedido, estorno, baixa manual, caixa, fechamento, térmica, passaporte, diária
---

# Ingressos — guia de uso

O módulo Ingressos vende entradas para os eventos do clube. A venda acontece no site do clube (sócio com o login dele, não sócio sem cadastro), e O Lara é onde a equipe monta o evento, acompanha os pedidos, emite ingressos no balcão, faz a entrada no dia e fecha o caixa.

Cada evento tem **tipos de ingresso** (Pista, Mesa, Infantil…) e cada tipo tem **lotes** com preço de sócio e de não sócio. Mesas, bistrôs e camarotes podem ser vendidos com lugar marcado, num mapa desenhado no Lara. Há cupons de desconto, cortesias e mesas cativas (de sócios, pela matrícula, ou de não sócios, pelo nome).

Cada ingresso tem um código e um QR Code, e entra uma vez no evento — pelo check-in do Lara ou pela portaria do clube. O código são as **iniciais do evento e cinco números** (CT-48291 para a "Clínica de Tênis"), fácil de digitar na portaria; os ingressos antigos, que começam com ING-, continuam valendo.

Quem usa: a organização dos eventos, a Secretaria e as atendentes (que vendem no balcão pela tela **Vender**), quem faz a entrada e o Financeiro.

## Quem faz o quê

Cada parte pede uma permissão do grupo **Ingressos**. Quem libera é a TI ou a Gerência, na tela **Setores** (ou só para uma pessoa, na tela **Usuários**); o coordenador do setor pede a liberação e coloca a equipe no setor pela tela **Meu setor**.

| Para | Permissão (como aparece na tela Setores) |
|---|---|
| Criar eventos, tipos de ingresso e lotes; desenhar mapas; marcar mesas cativas | Eventos, tipos de ingresso e lotes |
| **Só vender** no balcão (a atendente): a tela **Vender**, reimprimir e reenviar as próprias vendas, o próprio caixa e o fechamento do dia | Só vender no balcão (vender, reimprimir as próprias vendas e ver o próprio caixa) |
| Ver pedidos, reenviar e-mail, trocar titular ou lugar, cancelar ingressos, ver ocupação | Pedidos e ingressos (consultar, vender no balcão, trocar titular, cancelar) |
| Emitir ingressos pagos por fora e dar baixa em pedido pendente | Baixa manual de pedido (pago fora da eRede) |
| Emitir cortesias | Emitir cortesia (ingresso sem cobrança) |
| Devolver o dinheiro no cartão ao cancelar | Estornar pagamento de ingresso |
| Criar e desativar cupons | Cupons de desconto (criar, editar, desativar) |
| Fazer a entrada no evento | Check-in na entrada do evento |
| Extrair a listagem dos compradores (nome, CPF e ingresso) | Extrair listagem dos compradores (nome, CPF e ingresso, por tipo e dia) |
| Ver o dashboard do evento (pagos, cortesias e entradas) | Dashboard do evento (pagos, cortesias e entradas por sessão) |
| Ver o relatório financeiro | Relatório financeiro dos ingressos |
| Ver o caixa de todo mundo (fechamento) | Relatório de caixa de todos os vendedores (fechamento do financeiro) |

A atendente precisa só de "Só vender no balcão": ela vende, reimprime e reenvia **as vendas dela**, e não vê os outros pedidos, não cancela e não troca titular. A tela **Vender** também abre para quem tem "Baixa manual de pedido". O botão **Emitir** (cortesias e casos especiais) precisa de "Pedidos e ingressos" **e** de "Baixa manual de pedido" ou "Emitir cortesia". Cada pessoa que vende no balcão vê o **próprio caixa**; o caixa fica em **Financeiro › Caixa**, e ver o de todos é do Financeiro.

## Criar um evento
<!-- telas: tickets.index -->

Na tela **Ingressos › Eventos**, clique em **Novo evento**.

1. **Nome**, **Local**, **Descrição** e **Regras e informações (aparecem no site)**.
2. **Datas**: **Início do evento**, **Fim do evento**, **Vendas abrem** e **Vendas fecham**. O site para de vender no fim do evento, mesmo que o fechamento das vendas esteja marcado para depois.
3. **Lotação do evento** (opcional): o máximo de pessoas somando todos os tipos. Vazio = só as quantidades dos lotes limitam.
4. **Ingressos por pedido (não sócio)**: quantos o não sócio compra de uma vez. O sócio não tem esse limite — compra um ingresso para cada pessoa do título dele (titular e dependentes).
5. **Locais de acesso dos ingressos** (desde 24/12/2026): **Clube** e/ou **Parque Aquático**. Marcar o Parque marca o Clube junto. Nada marcado = só o Clube. Cada tipo de ingresso pode ter os seus (veja abaixo).
6. **Imagem**: envie um **Arquivo** ou cole o **Ou link da imagem**. O tamanho ideal é **1600 × 900 pixels** (proporção 16:9, deitada): assim o site mostra a arte inteira, no cartão e na página do evento. Ao escolher o arquivo, o Lara mede a imagem e avisa se a proporção está errada (o site corta as bordas) ou se ela é pequena demais (fica borrada). Deixe textos e rostos longe das bordas.
7. Salve.

O evento nasce em **rascunho** e não aparece no site. Depois, na tela do evento, cadastre os tipos de ingresso e os lotes e, por fim, clique em **Publicar no site**.

### Evento de vários dias ou com sessões (diária e passaporte)

Para um evento que dura mais de um dia (um festival de sábado e domingo), cadastre os dias na tela do evento, em **Dias e sessões › Novo dia ou sessão**: **Nome (opcional)**, **Início** e **Fim**, e **Criar dia ou sessão**. O dia pode passar da meia-noite, precisa estar dentro do período do evento e não pode cruzar com outro dia.

**Sessões** (vários horários no mesmo dia, como uma clínica às 9h, às 10h30 e às 14h): cadastre cada horário do mesmo jeito, com a mesma data. Uma sessão pode começar na hora exata em que a anterior termina. O Lara reconhece as sessões sozinho: agrupa por data e mostra o horário no nome ("Sáb 21/11 · 09:00–10:30"), na tela, no site, no PDF e na listagem. Crie um tipo de ingresso para cada sessão, escolhendo a sessão em **Vale para**. A mesma pessoa pode comprar mais de uma sessão do mesmo dia.

Com dias cadastrados, cada tipo de ingresso tem o campo **Vale para**: a **diária** de um dia, ou **Passaporte (todos os dias)**, que entra uma vez por dia. A lotação passa a valer **por dia** (ou por sessão). Evento de uma noite só, mesmo passando da meia-noite, **não** precisa de dias.

**Até quando o site vende a diária:** até o **fim** do dia ou da sessão dela. Depois disso a diária some do site e, na tela do evento, aparece "Sessão encerrada". No balcão, emitir ingresso de uma sessão que já terminou pede confirmação ("a sessão já terminou") — quase sempre é engano na escolha da sessão. O passaporte vende até o fim das vendas do evento.

## Criar tipos de ingresso e lotes
<!-- telas: tickets.index -->

Na tela do evento (**Ingressos › Eventos**, clique no evento), em **Tipos de ingresso e lotes**:

**Tipo de ingresso** — em **Novo tipo de ingresso**, dê o nome (Pista, Mesa, Infantil…), a ordem na vitrine (ordem em que aparece no site) e clique em **Criar tipo**. Desmarque **Ativo (à venda)** para tirar o tipo do site. Tipo que já vendeu não pode ser apagado: desative.

Em **Locais de acesso deste tipo** você marca onde o ingresso desse tipo entra (por exemplo, um "Passaporte com Parque" com **Parque Aquático**, e a "Pista" só no **Clube**). Vazio = os locais do evento. O tipo com local próprio ganha um selo com os locais.

**Lote** — em **Novo lote em …**, preencha:

| Campo | Para quê |
|---|---|
| Nome e Ordem | O site vende o lote de **menor ordem** disponível. |
| Quantidade (vazio = sem limite) | Sem quantidade, o lote não esgota; fecha pela data ou por **Virar lote agora**. |
| Preço sócio | Obrigatório. |
| Preço não sócio | Vazio = lote **só para sócios**. |
| Abre em / Fecha em (opcional) | Vazios = vale a janela de vendas do evento. |

Clique em **Criar lote**. Para alterar, use **Salvar lote**; desmarque **Ativo** para tirar de venda.

**Como o lote vira:** quando o lote **esgota** ou **passa da data de fechamento**, o próximo (pela ordem) abre na hora, se a data de abertura dele já chegou. A linha verde é o lote à venda agora. **Ocupados** soma os pagos e os pedidos ainda no prazo de pagamento (10 minutos).

**Virar lote agora** (acima dos tipos) fecha o lote à venda de cada tipo e abre o seguinte, mesmo antes da data. O Lara mostra o que vai virar e pede confirmação. Quem já está pagando mantém o preço do lote em que entrou.

Mudar o preço de um lote que já vendeu vale só para as próximas vendas; baixar a quantidade abaixo do que já foi vendido não cancela ninguém. Nos dois casos o Lara avisa e pede **Confirmar mesmo assim**.

## Vender mesa, bistrô ou camarote com lugar marcado
<!-- telas: tickets.index -->

Quando quem compra precisa escolher **a mesa certa**, use um mapa. A mesa é **só a mesa**: cada pessoa que senta também compra a entrada dela num tipo comum (Pista, por exemplo). O ingresso da mesa fica no nome do responsável e **não serve para entrar**.

1. Na tela do evento (**Ingressos › Eventos**), clique em **Mapas**. Em **Novo mapa**, dê o nome (Mesas, Bistrôs…). Para aproveitar um salão já desenhado, escolha **Copiar lugares e áreas de**. Clique em **Criar mapa**.
2. Clique em **Desenhar**:
   - **Área de orientação**: arraste para marcar palco, pista, bar, banheiros. Só orientam, não são vendidas.
   - **Novo lugar**: escolha o prefixo (M, B…), forma, tamanho, quantas pessoas e a categoria; cada clique no mapa põe um lugar numerado (M1, M2…).
   - **Grade de lugares**: muitas mesas de uma vez; clique em **Colocar grade no mapa** e depois no ponto da primeira mesa.
   - Clique num lugar para editar; arraste para mover; Shift + clique seleciona vários (arrastar no vazio também; **Ctrl+A** seleciona todos, **Esc** limpa).
   - **Errou? Ctrl+Z** (ou o botão **Desfazer**) volta o último passo: mover, criar, apagar, alinhar, mudar um campo. **Ctrl+Y** (ou **Refazer**) refaz.
   - **Alinhar sem esforço:** ao arrastar uma mesa (ou pôr uma nova) perto da linha ou da coluna de outra, ela **gruda** na mesma linha/coluna e aparece uma linha tracejada. Segure **Alt** para soltar livre.
   - **Alinhar várias de uma vez:** selecione as mesas e, no painel, use **Alinhar na fileira** (Topo, Meio, Base) ou **Alinhar na coluna** (Esquerda, Centro, Direita).
   - **Espaçar igual:** selecione e clique em **Espaçar › Na fileira** ou **Na coluna**. Vazio, o espaço fica igual entre a primeira e a última; com **Espaço entre lugares** preenchido (ex.: 20), cada mesa fica a essa distância da anterior.
   - **Encaixe** (na barra de cima) faz a mesa pular de 5 em 5, 10 em 10… (ou "livre"); **Linhas de grade** desenha uma grade no fundo para conferir de olho.
   - **Bloqueio** (no painel do lugar; vale para vários selecionados): **Total** — ninguém vende; **Online** — o site não vende, só O Lara (Vender e Emitir); **Local** — O Lara não vende, só o site. Preencha **Bloqueado de / até** para bloquear só num período (em branco, vale até você tirar). O lugar bloqueado aparece com ⛔.
   - Clique em **Salvar desenho**. Sem salvar, nada muda no site (e Desfazer não desfaz o que já foi salvo).
3. Na tela do evento, crie o tipo (ex.: "Mesa") e, em **Lugar marcado (mesa, bistrô…)**, escolha o mapa. Cadastre os lotes normalmente.

**Preço diferente no mesmo mapa:** dê aos lugares a **Categoria** (Vip, Comum) e crie um tipo para cada categoria, no mesmo mapa. Em evento de vários dias, o lugar é **por dia**: crie uma "Mesa" para cada dia (não existe passaporte de mesa).

O Lara nunca vende o mesmo lugar duas vezes no mesmo dia. Mesa já vendida (cadeado) pode ser movida, mas não muda de rótulo nem de categoria nem é apagada — desative. Para ver o mapa com cada lugar livre, reservado ou vendido, use **Ocupação** (ou **Ver ocupação** no tipo).

## Mesas vendidas por fora e mesas bloqueadas
<!-- telas: tickets.index -->

**Mesa vendida por fora** é a que já foi vendida fora do Lara (antes de o evento estar no sistema, numa lista, por telefone) e de que você só tem **o nome e se a pessoa é sócia**. Guardá-la tira a mesa da venda no site e no balcão e mostra de quem ela é.

1. Na tela do evento, clique em **Mapas** e, no mapa, em **Vendidas por fora** (também há o botão na tela **Ocupação**).
2. Em **Lugares**, digite as mesas separadas por vírgula: **M12, M13** (ou só **12**, se só uma mesa tem esse número).
3. Preencha o **Nome de quem ficou com a mesa** e escolha **Sócio** ou **Não sócio**. A **Observação** é opcional (ex.: "pago na secretaria em 20/11").
4. No evento de vários dias, escolha o **Dia** ou **Todos os dias**.
5. Clique em **Guardar**.

A lista embaixo mostra cada mesa (em ordem: M1, M2… M10), o nome, quem guardou e quando. **Tirar** devolve a mesa à venda.

- A mesa aparece **vendida** no site, na tela **Vender**, no **Emitir** e na **Ocupação** (passe o mouse para ver o nome). No QR "De quem é esta mesa?" aparece o nome abreviado.
- **Não gera ingresso**: não tem código nem QR e não entra no financeiro, nas cortesias, no dashboard nem na listagem. Se a pessoa precisa entrar no evento, ela precisa do ingresso de entrada (emita em **Emitir**, se ainda não tem).
- Mesa que já tem ingresso no Lara não pode ser guardada (o Lara avisa de quem é).
- A lista que aparece ao digitar em **Lugares** mostra só as mesas **livres no dia escolhido**. Ficam de fora as vendidas no Lara, as já guardadas por fora, as desativadas e as bloqueadas (bloqueio total ou só no balcão). A mesa bloqueada só no site aparece, porque o Lara ainda pode vendê-la. Digitada mesmo assim, a mesa bloqueada ou desativada é recusada: para guardá-la, tire o bloqueio no desenho do mapa.
- Mesa cativa pode ser guardada, mas o Lara mostra de quem é a cativa e pede para marcar **Guardar mesmo sendo mesa cativa**. Digitando o nome da pessoa, as cativas dela aparecem para usar com um clique.

**Mesa bloqueada**: para segurar uma mesa sem dono — reservar para a diretoria, vender só no balcão, deixar só para o site ou tirar da venda por um tempo — use o **Bloqueio** no desenho do mapa (veja acima, em **Desenhar**). No canal bloqueado a mesa aparece indisponível e o Lara recusa a venda; para vender, tire o bloqueio e clique em **Salvar desenho**.

## Guardar mesa cativa (sócio ou não sócio)
<!-- telas: tickets.index -->

A **mesa cativa** é a mesa guardada para alguém comprar. Pode ser de um **sócio**, guardada para a **matrícula** (só o titular ou um dependente daquele título consegue comprá-la), ou de um **não sócio**, guardada **só pelo nome** (só o balcão vende). Se ninguém comprar até o prazo, ela vai para a venda geral.

Na tela do evento (**Ingressos › Eventos**), clique em **Mapas** e, no mapa, em **Mesas cativas**.

1. **Liberação**: informe quantos **dias antes do evento** as cativas não compradas viram mesa comum (ex.: 7 = à meia-noite, 7 dias antes do início) e clique em **Salvar prazo**. Vale para todas as cativas do evento. Em branco, a cativa só sai quando alguém tirar.
2. **Guardar lugar**: em **Para quem**, escolha:
   - **Sócio (matrícula)**: escolha a mesa, digite a matrícula e clique em **Guardar**. O nome do titular vem do cadastro do clube.
   - **Não sócio (só o nome)**: escolha a mesa, digite o nome da pessoa e clique em **Guardar**.
3. A lista mostra cada cativa: aguardando a compra, comprada pelo dono, liberada (prazo passou) ou vendida a outra pessoa. A cativa de não sócio aparece como "não sócio (só no balcão)" na coluna Matrícula.
4. **Tirar cativa** solta uma mesa na hora; **Tirar todas** solta todas do mapa.

A cativa vale para todos os dias do evento. **No site, ela se chama "mesa reservada"** (a palavra "cativa" não aparece lá):

- a mesa de **sócio** aparece livre só para o sócio daquela matrícula, logado; para os outros, reservada;
- a mesa de **não sócio** aparece reservada para todo mundo: **o site não a vende**.

No **balcão**:

- qualquer cativa pode ser escolhida no mapa, de sócio ou de não sócio. Se quem compra não é o dono, o Lara avisa antes de vender;
- cativa de não sócio: o aviso é "mesa cativa de não sócio José Lima: confirme que quem compra é essa pessoa". Confira o nome e clique em **Vender mesmo assim** (em **Emitir**, **Confirmar mesmo assim**);
- cativa de sócio vendida a outra pessoa: o aviso é "mesa cativa de matrícula 1001 (Ana Souza) e quem compra não é desse título: confirme a venda para outra pessoa". Confirmando, a venda sai e a cativa fica "Vendida a outra pessoa" na lista. Para o sócio da matrícula não há aviso;
- a **troca de lugar** de um ingresso não vai para a cativa de sócio de outra matrícula: para isso, tire a cativa primeiro.

Para achar e vender a cativa mais rápido:

- **Aviso no clique**: ao clicar numa mesa cativa (★) no mapa de **Vender** ou **Emitir**, o Lara já mostra de quem ela é e pergunta "Escolher esta mesa?". Se quem compra é o dono (sócio da matrícula ou não sócio com o mesmo nome), não pergunta.
- **Mesas cativas de quem compra**: em **Vender**, depois de buscar o CPF (sócio) ou digitar o nome (não sócio), aparece a caixa **Mesas cativas de quem compra** com as mesas da pessoa. Clique em **Pôr na venda**. Em **Emitir**, a caixa fica embaixo dos ingressos: para sócio, preencha a **matrícula**; para não sócio, o **nome**. Clique em **Pôr no pedido** e o ingresso da mesa entra com o tipo e o lugar escolhidos.
- **Vendidas por fora**: a lista de lugares mostra "cativa de …" ao lado da mesa. Ao digitar o nome, aparecem as cativas com esse nome; **Usar esta mesa** coloca a mesa em **Lugares**. Guardar uma mesa cativa pede para marcar **Guardar mesmo sendo mesa cativa**.

No desenho e no mapa da venda, a cativa tem uma ★ e, ao passar o mouse, mostra de quem é.

Ao copiar o mapa de outro evento, as cativas vêm junto: confira a lista e o prazo do evento novo.

**Ordem das mesas:** em todas as listas, tabelas, escolhas e avisos, as mesas aparecem em ordem: M1, M2, M3… M10. Só o mapa segue o desenho.

## Criar cupons de desconto
<!-- telas: tickets.index -->

Na tela do evento (**Ingressos › Eventos**, clique no evento), clique em **Cupons**. Em **Novo cupom**:

1. **Código**: o que a pessoa digita no site (letras, números, hífen e sublinhado; maiúsculas e minúsculas valem igual). Ex.: SOCIO10.
2. **Desconto em**: porcentagem do preço do lote (até 100) ou valor fixo em reais. O desconto vale **por ingresso** e nunca deixa o ingresso abaixo de zero.
3. **Público**: sócios e não sócios, só sócios ou só não sócios.
4. **Tipos de ingresso (nenhum marcado = todos)**.
5. **Limite de ingressos** (opcional): quantos ingressos podem levar o desconto, somando todos os pedidos. Pedido não pago no prazo devolve o uso.
6. **Compras por conta**: quantas compras a mesma pessoa (o CPF de quem compra) pode fazer com o cupom. Já vem **1**; apague o número para não ter limite.
7. **Ingressos com desconto por compra** (opcional): quantos ingressos de uma mesma compra levam o desconto. Com **1**, quem compra 2 ingressos paga um com desconto e o outro pelo preço cheio. Vazio = todos os ingressos da compra.
8. **Vale a partir de / Vale até** (opcionais) e **Descrição** (aparece no site).
9. Clique em **Criar cupom**.

Exemplos: SOCIO20 — 20%, só sócios, todos os tipos; MESA50 — R$ 50, só o tipo Mesa, limite 30; METADE — 50%, 1 compra por conta, 1 ingresso com desconto por compra.

Na lista de cupons, a coluna **Usos** mostra os limites de cada um. Se a pessoa tentar usar no site um cupom que a conta dela já usou, o site recusa; no balcão, o Lara avisa e você pode **Vender mesmo assim**.

Para parar um cupom, desmarque **Ativo** e clique em **Salvar cupom**. Cupom já usado não pode ser apagado. Cupom de 100% deixa o ingresso de graça (o pedido já sai pago).

O cupom também pode ser usado na emissão pelo balcão, quando o pagamento foi recebido por fora.

## Publicar, encerrar ou cancelar o evento
<!-- telas: tickets.index -->

Na tela do evento (**Ingressos › Eventos**, clique no evento), o quadro **Situação** mostra se o evento está em rascunho, publicado, encerrado ou cancelado, e os botões para mudar.

- **Publicar no site**: coloca o evento à venda. Exige ao menos um tipo de ingresso ativo com lote ativo.
- **Voltar para rascunho**: tira do site sem encerrar.
- **Encerrar evento**: quando ele acabar. Sai do site (só eventos publicados aparecem lá); quem comprou continua vendo os ingressos em "Meus ingressos".
- **Cancelar evento**: o Lara avisa se há ingressos pagos. **Cancelar o evento não devolve o dinheiro sozinho**: cancele os ingressos em **Pedidos**, com ou sem estorno.
- Outras mudanças fora do caminho normal (reabrir um encerrado, por exemplo) ficam na lista ao lado do botão **Mudar**, e o Lara pede confirmação.

A tela também mostra o período de **Vendas** (abertas ou fechadas agora), quantos ingressos por pedido, a **Lotação** livre e quantos pedidos estão aguardando pagamento.

### Onde foram parar os eventos encerrados e cancelados?

A lista **Ingressos › Eventos** mostra, de cara, só os eventos **publicados** e, abaixo deles, os **rascunhos**. As colunas **Vendidos** e **Cortesias** são contadas separadas (ingressos pagos ou já usados); quando o evento tem lotação, abaixo dos vendidos aparece quantos lugares estão ocupados somando os dois. Encerrados e cancelados continuam no Lara: escolha **Encerrado** ou **Cancelado** na caixa de situação ao lado da busca, ou **Todas as situações** para ver tudo junto.

Só quem tem a permissão "Eventos, tipos de ingresso e lotes" vê esses botões e o **Editar** do evento.

## Consultar pedidos e atender quem comprou
<!-- telas: tickets.index -->

Na tela do evento (**Ingressos › Eventos**, clique no evento), clique em **Pedidos**. Busque por nome, CPF, código do ingresso (ING-…) ou número do pedido. O filtro **Vendido por** mostra os pedidos que uma pessoa emitiu ou recebeu no balcão (ou só os do **Site**).

No pedido:

- **Reenviar e-mail**: manda de novo os ingressos (ou o link de pagamento, se ainda não pagou).
- **PDF**: os ingressos pagos, para imprimir ou mandar por WhatsApp.
- **Imprimir (térmica)**: o ingresso físico, na impressora de cupom. **Imprimir só este** imprime um ingresso do pedido.
- **Trocar titular**: a pessoa não vai e passa o ingresso para outra (nome e CPF). O código continua o mesmo. Cada CPF só tem um ingresso no evento (no evento de vários dias, um por dia).
- **Trocar lugar** (mesa, bistrô, camarote): abre o mapa; clique num lugar livre do mesmo tipo e em **Trocar para o lugar escolhido**. Valor e código não mudam.
- **Histórico** (no fim da tela): quem emitiu, quem recebeu o pagamento e em qual forma, trocas, cancelamentos, estornos, reenvios e impressões. O que veio do site aparece como **Site**.

Baixa manual e cancelamento estão na seção "Dar baixa manual, cancelar e estornar".

## Dar baixa manual, cancelar e estornar
<!-- telas: tickets.index -->

Na tela do pedido (**Ingressos › Eventos**, clique no evento, depois em **Pedidos** e no pedido):

**Baixa manual** — o pedido do site ficou pendente e a pessoa pagou na secretaria. No bloco **Baixa manual**, escolha a **Forma de pagamento**, o **Recebido em** e, se quiser, uma **Observação (opcional)**, e clique em **Dar baixa de R$ …**. Os ingressos saem por e-mail. A baixa conta no caixa de quem a registrou. Precisa da permissão "Baixa manual de pedido".

**Cancelar ingressos** — no bloco **Cancelar ingressos**:

1. Marque quais ingressos cancelar.
2. Escreva o motivo.
3. Se o pagamento foi feito no cartão pelo site e você tem a permissão "Estornar pagamento de ingresso", marque **Estornar na eRede**: o Lara devolve de uma vez a soma dos ingressos marcados.
4. Clique em **Cancelar ingressos** e confirme.

Regras importantes:

- Pagamento registrado por **baixa manual** não tem estorno pelo Lara: se houver devolução, ela é feita fora do sistema (e o Caixa só informa o cancelamento, sem descontar do total).
- Ingresso **já usado** (que já entrou) não é cancelado.
- Cancelar o evento inteiro não cancela nem estorna os ingressos: é preciso fazer aqui, pedido a pedido.

## Vender no balcão (tela Vender)
<!-- telas: tickets.counter.pick -->

É a tela da venda presencial: o cliente paga na hora (dinheiro, Pix ou maquininha) e o ingresso sai na impressora térmica. Abra **Ingressos › Vender** (ou o botão **Vender** na tela do evento). Se só um evento estiver à venda, ele já abre direto.

1. **Quem compra**: digite o **CPF** (ao completar os 11 números, o Lara busca sozinho; ou tecle Enter).
   - Se for **sócio**, aparece "Sócio: nome · matrícula" e a lista das pessoas do título. Para cada pessoa, escolha o ingresso dela (ou "Não leva ingresso"). Quem já tem ingresso no evento aparece marcado. Se o CPF estiver em mais de um título, escolha a matrícula.
   - Se **não for sócio**, preencha o **Nome** (telefone e e-mail são opcionais; sem e-mail, o ingresso sai só na térmica).
2. **Ingressos**: no não sócio, use **−** e **+** em cada tipo. Mesa, bistrô ou camarote: **Escolher no mapa** e clique no lugar (repita para mais lugares; o **×** tira). O responsável pelo lugar é quem compra.
3. **Quem entra** (não sócio): nome e CPF de cada pessoa. O primeiro ingresso já vem marcado como **é quem compra**.
4. **Resumo**: o total aparece na hora, com o lote, o cupom (se digitar um) e os avisos. Se aparecer **Atenção**, leia: o botão passa a dizer **Vender mesmo assim**.
5. **Forma de pagamento**: clique em Dinheiro, Pix, Cartão… No dinheiro, digite o **Valor recebido** e o Lara mostra o **troco** (o valor recebido fica anotado na venda).
6. Clique em **Vender — R$ …**. Com **Imprimir na térmica ao vender** marcado, os ingressos saem sozinhos na impressora, e a tela volta limpa para o próximo cliente.

Embaixo, **Minhas vendas de hoje** lista as suas vendas do evento, com **Imprimir de novo** (sai "2ª VIA"), **PDF** e **Reenviar e-mail**. Errou uma venda? Quem cancela é quem tem "Pedidos e ingressos" (a Secretaria): avise antes de o cliente sair.

### Fechamento do dia da atendente
<!-- telas: finance.cash.index -->

No fim do turno, na tela **Vender**, clique em **Fechamento do dia** (ou, em **Financeiro › Caixa**, em **Fechamento (térmica)**). Sai na impressora térmica uma tira com:

- o total recebido em cada forma de pagamento e o **dinheiro na gaveta**;
- por evento, quantos ingressos de cada tipo e lote você vendeu e o valor (com o desconto de cupom, se houve);
- as cortesias e os cancelamentos do dia;
- as linhas de assinatura de quem entrega e de quem confere o caixa.

Cada pessoa imprime só o próprio fechamento. Para outro dia, escolha a data em **Financeiro › Caixa** e clique em **Fechamento (térmica)**.

## Emitir ingressos no balcão e cortesias
<!-- telas: tickets.index -->

Para vender no dia a dia, use a tela **Vender** (acima). O **Emitir** é para cortesias e para os casos especiais (data do pagamento diferente, alguém de fora do título do sócio).

Na tela do evento (**Ingressos › Eventos**, clique no evento), clique em **Emitir** (ou, em **Pedidos**, em **Emitir ingressos**).

1. **Emissão**:
   - **Pagamento recebido por fora** — a pessoa pagou na secretaria (dinheiro, Pix, maquininha, transferência). Informe a forma, a data e, se quiser, uma observação e um cupom.
   - **Cortesia (sem cobrança)** — ingresso com valor zerado. Escolha **Uma por pessoa** (no não sócio, nome e CPF ficam opcionais; sem nome, sai "Cortesia") ou **Em quantidade, sem nome nem CPF** (ex.: 30 cortesias para um patrocinador — só para não sócio).
2. **Quem compra**:
   - **Sócio**: o CPF de quem compra (e a matrícula, se o Lara pedir). Os dados vêm do cadastro do clube. Depois, um ingresso por pessoa do título (tipo e CPF; CPF vazio = o próprio sócio). Preço de sócio.
   - **Não sócio**: nome, CPF, e-mail e telefone; depois um ingresso por pessoa (tipo, nome e CPF). Preço de não sócio.
   - Use **Mais um ingresso** para acrescentar linhas.
   - Mesa, bistrô ou camarote: clique em **Escolher no mapa** na linha. Quem vai sentar precisa também da linha com o ingresso de entrada.
3. Clique em **Emitir**.

O valor é o do lote à venda agora, menos o cupom. Fora do período de vendas, sem estoque, acima do limite por pedido ou com alguém de fora do título do sócio, o Lara avisa e pede **Confirmar mesmo assim**.

O pedido já sai pago e os ingressos vão para o e-mail de quem comprou. Sem e-mail, use **PDF** ou **Imprimir (térmica)** no pedido. A cortesia sem CPF entra pelo código (QR), uma vez cada; ela não aparece na busca por CPF.

## Imprimir o ingresso na impressora térmica
<!-- telas: tickets.index -->

O ingresso físico sai na impressora de cupom (80 mm), com o QR e o código — o mesmo que vale na entrada.

**Como imprimir:** na tela do pedido pago (**Ingressos › Eventos**, clique no evento, em **Pedidos** e no pedido), clique em **Imprimir (térmica)** para todos os ingressos, ou em **Imprimir só este** na linha de um ingresso. Abre uma aba com um ingresso por corte e a janela de impressão aparece sozinha; escolha a impressora térmica e imprima.

**Segunda via:** se imprimir de novo, o ingresso sai marcado **2ª VIA** (3ª, 4ª…), e o botão da linha passa a dizer "Imprimir 2ª via". Cada impressão fica no **Histórico** do pedido.

**Preparar o computador da impressora** (uma vez, com a TI):

1. Instalar o driver da impressora térmica e deixá-la como impressora padrão do Windows.
2. Nas preferências do driver: papel 80 mm (rolo), margens zero e cortar no fim da página.
3. Para imprimir direto, sem a janela de impressão, a TI pode criar um atalho especial do Chrome para abrir O Lara.
4. Sem o atalho, na janela de impressão: destino = a térmica, **Margens: nenhuma** e sem cabeçalhos e rodapés.

Se o ingresso sair cortado ou com margens grandes, quase sempre é a configuração de margens ou de papel na janela de impressão.

## QR das mesas: de quem é esta mesa?
<!-- telas: tickets.index -->

Quando duas pessoas dizem que compraram a mesma mesa, o próprio cliente confere, sem precisar chamar um funcionário. É **um QR Code só, para todos os eventos**: imprima uma vez e deixe nas mesas (ou num cartaz na entrada do salão).

**Imprimir o QR** (quem cria os eventos): em **Ingressos › Eventos**, clique em **QR das mesas**. Abre uma página com um cartaz (primeira folha) e seis cartões para recortar (segunda folha); imprima em A4. Não precisa imprimir de novo a cada evento.

**Como o cliente usa:** aponta a câmera do celular para o QR e o site do clube abre. Ele escolhe o **evento de hoje**, o **tipo** (Mesa, Bistrô, Camarote…) e digita o **número da mesa** ("12" acha a "M12"). O site mostra:

- **Vendida** para quem — o primeiro nome e a inicial do sobrenome ("Maria S.") e o final do código do ingresso ("CT-•••91"), para conferir com o ingresso na mão;
- **Reservada** (o pagamento está em andamento);
- ou **Ninguém comprou este lugar**.

Nada de CPF ou nome inteiro aparece. O sistema não vende a mesma mesa duas vezes no mesmo dia; quase sempre a confusão é de **dia** (a mesa de sábado × a de domingo) ou de **mapa** (a Mesa 12 do salão × o Bistrô 12), e a tela mostra os dois.

## Fazer o check-in na entrada do evento
<!-- telas: tickets.checkin.index -->

Na tela **Ingressos › Check-in**:

1. Escolha o **Evento**. Aparecem os que estão com a entrada aberta e, em "Próximos (entrada ainda fechada)", os que vêm a seguir. Escolha também o **Local** (Clube ou Parque Aquático); a tela mostra "Registrando no: …".
2. Com o cursor no campo **Código do ingresso ou CPF**, leia o QR com o leitor (ele digita o código e dá Enter) ou digite o código (CT-48291 — pode ser sem o hífen, em minúsculas ou **só os 5 números**) ou o CPF de quem está entrando. No celular, o botão **Ler QR** usa a câmera, quando o navegador permite.
3. **Registrar entrada** (ou Enter) grava a entrada. **Só consultar** mostra a situação sem gravar.
4. O quadro fica **verde** ("Entrada liberada") ou **vermelho** ("Não entra"), com o nome, o tipo e o motivo. **Confira o documento com foto**: o ingresso é pessoal.

**Regras da entrada:**

- No **Clube**, cada ingresso entra **uma vez** (por dia, no passaporte).
- No **Parque Aquático** (se o ingresso valer para o Parque), entra, sai e volta quantas vezes quiser dentro do horário de entrada. Já ter entrado no Clube não atrapalha. Ingresso que não vale no local aparece em vermelho: "Este ingresso vale só para: Clube".
- A entrada abre **3 horas antes** do início e fecha no fim do evento. Fora disso, o Lara pede confirmação para registrar mesmo assim.
- No evento de vários dias, o **passaporte** entra uma vez em cada dia e a **diária** só no dia dela.
- Ingresso de **mesa, bistrô ou camarote** não é entrada: aparece em vermelho com o lugar e o responsável. Cada pessoa entra com o ingresso de entrada dela.

O contador no topo mostra quantos já entraram no Clube (no evento de vários dias, do dia aberto) e, no Parque Aquático, quantas pessoas e quantas entradas.

**Na portaria do clube** (Externos › Monitor de Acesso), o porteiro digita o CPF como sempre, ou o código do ingresso (com ou sem as letras): quem tem ingresso de evento com a entrada aberta aparece na linha **Ingresso**. Registrar ali também conta como a entrada no evento, no local escolhido no alto do Monitor.

**Registre todas as entradas.** Ingresso que fica "Válido" depois do evento aparece no dashboard como "não entrou": não deixe ninguém passar sem registrar, mesmo com fila. Se o código não for encontrado, confira as letras e os números com a pessoa ou use o CPF; as tentativas sem sucesso ficam no Histórico da portaria ("Código de ingresso não encontrado").

## Extrair a listagem dos compradores
<!-- telas: tickets.index -->

Para ter no papel (ou numa planilha) quem comprou ingresso para o evento — por exemplo, para conferir na entrada ou entregar à organização:

1. Em **Ingressos › Eventos**, abra o evento.
2. No topo, clique em **Listagem (PDF)** para baixar a lista pronta para imprimir, ou em **Listagem (CSV)** para abrir no Excel.

A lista traz o **nome**, o **CPF** e o **ingresso** (o código, como CT-48291; na mesa, bistrô ou camarote, também o lugar) de cada pessoa, **separada por dia** e, dentro do dia, **por tipo de ingresso**, com os nomes em ordem alfabética (na mesa, bistrô ou camarote, na ordem das mesas: M1, M2… M10). No evento de vários dias, cada dia tem a sua lista e o passaporte vem por último; no evento de um dia só, é uma lista só.

Entram só os ingressos **pagos** (cortesias também). Pedido aguardando pagamento, expirado ou ingresso cancelado não aparecem. O nome e o CPF são os de quem vai usar o ingresso, não os de quem pagou.

A lista mostra o CPF completo: guarde o papel com cuidado e descarte depois do evento. Os botões só aparecem para quem tem a permissão "Extrair listagem dos compradores".

## Ver o dashboard do evento
<!-- telas: tickets.index -->

Na tela do evento (**Ingressos › Eventos**, clique no evento), clique em **Dashboard**. Ele mostra, com **pagos e cortesias sempre separados**:

- **Ingressos pagos**: quantos, valor líquido, recebido, ticket médio, e a divisão entre sócio e não sócio e entre site e secretaria;
- **Cortesias**: quantas, quanto valeriam pelo preço do lote (o que deixou de ser cobrado), a parte delas no total emitido e quantas saíram sem CPF;
- **Entradas (check-in)**: quantos pagos e quantas cortesias já entraram (no Clube) e, se houver, as entradas no **Parque Aquático** (pessoas e entradas, por dia);
- **Por dia e sessão**: pagos, cortesias, entradas, valor e vagas de cada dia ou sessão;
- **Ingressos por dia de venda**: o gráfico com pagos e cortesias de cada dia (passe o mouse numa coluna para ver os números, ou abra **Ver em tabela**);
- **Por tipo e lote** e **Recebido por forma**.

O dashboard não mostra nome nem CPF. Quem vê é quem tem a permissão "Dashboard do evento".

## Ver o relatório financeiro dos ingressos
<!-- telas: tickets.finance.index -->

Mudou para o módulo **Financeiro** em 13/11/2026: a antiga tela **Ingressos › Financeiro** agora é **Financeiro › Ingressos** (vendidos, cortesias, descontos, estornado e recebido por evento; CSV dos ingressos). O atalho **Financeiro** na tela de cada evento continua.

No evento, além dos totais, **por tipo e lote**, **por forma de pagamento** e **cupons**, aparecem **Site × balcão** (pedidos, ingressos, cobrado e recebido de cada canal), as **cortesias** com o valor que deixou de entrar, os pedidos **pendentes agora**, **Quem recebeu no balcão** (cada atendente, com as formas — para conferir com o fechamento de cada uma) e o **Recebido por dia**. O botão **Resumo (PDF)** baixa tudo isso num documento para arquivar no fechamento do evento. O passo a passo está no guia do Financeiro.

## Fechar o caixa dos ingressos
<!-- telas: finance.cash.index -->

Mudou para o módulo **Financeiro** em 13/11/2026: a antiga tela **Ingressos › Caixa** agora é **Financeiro › Caixa** e junta, além dos ingressos, as baixas manuais de reservas e de inscrições de torneio. Continua mostrando, por dia e pessoa, o que foi recebido em cada forma de pagamento, as **cortesias** e os ingressos **cancelados**, com PDF e CSV. Cada pessoa vê o próprio caixa. O botão **Fechamento (térmica)** imprime a tira do fechamento do dia (ver *Fechamento do dia da atendente*). O passo a passo está no guia do Financeiro.

## Como o site vende os ingressos

O comprador usa o site do clube; O Lara recebe os pedidos e mostra tudo em **Pedidos**.

- **Sócio**: entra com o login de sócio (titular ou dependente) e compra para as pessoas do título dele, pelo preço de sócio. Para alguém de fora do título, essa pessoa compra como não sócio.
- **Não sócio**: compra sem cadastro, informando nome e CPF de cada pessoa. Recebe por e-mail os ingressos e o link do pedido. CPF de sócio não entra nesse pedido.
- Os dois podem usar **cupom** no pagamento.
- Cada **CPF** tem um ingresso por evento (no evento de vários dias, um por dia).
- O pedido guarda o lugar por **10 minutos** para o pagamento; se não pagar, o lugar volta.
- Cada ingresso tem código (iniciais do evento e 5 números, como CT-48291) e QR Code, no site, no e-mail e no PDF.
- A diária (de um dia ou de uma sessão) é vendida até o fim dela; depois some do site.
- **Não sócio que quer ver os ingressos de novo**: no site, em **Meus ingressos**, informa o CPF e o e-mail da compra e recebe um código de 6 dígitos no e-mail.

## Dúvidas comuns

### Por que não consigo publicar o evento?
<!-- telas: tickets.index -->

A mensagem "Cadastre ao menos um tipo de ingresso ativo, com lote ativo, antes de publicar" quer dizer que falta um tipo marcado como **Ativo (à venda)** com pelo menos um lote **Ativo**. Crie ou ative o tipo e o lote na tela do evento e clique de novo em **Publicar no site**.

### O cliente diz que o cupom deu desconto só num ingresso. Está errado?
<!-- telas: tickets.index -->

Provavelmente não. Se o cupom tem **Ingressos com desconto por compra**, só essa quantidade de ingressos da compra leva o desconto; os outros saem pelo preço do lote. E se ele tem **Compras por conta**, a mesma pessoa não usa o cupom de novo depois de chegar ao limite (uma compra não paga no prazo não conta). Confira os limites na coluna **Usos** da tela **Cupons**.

### Por que não consigo apagar um tipo, um lote ou um mapa?
<!-- telas: tickets.index -->

Porque já existe ingresso ligado a ele ("O tipo … já tem ingresso: desative em vez de apagar"). Desmarque **Ativo** para tirar de venda. O mapa com lugar vendido também não pode ser apagado, e um mapa usado por um tipo precisa ser desligado do tipo antes. Lugar que já teve ingresso não muda de rótulo nem de categoria: desative e crie outro.

### Apareceu "Atenção: confira antes de seguir". O que faço?

É um aviso, não um erro: o Lara encontrou algo fora do normal (fora do período de vendas, sem estoque, acima do limite por pedido, preço mudando num lote que já vendeu, alguém de fora do título do sócio). Leia o aviso. Se estiver certo, clique em **Confirmar mesmo assim**; se não, **Não fazer** e corrija.

### O check-in deu "Ingresso não encontrado"
<!-- telas: tickets.checkin.index -->

Não há ingresso **pago** com aquele código ou CPF **neste evento**. Confira se o evento escolhido no topo é o certo, se o código foi digitado inteiro (as duas letras e os cinco números, ou só os cinco números) e se o pedido foi pago (pedido pendente não entra). Cortesia sem CPF só é encontrada pelo código (QR), nunca pelo CPF.

### O check-in ficou vermelho. Por quê?
<!-- telas: tickets.checkin.index -->

O motivo aparece no quadro: **Ingresso já utilizado** (com a hora em que entrou — inclusive se entrou pela portaria); **Ingresso não está válido** (pendente, cancelado ou expirado); **fora do horário de entrada** (a entrada abre 3 horas antes do início e fecha no fim; o Lara pergunta se quer registrar mesmo assim); ou **Ingresso de mesa/lugar: não é entrada** (a pessoa precisa do ingresso de entrada dela).

### Por que não consigo estornar o pagamento?
<!-- telas: tickets.index -->

Se o pedido foi pago por **baixa manual** (na secretaria), não há estorno pelo Lara: a devolução, se houver, é feita fora do sistema. O estorno no cartão só existe para pagamentos feitos pelo site, e pede a permissão "Estornar pagamento de ingresso" (sem ela, a caixa **Estornar na eRede** não aparece).

### A pessoa trocou de ideia: posso passar o ingresso para outra?
<!-- telas: tickets.index -->

Sim, com **Trocar titular** na tela do pedido: informe nome e CPF da nova pessoa. O código do ingresso continua o mesmo. O novo CPF não pode já ter ingresso no mesmo evento (ou no mesmo dia, no evento de vários dias).

### Não vejo o botão Emitir
<!-- telas: tickets.index -->

Emitir pede a permissão "Pedidos e ingressos" e também "Baixa manual de pedido" ou "Emitir cortesia". Se faltar uma delas, fale com o coordenador do seu setor: ele coloca você num setor que já tem a permissão (tela **Meu setor**) ou pede à TI ou à Gerência que a liberem (tela **Setores**).

### A mesa aparece vendida, mas não acho o pedido

Ela foi guardada em **Vendidas por fora** (passe o mouse na **Ocupação**: aparece "vendida por fora" e o nome). Não há pedido nem ingresso. Para vendê-la a outra pessoa, tire a reserva em **Mapas › Vendidas por fora**.

### O Lara diz que a mesa está bloqueada

Alguém marcou **Bloqueio** no desenho do mapa: **Local** (O Lara não vende) ou **Total** (ninguém vende), talvez só num período. Quem tem a permissão do desenho tira o bloqueio em **Mapas › Desenhar** (clique na mesa, **Bloqueio › Sem bloqueio**, **Salvar desenho**).

### Ao guardar a mesa cativa, deu que a matrícula não tem título ativo
<!-- telas: tickets.index -->

A mensagem "A matrícula … não tem título ativo no cadastro do clube" significa que o número não corresponde a um título ativo. Confira a matrícula com a Secretaria; a mesa cativa só pode ser guardada para título ativo.

### O comprador diz que alguém pegou a mesa que ele estava escolhendo

Quando duas pessoas escolhem o mesmo lugar ao mesmo tempo, a segunda recebe "esse lugar acabou de ser reservado" e escolhe outro. O lugar fica guardado por 10 minutos para quem chegou primeiro; se ele não pagar, volta para o mapa.

### O não sócio não recebe o código de "Meus ingressos"
<!-- telas: tickets.index -->

O código vai para o e-mail informado na compra. Abra o pedido em **Pedidos** e confira se o e-mail está certo (procure também no spam). A troca do e-mail do pedido é feita pela equipe. Você também pode usar **Reenviar e-mail** ou mandar o **PDF**.

### A atendente não vê Pedidos, Cancelar nem Trocar titular
<!-- telas: tickets.counter.pick -->

É assim de propósito: a permissão "Só vender no balcão" vende, reimprime e reenvia só as vendas da própria pessoa. Para cancelar uma venda errada ou trocar o titular, chame quem tem "Pedidos e ingressos" (a Secretaria), com o número da venda (está em **Minhas vendas de hoje**).

### Vendi e o ingresso não saiu na impressora
<!-- telas: tickets.counter.pick -->

Confira se **Imprimir na térmica ao vender** estava marcado e se a térmica é a impressora padrão do computador. A venda já está feita: em **Minhas vendas de hoje**, clique em **Imprimir de novo** (sai como 2ª via) ou baixe o **PDF**.

### Duas pessoas dizem que compraram a mesma mesa
<!-- telas: tickets.index -->

Peça que escaneiem o **QR das mesas** e digitem o número: a tela mostra para quem a mesa foi vendida (nome abreviado e final do código do ingresso), no dia e no mapa certos. Quem tiver o ingresso com aquele código é o dono. O Lara não vende o mesmo lugar duas vezes no mesmo dia.

### Por que só vejo o meu caixa?
<!-- telas: finance.cash.index -->

Cada pessoa vê o próprio caixa. Ver o caixa de todos os vendedores, escolher a pessoa e ver o bloco Site (eRede) é da permissão do caixa de todas as pessoas (grupo Financeiro na tela Setores), normalmente do Financeiro.

### A diária sumiu do site antes do evento acabar
<!-- telas: tickets.index -->

A diária de um dia ou de uma sessão é vendida só até o **fim** daquele dia ou sessão. Na tela do evento ela aparece como "Sessão encerrada". As outras sessões e o passaporte continuam à venda até o fim das vendas do evento.
