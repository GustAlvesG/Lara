# Reservas de Espaços Sociais

## O que é

Reserva de **churrasqueiras, salões e áreas de festa** pelo sócio, com antecedência. Ao
contrário da quadra (horário pago na hora), o espaço social é reservado **pelo dia inteiro** e
passa por análise:

```
pré-reserva ──► em análise ──► contrato ok + aprovação ──► aguardando pagamento ──► confirmada
 (app ou balcão)   (data presa)                                (prazo em dias)        (paga)
                     │                                              │
                     └─► recusada / cancelada              prazo vencido ─► expirada (data livre)
```

1. O sócio faz a **pré-reserva** de um dia no app de locação (ou a secretaria lança no balcão).
   A data fica **presa** para ele enquanto a equipe analisa.
2. O **contrato**: com modelo de contrato no grupo ou no espaço (desde 01/12/2026), a secretaria
   **gera o documento de assinatura** já preenchido e o sócio assina no Lara (tablet do balcão,
   link pelo site ou gov.br); assinado por todos, o "Contrato ok" é marcado sozinho — ver
   [Contrato pelo modelo](#contrato-pelo-modelo-de-assinaturas-01122026). Sem modelo (ou
   contrato em papel), ela faz o contrato fora do Lara e marca "Contrato ok" (com anexo opcional).
3. A equipe **aprova** (com desconto, se for o caso) ou **recusa**. Aprovar fixa o valor final e
   libera o **pagamento no app**, com prazo.
4. O sócio paga online, pela Rede, no mesmo fluxo de pagamento das quadras. Pago, a reserva fica
   **confirmada** e os convidados não sócios passam a constar na portaria. Se ele pagar fora da
   plataforma (dinheiro, Pix direto, maquininha), a equipe dá **baixa manual** no painel.
5. Sem pagamento dentro do prazo, a reserva **expira** e a data volta a ficar livre.

No balcão, a equipe também pode fazer a reserva **por completo** de uma vez — contrato, aprovação
e, se o sócio já pagou, a baixa — ver [Reserva completa no balcão](#reserva-completa-no-balcão).

**Onde fica no menu (desde 26/11/2026):** módulo próprio, **Espaços Sociais**, com as abas
**Agenda** (o mês em calendário — ver [Agenda](#agenda-do-mês)), **Reservas** (a lista com a fila),
**Bebidas e mobiliário** e **Locais e Grupos** (só os grupos sociais). Até então era a aba Espaços
Sociais do módulo Reservas, que virou **Quadras**. Rotas e permissões (`reservas.*`) não mudaram;
na tela Setores as permissões aparecem nos grupos "Espaços Sociais" e "Quadras e Espaços Sociais".

## Para quem

| Quem | O que faz | Permissão |
|---|---|---|
| Atendimento / secretaria | Consulta as reservas, lança pré-reserva no balcão, cuida da lista de convidados, imprime a lista da portaria | `reservas.sociais` |
| Quem decide | Contrato ok, gerar o contrato pelo modelo, aprovar com desconto, recusar, cancelar | `reservas.sociais.aprovar` |
| Quem conduz a assinatura do contrato | Conferir o rascunho, congelar, gerar o QR ou mandar o link ao sócio | `assinatura.documentos` (Assinaturas › Documentos) |
| Quem estorna | Valor devolvido no cancelamento de reserva paga | `reservas.pagamentos.estornar` (a mesma do estorno das quadras) |
| Quem dá baixa | Marcar como paga a reserva recebida fora da plataforma | `reservas.pagamentos.baixa-manual` (a mesma das quadras) |
| Quem configura | Grupos, espaços, conflitos, catálogo de bebidas e mobiliário e galeria de fotos | `reservas.configurar` |
| Sócio | Pré-reserva, convidados, pagamento e desistência (antes de pagar) pelo app | JWT do app |

As permissões nascem sem setor: dê a cada setor na tela de **Setores**.

## Pré-requisitos (configuração)

### 1. Grupo social

Em **Espaços Sociais › Locais e Grupos**, crie (ou edite) um grupo com **Tipo de Espaço = Social**. Os
campos de quadra (horário, janela de vendas, duração, limite diário) somem, e aparecem:

| Campo | Para quê |
|---|---|
| Ant. mín. / máx. (dias) | A data precisa estar entre hoje + mínima e hoje + máxima. **Máxima 0 = sem limite** (no espaço social; na quadra, o 0 tem outro sentido). |
| Dias da semana | Dias em que o grupo aceita eventos. |
| Prazo p/ pagar (dias) | Conta da aprovação e vai até o fim do dia; nunca passa da véspera do evento. Em branco = 7. |
| Ativas ao mesmo tempo | Máximo de reservas futuras (em análise, aguardando pagamento ou confirmadas) por sócio no grupo. Em branco = sem limite. |
| Máx. de reservas a cada X dias | Em nenhuma janela de X dias seguidos o sócio pode ter mais de N eventos no grupo (ex.: 1 a cada 30 dias). Conta as já realizadas; recusada, cancelada e expirada não contam. Em branco = sem limite. |
| Regras mostradas ao sócio | Texto livre exibido no app e nos e-mails (ex.: regra das crianças). |

### 2. Espaços

Dentro do grupo, cada espaço tem:

| Campo | Para quê |
|---|---|
| Preço | Valor da locação (diária). |
| Capacidade total | Total de pessoas (sócios + não sócios). Confere o "Pessoas (total)" da pré-reserva. |
| Não sócios incluídos no preço | Quantos convidados não sócios a lista aceita sem custo. |
| Não sócios extras (máximo) e preço por extra | O sócio pode contratar até esse número de convidados a mais, cobrados por pessoa. |
| Mesas incluídas / Cadeiras incluídas | Quantidade base que vem com a locação. Mesas, cadeiras e jogos a mais vêm do catálogo. |
| Duração do evento (horas) | Preenchida, o sócio informa o **horário de início** e o fim é início + duração (pode passar da meia-noite). Vazia, a reserva não tem horário. |
| Início a partir de / Início até | Faixa opcional em que o evento pode começar. |
| Itens fornecidos | Fogão, geladeira… (texto mostrado no app). |
| Observações | Restrições (ex.: "Proibida a utilização de fogão"). |
| Não pode ser usado no mesmo dia que | Espaços em conflito (ver abaixo). |

O espaço social **não tem** switch de luz nem autoatendimento de iluminação: a reserva ocupa o
dia todo e acenderia a luz por 24 horas.

### 3. Conflitos de uso

"Não pode ser usado no mesmo dia que" liga dois espaços **nos dois sentidos**: uma reserva ativa
em um ocupa o outro no dia. Serve para:

- **espaço combinado** — "Churrasqueira da Sauna + Tênis" conflita com a "Churrasqueira da
  Sauna" e com a "Churrasqueira do Tênis";
- **espaço social que ocupa uma quadra** — o evento bloqueia todos os horários da quadra no dia,
  e uma reserva da quadra torna o dia indisponível para o espaço social.

### 4. Bebidas e mobiliário

Em Espaços Sociais › **Bebidas** (tela "Bebidas e mobiliário"): nome, **categoria** (Bebida ou
Mesas e cadeiras), unidade, **Código MV** (digitado à mão, para quem lança a venda no MV), preço,
**máximo por reserva** (vazio = sem limite) e se está disponível. No mobiliário, também quantas
**mesas e cadeiras cada unidade acrescenta** — por exemplo:

| Item | Mesas por unidade | Cadeiras por unidade |
|---|---|---|
| Mesa avulsa | 1 | 0 |
| Cadeira avulsa | 0 | 1 |
| Jogo completo (mesa + 4 cadeiras) | 1 | 4 |

O total do evento é a base do espaço + o mobiliário contratado. Mudar o preço, o que a unidade
traz ou desativar não altera reservas já feitas: cada reserva guarda a cópia do item e da base.

### 5. Galeria de fotos (carrossel do site)

Desde 10/11/2026. Na edição de um espaço social (Locais e Grupos › grupo › **Editar** no
espaço), abaixo do formulário, fica a seção **Galeria de fotos (site)** — ver
[Galeria de fotos](#galeria-de-fotos-carrossel-do-site).

### Exemplo: os espaços do clube (outubro/2026)

Grupo "Churrasqueiras e Salões" (Social). Regras mostradas ao sócio:

> Crianças com idade inferior a 4 anos não são contabilizadas como convidados. Crianças a partir
> de 5 anos são contabilizadas na capacidade. A reserva só é confirmada mediante pagamento.

| Espaço | Preço | Não sócios incluídos | Extras | Capacidade | Mesas / cadeiras incluídas | Itens fornecidos / observações | Conflita com |
|---|---|---|---|---|---|---|---|
| Churrasqueira 21 | 350,00 | 15 | 5 × 15,00 | 40 | 15 / 60 | fogão e geladeira | — |
| Salão Estrela | 390,00 | 30 | 5 × 15,00 | 70 | 10 / 40 | fogão e geladeira | — |
| Churrasqueira da Sauna | 800,00 | 20 | 5 × 15,00 | 80 | 10 / 40 | fogão e freezer | Sauna + Tênis |
| Churrasqueira do Tênis | 700,00 | 20 | 5 × 15,00 | 60 | 10 / 40 | fogão e freezer | Sauna + Tênis |
| Churrasqueira da Sauna + Tênis | 1.200,00 | 40 | 5 × 15,00 | 130 | 20 / 80 | fogão e freezer | Sauna; Tênis |
| Salão Superior | 1.200,00 | 40 | 5 × 15,00 | 120 | 20 / 80 | micro-ondas e freezer. Observação: **proibida a utilização de fogão** | — |

A duração de cada espaço (horas) e a faixa de início não vieram na lista do clube: preencha no
cadastro quando estiverem definidas.

Basta marcar o conflito em um dos lados (ex.: no "Sauna + Tênis", marcar os dois): vale nos dois
sentidos.

## Fluxo passo a passo (painel)

### Agenda do mês

**Espaços Sociais › Agenda** (`social-booking.calendar`, `reservas.sociais`, desde 26/11/2026): o
mês em calendário com as reservas de cada dia e, no dia escolhido, **todos os espaços** com a
situação.

- Cada dia mostra quantos espaços ainda estão livres e as reservas (nome do espaço, cor da
  situação: confirmada, aguardando pagamento, em análise). Só entram as reservas que ocupam a data;
  recusadas, canceladas e expiradas ficam na lista.
- O dia aberto lista os espaços sociais ativos: com reserva (sócio, evento, início, **Abrir**),
  **Livre** (botão **Pré-reservar**, que abre a Nova pré-reserva com espaço e data preenchidos),
  **Ocupado** sem reserva própria (conflito com um espaço ligado), **Bloqueado** (regra de
  exclusão) e **Fora da janela**.
- Filtro por grupo (quando há mais de um), setas **‹ mês ano ›** junto do título e **Voltar para
  hoje**. Mês, dia e grupo vão na URL (`?mes=2026-11&dia=2026-11-14&grupo=3`).
- **Sem recarregar:** os links da agenda (`data-agenda`) são buscados com o header
  `X-Agenda-Board`, e o controller devolve só o quadro (`partials/agenda-board`, com
  `Vary: X-Agenda-Board`); a URL acompanha por `history.pushState`. Os meses vizinhos são buscados
  de antemão (e o link sob o mouse também), num cache de 30 s. Sem JavaScript, os mesmos links
  recarregam a página. A disponibilidade do mês sai em lote (`monthForPlaces`: três consultas no
  total, não duas por espaço).
- Cada reserva na célula mostra o **local** e o **responsável** (primeiro e último nome).
- A situação de cada dia é a mesma régua do calendário da pré-reserva e do site
  (`SocialAvailabilityService`).

### Exportar um período

Na Agenda, **Exportar** (`social-booking.calendar.export`, `GET /social-bookings/agenda/exportar`,
mesma permissão `reservas.sociais`): `de`, `ate` (até 366 dias), `grupo` opcional, `formato` =
`tabela` (`arquivo` = `pdf` ou `xlsx`) ou `calendario` (PDF, um mês por página) e `confirmadas`
(só as pagas; sem ele entram as que ocupam a data, e a tabela ganha a coluna Situação).

A tabela segue a planilha que a secretaria usava: faixa vermelha, **Data** ("20/nov"), **Horário**
("13h00 às 19h00" ou "Dia inteiro", `SocialBooking::scheduleLabel`), **Local**, **Evento**,
**Responsável** (em maiúsculas), **Requisição** em duas colunas — **Abastecimento** quando a reserva
tem alguma bebida do catálogo (qualquer quantidade; mobiliário não conta) e **Consumo no bar** quando
não tem (`SocialBooking::hasBeverages`, regra do usuário em 26/11/2026) — e **Informações gerais**
("15 mesas e 60 cadeiras", `tablesTotal`/`chairsTotal`). PDF e Excel saem das mesmas linhas
(`App\Services\Social\SocialAgendaExport::rows`). O Excel é gerado com PhpSpreadsheet num arquivo
temporário, apagado depois do envio.

### Pré-reserva no balcão

Espaços Sociais › **Reservas** › **Nova pré-reserva** (ou **Pré-reservar** num espaço livre da Agenda):

1. Escolha o espaço; o calendário do mês mostra cada dia como **Livre**, **Reservado**,
   **Bloqueado** (regra de exclusão do espaço) ou **Fora da janela**. Clique num dia livre.
2. Busque o sócio pela matrícula (MultiClubes, como na agenda das quadras).
3. Se o espaço tem duração definida, informe o **horário de início** (a tela mostra a que horas
   termina).
4. Preencha tipo de evento, total de pessoas, convidados extras, observações, bebidas e
   mesas/cadeiras adicionais (o resumo mostra o total de mesas e cadeiras).
5. Convidados não sócios (nome + CPF) são opcionais agora.
6. **Registrar pré-reserva**. O sócio recebe o e-mail "Pré-reserva recebida". Lançada no balcão,
   o contato com o sócio já conta como feito.

### Prazo de contato (2 dias úteis)

Pré-reserva feita **pelo app** abre um prazo para a equipe falar com o sócio: **2 dias úteis**
(segunda a sexta; feriados não são descontados), contados do dia seguinte ao pedido e vencendo às
23:59 — pedido na sexta vence na terça. O número de dias é `SOCIAL_CONTACT_BUSINESS_DAYS` no
`.env`.

- Quem tem `reservas.sociais` **pelo setor ou individualmente** recebe um aviso no **sino** do
  painel quando a pré-reserva chega, e outro, uma única vez, se o prazo vencer sem contato
  (`social:contact-reminders`, a cada 15 minutos). Quem só tem acesso total (Gerência, Diretoria,
  TI) não recebe, para não virar ruído — dê a permissão ao setor que atende.
- A lista mostra "N aguardando contato" e "N com contato atrasado" (com filtro) e, em cada linha,
  "contatar até…" ou "contato atrasado".
- No detalhe, **Registrar contato** (com anotação opcional) encerra o prazo. Contrato ok,
  aprovação e recusa também contam como contato.

### Análise

No detalhe da reserva (Abrir):

1. **Contrato** — com modelo no espaço/grupo, **Gerar contrato pelo modelo** (ver
   [Contrato pelo modelo](#contrato-pelo-modelo-de-assinaturas-01122026)); assinado por todos,
   fica ok sozinho. Ou **Contrato ok** à mão, depois de feito e assinado fora do Lara (anexo
   opcional: PDF ou imagem; fica em disco privado e só baixa quem tem `reservas.sociais`). Os dois
   caminhos convivem: o manual continua mesmo com modelo (contrato em papel).
2. **Editar a pré-reserva** — tudo, menos data e espaço: horário de início, tipo de evento,
   total de pessoas, convidados extras, observações, bebidas e mobiliário (incluir, tirar, mudar
   quantidade) e convidados. Vale
   pelo painel e pelo app do sócio, **enquanto a reserva está em análise, o contrato ainda não
   foi marcado ok e não há documento de contrato vivo** (rascunho, em assinatura ou assinado).
   Depois disso não há mais trocas (o app recebe `contract_closed`).
   Para mudar data ou espaço, cancele e faça outra pré-reserva. Bebida que já estava mantém o
   preço contratado; bebida nova entra pelo preço atual do catálogo.
3. **Aprovar e liberar pagamento** — desconto em reais (com motivo obrigatório). O sócio recebe
   o e-mail com o valor e o prazo. Desconto igual ao total confirma na hora, sem cobrança.
4. Ou **Recusar**, com motivo (vai no e-mail).

### Contrato pelo modelo de Assinaturas (01/12/2026)

> **Setor (29/12/2026):** o módulo Assinaturas é separado por setor. A lista de modelos do grupo e do
> espaço traz só os modelos dos setores de quem edita (mais o que já está escolhido, que continua
> valendo). O documento gerado fica num setor de quem gerou que use o modelo; se nenhum dos setores
> da pessoa o usa, no setor do modelo.

Liga a reserva ao módulo **Assinaturas**: o contrato da locação é um documento de assinatura
gerado de um **modelo** (Assinaturas › Modelos), preenchido com os dados da reserva.

**Decisões do usuário (01/12/2026):**

| Tema | Decisão |
|---|---|
| Que modelo | Modelo de **Assinaturas › Modelos** (texto com `[[campos]]`) — não a Biblioteca de Contratos: sem validação da Gerência, sem número CT-e. |
| Onde se escolhe | No **grupo social**, com **exceção no espaço** (o do espaço vence; vazio = o do grupo). |
| "Contrato ok" | **Os dois caminhos**: o documento assinado por todos marca sozinho, e o botão manual continua (contrato em papel). |

**Configurar.** Em Locais e Grupos, edição do grupo social: **Modelo do contrato (Assinaturas)**.
Na edição de um espaço, o mesmo campo, com "O do grupo" como padrão. Só aparecem modelos
**ativos** que não são de uso único. Grava-se a **raiz** do modelo
(`place_groups/places.social_contract_template_id`): publicar uma versão nova do modelo vale
para as próximas reservas, sem mexer aqui. Modelo desativado = espaço sem modelo (a tela da
reserva volta a oferecer só o manual).

**Gerar.** No detalhe da reserva, quadro Contrato: **Gerar contrato pelo modelo**
(`social-booking.contract.generate`, `reservas.sociais.aprovar`). O Lara
(`App\Services\Social\SocialContractService::generate`):

1. Recusa (`contract_unavailable`, aviso "Atenção") reserva encerrada, espaço sem modelo, sócio
   sem CPF válido e reserva que já tem documento vivo.
2. Cria o documento **em rascunho** pelo `SignatureDocumentService::create` (o mesmo da tela de
   Documentos), com a versão ativa do modelo, o título "Contrato da reserva social #N — espaço —
   data — sócio" e `created_by` = quem gerou.
3. Preenche os campos do modelo cuja **chave** é um dado da reserva (tabela abaixo). Campo de
   texto recebe o dado já escrito ("R$ 920,00", "19/12/2026"); campo de tipo que não aceita o
   dado fica em branco, com aviso. O resto dos campos fica para o atendente.
4. Põe o **sócio** como signatário (nome, CPF, e-mail, `member_id`) na parte chamada `socio`,
   `locatario` ou `contratante`; sem nenhuma dessas, na primeira parte sem diretoria nem usuário
   do Lara; modelo sem partes = o sócio é o único. Parte com **área da diretoria** recebe o
   **titular** vigente; parte com **usuário do Lara**, esse usuário. Parte que sobra fica vazia,
   com aviso — o congelamento cobra.
5. Grava `social_bookings.signature_document_id` e leva o usuário ao documento (se ele pode
   editá-lo em Assinaturas; senão, volta à reserva).

Daí em diante é um documento como qualquer outro: confere, completa, congela, QR no tablet,
**link remoto pelo site** (o sócio assina sem login) ou gov.br.

**Dados da reserva que o modelo pode usar** (`SocialContractService::DATA_FIELDS`; a chave é a do
campo no modelo — no texto, `[[chave]]`):

| Chave | Dado | Tipo natural |
|---|---|---|
| `reserva_numero` | "#123" | texto |
| `socio_nome`, `socio_cpf`, `socio_titulo`, `socio_email`, `socio_telefone` | Do cadastro do sócio | texto, CPF, texto, e-mail, telefone |
| `grupo`, `espaco` | Nome do grupo e do espaço | texto |
| `data_evento` | Data do evento | data (o modelo pode usar "data por extenso") |
| `horario`, `hora_inicio`, `hora_fim` | "13h00 às 19h00" / "Dia inteiro"; início e fim | texto, hora, hora |
| `tipo_evento` | Tipo de evento | texto |
| `pessoas`, `convidados_incluidos`, `convidados_extras`, `mesas`, `cadeiras` | Números da reserva | número |
| `itens` | Bebidas e mobiliário, um por linha ("3× Água — R$ 90,00"), ou "Nenhum" | texto longo |
| `valor_locacao`, `valor_extras`, `valor_itens`, `desconto`, `valor_total` | Valores de agora | valor em reais |
| `itens_fornecidos`, `regras`, `observacoes` | Do espaço, do grupo e da reserva | texto longo |

- **Valores são os do momento da geração.** O desconto só é dado na aprovação, que vem depois do
  contrato ok: se o contrato precisar do valor com desconto, o atendente ajusta o campo no
  rascunho antes de congelar.
- **Documento vivo trava a pré-reserva** (`SocialBooking::hasLiveContractDocument()`: rascunho,
  aguardando assinatura, assinado ou finalizado): `isEditable()` fica falso e `updateDetails`
  recusa com `contract_closed`. Para mudar algo, cancela-se o documento em Assinaturas e gera-se
  outro (cancelado, recusado ou vencido libera o botão de novo: **Gerar outro documento**).
- **Assinado por todos → "Contrato ok"**: `SignatureStateMachine::documentTo` (para `signed`),
  depois do commit, chama `SocialContractService::documentSigned` — reserva ativa e sem contrato
  ok recebe `markContract($booking, null)` (`contract_ok_by` nulo; a tela diz "pela assinatura do
  documento"). Falha ali só vai ao log; a equipe marca à mão.
- **Manual continua.** Com modelo, o botão "Contrato ok" segue no quadro ("Contrato assinado em
  papel?"). Marcado à mão, a assinatura posterior não muda quem marcou nem quando. Trocar o anexo
  de um contrato já ok também não muda mais a data do ok.
- **API do site**: cada reserva traz `contract: {ok, status}` — `status` nulo (sem documento
  vivo), `preparing` (rascunho), `awaiting_signature` ou `signed`. Prompt:
  `docs/prompts/NextJS/espacos-sociais-contrato-assinatura-prompt.md`.
- Migration `2026_12_04_100000_add_signature_contract_to_social_bookings` (idempotente, sem FK).
  Testes: `tests/Feature/Social/SocialContractTest.php`, `SocialBookingApiTest` (`contract`) e
  `EspacosSociaisScreensTest` (quadro e formulários).

### Reserva completa no balcão

Na **Nova pré-reserva**, quem tem `reservas.sociais.aprovar` vê **Fechar a reserva agora**: o
contrato já está assinado, então o mesmo envio faz pré-reserva, contrato ok (anexo opcional) e
aprovação (com desconto e motivo, se houver), tudo em nome do sócio escolhido.

- Sem mais nada, a reserva sai **aguardando pagamento**, com o prazo do grupo, e o pagamento
  aparece no **perfil do sócio no site** para ele pagar — a reserva é dele (a mesma do app).
- Quem também tem `reservas.pagamentos.baixa-manual` pode marcar **O sócio já pagou, fora da
  plataforma** (forma, data e comprovante): a reserva sai **confirmada**, com os convidados
  liberados na portaria.
- É tudo ou nada: se um passo recusa (data ocupada, desconto inválido, limite do sócio), nada fica
  gravado, nem a data presa.
- O sócio recebe **um e-mail só**, do estado final (aprovada para pagar ou confirmada).
- Desconto igual ao total confirma sem cobrança, como na aprovação normal.

### Depois de aprovada

- O sócio paga pelo app até o prazo. Pago: "Reserva confirmada" por e-mail, e cada convidado
  vira uma **liberação pontual na data do evento** no Monitor de Acesso (Externos).
- **Baixa manual de pagamento**: pagou fora da plataforma? No detalhe, quem tem
  `reservas.pagamentos.baixa-manual` informa a forma (dinheiro, Pix direto ao clube, cartão na
  maquininha, transferência, outro), a data e o comprovante. A baixa é sempre pelo **total
  aprovado** e tem o mesmo efeito do pagamento online: confirma, libera os convidados e manda o
  e-mail; o site deixa de cobrar. Só cabe em reserva aprovada (aguardando pagamento) — em análise,
  aprove antes para fixar o valor.
- **Lista para a portaria**: PDF com nome e CPF completo de cada convidado.
- **Cancelar**: em qualquer estágio ativo, com motivo. Se houver pagamento, informe quanto
  estornar (0 = nada). O estorno é pela Rede, total ou parcial. Se a Rede recusar, o cancelamento
  fica gravado e a tela mostra o erro; o e-mail não promete devolução. Reserva paga por **baixa
  manual** não tem estorno pela Rede: a devolução, se houver, é feita fora do Lara.

### Convidados

- A lista aceita até **incluídos + extras contratados** nomes, cada um com CPF válido e sem
  repetir. Sócio não entra na lista (entra pela carteirinha).
- O sócio edita pelo app **até o fim da véspera**; a equipe edita até o dia, pelo painel.
- Com a reserva confirmada, toda mudança sincroniza a portaria: quem saiu tem a liberação
  cancelada (se não usada), quem entrou ganha uma.
- A liberação vale **uma entrada** no dia do evento, como toda liberação pontual.

## Galeria de fotos (carrossel do site)

O site mostra, na página de cada espaço, um **carrossel** com a capa e as fotos da galeria —
também para quem ainda não entrou no site, pela vitrine pública.

### No painel

Permissão `reservas.configurar` (a mesma do cadastro do espaço). Só espaço de grupo **Social**.

| Ação | O que faz |
|---|---|
| **Adicionar fotos** | Várias de uma vez; JPG, PNG ou WEBP. O navegador reduz cada foto e envia **uma por vez** ("Enviando 2 de 5…"). Entram no fim da galeria. |
| **Legenda** + **Mostrar no site** → Salvar | Legenda opcional (até 120 caracteres). Desmarcado, a foto fica **Escondida**: continua no painel e sai do site. |
| **↑ / ↓** | Muda a ordem do carrossel. |
| **Usar como capa** | Uma cópia da foto vira a imagem do espaço (a capa). Excluir a foto depois não apaga a capa. |
| Lixeira | Exclui a foto e os arquivos dela. |

Limite de **20 fotos por espaço** (contando as escondidas). Cada foto é um envio: a recusada
(não é imagem, por exemplo) aparece com o motivo, e as outras ficam gravadas.

**Por que uma por vez, reduzida no navegador (12/11/2026).** Mandar várias fotos de celular num
POST só passava do `post_max_size` do PHP ("POST too large"), e uma foto sozinha passava do
`upload_max_filesize` — o PHP descarta o arquivo e o Laravel dizia "Ocorreu uma falha no upload do
campo photos.0". O script da tela desenha a foto num canvas com no máximo 1920 px (o navegador já
aplica a orientação da câmera), regrava em JPEG 90% e manda `photos[]` com uma foto, pedindo JSON.
JPEG já pequeno (até 1920 px e 1,5 MB) vai como está. Assim cada envio fica bem abaixo de 1 MB,
qualquer que seja a configuração do PHP do servidor. O servidor reprocessa do mesmo jeito.

Sem JavaScript (ou navegador sem canvas), o formulário comum continua funcionando, dentro dos
limites do PHP: foto acima do `upload_max_filesize` volta com "A foto passa do limite de envio do
servidor (N MB por foto)", e o envio acima do `post_max_size` volta para a galeria com "O envio
passou do limite do servidor" (`PostTooLargeException` tratada em `bootstrap/app.php`, só para
esta rota; 413 em JSON).

### Como as fotos são guardadas

- Cada foto é **reprocessada** no envio (GD): girada pela orientação da câmera, reduzida a no
  máximo **1920 px** no lado maior e regravada em **JPEG** (PNG transparente fica com fundo
  branco), mais uma **miniatura de 480 px**. Foto de celular com 5–10 MB sai com algumas
  centenas de KB. O reprocessamento também descarta os metadados da câmera (que podem trazer GPS).
- Os arquivos ficam em `public/images/galeria/{id do espaço}/` — **arquivo estático**, que o
  servidor web entrega direto, **sem rota do Lara**. O nome é aleatório e nunca muda: foto nova é
  arquivo novo.
- Tabela `place_photos`: `place_id`, `file`, `thumb` (caminhos dentro de `public/images`),
  `width`, `height`, `caption`, `position`, `active`, `created_by`.
- Só upload: link externo (imgur, postimg) não entra na galeria. A **capa** continua aceitando
  arquivo ou link.

### Como o site recebe

O navegador de quem visita o site **não alcança o Lara**. Por isso a API devolve o **caminho do
arquivo**, e é o **servidor do Next.js** que busca o arquivo no Lara e o serve no domínio do site
(proxy com cache). O Lara nunca entrega imagem por rota PHP.

- `GET /api/social-showcase` — vitrine, **só `api_token`** (sem login do sócio): grupos sociais
  que têm espaço ativo → espaços ativos → fotos visíveis, em ordem.
- `GET /api/social-showcase/places/{id}` — um espaço (404 se não for social e ativo).
- `GET /api/social/groups/{group}/places` (com login) — cada espaço ganhou o campo `photos`.

Foto:

```json
{
  "id": 41,
  "path": "images/galeria/12/Xk3…a9.jpg",
  "thumb_path": "images/galeria/12/Xk3…a9-thumb.jpg",
  "url": "https://<host por onde a chamada chegou>/images/galeria/12/Xk3…a9.jpg",
  "thumb_url": "https://<host>/images/galeria/12/Xk3…a9-thumb.jpg",
  "width": 1920,
  "height": 1280,
  "caption": "Vista da piscina"
}
```

Capa na vitrine: `"cover": {"path": "images/abc.jpg", "url": "…", "remote": false}`. Capa que é
link externo vem `{"path": null, "url": "https://i.imgur.com/…", "remote": true}` — essa o
navegador abre direto. Sem capa, `null`.

Na vitrine, cada espaço traz `id`, `name`, `description`, `amenities`, `capacity`, `price`,
`cover` e `photos`; cada grupo, `id`, `name`, `cover` (a imagem horizontal, senão a vertical) e
`places`. Regras de reserva, convidados e calendário seguem só na API com login.

Prompt para o agent do site: [docs/prompts/NextJS/galeria-espacos-sociais-prompt.md](../prompts/NextJS/galeria-espacos-sociais-prompt.md).

## Levar a configuração da homologação para a produção

Grupos, espaços e catálogo cadastrados em homologação não precisam ser refeitos à mão:

```bash
# no servidor de produção, depois do deploy (as migrations precisam estar aplicadas)
php artisan social:copy-config --from=lara_hml --to=lara --dry-run   # mostra o que faria, não grava
php artisan social:copy-config --from=lara_hml --to=lara             # pede confirmação e grava
```

- Copia os **grupos sociais** (com dias da semana, prazo de pagamento, limites e regras), os
  **espaços** deles (preço, convidados, capacidade, mesas e cadeiras, horário, imagens), os
  **conflitos** entre espaços e o **catálogo** de bebidas e mobiliário.
- **Não copia** reservas, convidados nem pagamentos (são testes da homologação), nem o que
  está excluído na origem.
- Casa **pelo nome** (grupo social; espaço dentro do grupo; item pelo nome e categoria): o que
  já existe no destino é atualizado, o resto é criado. Pode rodar de novo depois de ajustar a
  homologação. **Nunca apaga** nada no destino.
- Conflito com uma quadra casa pelo nome da quadra e do grupo; se ela não existir no destino, o
  comando avisa e pula.
- Imagem que é arquivo precisa estar em `public/images` do servidor de destino (as enviadas pelo
  painel ficam no repositório e chegam pelo deploy); o comando lista as que faltam. Link
  externo vai como está.
- **Galeria de fotos** (desde 10/11/2026): as linhas de `place_photos` dos espaços copiados vão
  junto, casando pelo espaço e pelo arquivo (legenda, ordem e "Mostrar no site" são atualizadas;
  quem enviou não vai, é usuário do outro banco). Os arquivos de `public/images/galeria/` também
  precisam estar no destino — o comando lista cada foto que falta.
- `--from`/`--to` são bancos no mesmo servidor e usuário da conexão `mysql` (ou o nome de uma
  conexão configurada). Os dias da semana precisam ter os mesmos ids nos dois bancos.

## Regras de negócio

- **Valor** = locação + extras × preço do extra + bebidas + mobiliário − desconto. Preço do
  espaço, do extra e dos itens fica congelado na pré-reserva, assim como a base de mesas e
  cadeiras do espaço.
- **Mesas e cadeiras do evento** = base do espaço + Σ (quantidade × mesas/cadeiras por unidade).
  Cada item respeita o máximo por reserva.
- **Horário**: com duração definida no espaço, o início é obrigatório e precisa estar na faixa
  configurada; o fim é calculado. A ocupação continua sendo o dia inteiro (o horário não libera
  o resto do dia nem a quadra vinculada).
- **Ocupação**: cada reserva é também um agendamento (`schedules`) das 00:00 às 23:59:59, em
  status 3 enquanto não paga, 1 confirmada, 0 recusada/cancelada, 4 expirada. Por isso ela
  aparece em Todos os Agendamentos, colide com quadras vinculadas e entra nos Pagamentos. O
  cancelamento genérico de Todos os Agendamentos **não vale** para ela: a tela aponta para a
  reserva social.
- **O hold de 10 minutos das quadras não expira** a pré-reserva. Em análise não há prazo; o
  único prazo automático é o do pagamento (`social:expire-bookings`, a cada 5 minutos).
- **Pagamento**: só uma reserva social por pagamento, no estágio "aguardando pagamento", dentro
  do prazo e pelo valor exato do total. A baixa manual segue o mesmo (sozinha, aprovada, pelo
  total), e uma reserva já paga — online ou manual — não aceita outro pagamento.
- **Dono da reserva**: o sócio (`member_id`), venha ela do app ou do balcão. Por isso a reserva
  do balcão aparece no perfil dele no site, com `origin: "secretaria"`.
- A festa do sócio não o impede de reservar quadra no mesmo dia (salvo quadra vinculada ao
  espaço).
- O espaço social não aparece na agenda de horários das quadras nem em `/api/places/group`.

## Mensagens (e-mail)

Um e-mail por mudança de estágio, todos com o resumo do valor, o horário (quando há) e o total
de mesas e cadeiras: pré-reserva recebida, aprovada
(com prazo), recusada (com motivo), confirmada, expirada e cancelada (com motivo e estorno, se
houve).

## Integrações

- **Vitrine do site (Next.js)**: `GET /api/social-showcase*` (só `api_token`), com a galeria de
  fotos — ver [Galeria de fotos](#galeria-de-fotos-carrossel-do-site).
- **App de locação (Next.js)**: API `/api/social/*` — contrato e prompt em
  [reservas-sociais-prompt-site-locacao.md](../reservas-sociais-prompt-site-locacao.md) (um
  prompt só, com tudo até 19/10/2026: mesas, horário, contato, reserva do balcão e baixa manual).
- **Dois caminhos de busca no site (26/11/2026)**: além de **Local › Calendário** (grupo → espaço →
  `GET /api/social/availability?place_id=&month=`), o site oferece **Calendário › Local**:
  - `GET /api/social/calendar?month=Y-m[&place_group_id=]` → `{month, place_group_id, days: [{date,
    available, total}]}`: quantos espaços sociais ativos estão livres em cada dia;
  - `GET /api/social/availability/day?date=Y-m-d[&place_group_id=]` → `{date, place_group_id,
    places}`: os espaços ativos no formato do `/groups/{group}/places`, com `group: {id, name}` e
    `status` (`available`/`reserved`/`blocked`/`out_of_window`), livres primeiro.
  Mesma autenticação do resto do `/api/social/*` (`api_token:site` + `login_token`); grupo que não
  é social dá 404 `place_not_social`. Prompt:
  [espacos-sociais-calendario-local-prompt.md](../prompts/NextJS/espacos-sociais-calendario-local-prompt.md).
- **Sino do painel**: notificações `social_booking_requested` e `social_booking_contact_overdue`.
- **Rede (Itaú)**: pagamento pelo app e estorno no cancelamento (não para baixa manual).
- **Monitor de Acesso (Externos)**: convidados como liberação pontual.

## Referência técnica

- Resumo para agentes: [docs/resumo-modulos/Espaços Sociais.md](../resumo-modulos/Espa%C3%A7os%20Sociais.md) (e [Quadras.md](../resumo-modulos/Quadras.md), o código compartilhado)
- Serviços: `App\Services\Social\SocialBookingService` (fluxo), `SocialAvailabilityService`
  (calendário e limites), `SocialBookingNotifier` (e-mails), `SocialStaffNotifier` (sino da
  equipe), `SocialCounterBookingService` (reserva completa no balcão);
  `App\Services\ManualPaymentService` (baixa manual); `App\Support\BusinessDays`;
  `AccessResolver::holderIds()`.
- Models: `App\Models\Social\SocialBooking`, `SocialBookingItem`, `SocialBookingGuest`,
  `SocialBeverage`; `Place::conflictingPlaceIds()`.
- Controllers: `Social\SocialBookingController`, `Social\SocialBeverageController`,
  `Api\SocialBookingApiController`; pagamento em `SchedulePaymentController::store` (site) e
  `storeManual` (baixa manual, rota `payment.manual`).
- Galeria: `App\Services\Social\PlacePhotoService` (arquivos, ordem, capa; o GD é do `App\Services\Images\PhotoReencoder`, o mesmo das motos elétricas do SIV),
  `App\Models\Social\PlacePhoto` (`toApi()`), `Social\PlacePhotoController` (painel),
  `Api\SocialShowcaseApiController` (vitrine); tela em
  `resources/views/location/place/partials/gallery.blade.php`; config
  `social_bookings.gallery_root` (vazio = `public/images`; só os testes mudam).
- Comandos: `social:expire-bookings`, `social:contact-reminders`, `social:copy-config` (manual).
- Testes: `tests/Feature/Social/*` (galeria em `PlacePhotoGalleryTest`), `tests/Feature/Payments/ManualPaymentTest.php`,
  `tests/Feature/Rebrand/EspacosSociaisScreensTest.php`, `tests/Unit/BusinessDaysTest.php`.
