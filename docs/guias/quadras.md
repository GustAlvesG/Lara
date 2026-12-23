---
modulo: Quadras
palavras: reserva, agendamento, quadra, horário, agenda, reserva de quadra, pagamento, estorno, baixa manual, cancelar reserva, locais, grupos, modalidade, regra de locação, bloquear horário, conta do site, senha do site, login do sócio, esqueci a senha, CPF duplicado, perfil no site, administrador, dashboards do site, gráficos de vendas, luz da quadra, acender a luz, refletor, renovar luz, bloqueio, evento, luz do evento, acender luz no bloqueio, estender a luz, luz antes do evento, luz depois do evento, horário extra
---

# Quadras — guia de uso

O módulo **Quadras** do Lara cuida das **quadras e espaços esportivos**, reservados por horário. A maior parte das reservas o sócio faz sozinho pelo **site do clube**, com o login dele (CPF e senha). No Lara, a equipe acompanha a agenda, lança reservas no balcão, cancela, dá baixa no que foi pago fora do site, configura locais e regras e resolve problemas de login do sócio no site.

O menu **Quadras** tem as telas Novo Agendamento, Todos os Agendamentos, Contas do site e Locais e Grupos. Cada uma só aparece para quem tem a permissão correspondente.

Até 26/11/2026 este módulo se chamava **Reservas** e juntava também churrasqueiras e salões. Desde então, os espaços sociais têm módulo próprio, **Espaços Sociais** (veja o guia dele). As permissões não mudaram: quem tinha acesso continua tendo. Os pagamentos das reservas (lista, consulta na Rede, estorno e extração) ficam no módulo **Financeiro**, em **Financeiro › Reservas** (desde 13/11/2026).

## Quem faz o quê

Quem libera é a TI ou a Gerência, na tela **Setores** (ou só para uma pessoa, na tela **Usuários**); o coordenador do setor pede a liberação e coloca a equipe no setor pela tela **Meu setor**. A permissão é dada ao setor, e todos do setor passam a ter o acesso.

| Para | Permissão (como aparece na tela Setores) |
|---|---|
| Ver a agenda, lançar reserva de quadra no balcão, ver e cancelar agendamentos | Quadras › Agendamentos (criar, ver e editar) |
| Acender a luz de uma quadra pela agenda, por alguns minutos | Quadras › Acender a luz da quadra pela agenda (além de Agendamentos) |
| Ver a lista de pagamentos e consultar na Rede (tela Financeiro › Reservas) | Financeiro › Reservas: pagamentos (lista, detalhe e extração) |
| Estornar pagamento (quadra ou espaço social) | Financeiro › Reservas: estornar pagamento |
| Marcar como pago o que foi recebido fora do site | Quadras e Espaços Sociais › Baixa manual de pagamento (pago fora da plataforma) |
| Criar e editar grupos, locais e regras de locação | Quadras e Espaços Sociais › Locais, grupos e regras de reserva; bebidas e mobiliário |
| Corrigir conta do sócio no site, gerar senha provisória, cadastrar conta e resolver duplicadas | Quadras › Contas do site: corrigir dados, senha provisória, cadastro manual e duplicadas |
| Tornar o sócio administrador dos dashboards do site (ou voltar para usuário) | Quadras › Contas do site: definir o perfil do sócio no site (usuário ou administrador dos dashboards) — além da de cima |

## Como ler a agenda do dia
<!-- telas: schedule.index -->

A tela **Quadras › Novo Agendamento** mostra a agenda de um dia, agrupada por modalidade (cada grupo de locais). No alto, a faixa verde da quadra traz o dia em letra grande e a **ocupação do dia**, somando todos os locais: o percentual dos horários já reservados, quantos estão **Confirmados**, **Pendentes**, **Livres** e **Bloqueados**, e uma barra (verde = confirmados, laranja = pendentes). Quando há mais de uma modalidade, os botões com o nome de cada uma levam direto a ela.

Cada local aparece num cartão com o preço por horário, a faixa **Ocupação do dia** (uma casinha por horário, na ordem do dia: verde confirmado, amarelo pendente, cinza-escuro bloqueado, claro livre; ao lado, "N/M reservados") e os horários do dia.

- **Trocar o dia:** use as setas ao lado da data, na faixa verde (dia anterior e próximo dia), ou clique na data e escolha no calendário.
- **Buscar:** a barra de busca filtra por local, modalidade ou nome do sócio já agendado.
- **Cores e textos dos horários:** **Livre** (borda tracejada), **Selecionado** (grená), **Confirmado** (verde, com o nome do sócio), **Pendente** (amarelo, com o tempo que está esperando o pagamento), **Bloqueado** (cadeado, com o nome da regra que bloqueou) e **Já passou**.
- Horário que já começou e ainda pode ser vendido aparece com "Em andamento · resta N min" e o valor proporcional.
- Clicar num horário ocupado abre os detalhes daquele agendamento.
- **PDF do dia** (na faixa verde): o botão gera o relatório de ocupação do dia (horário, estado e sócio de cada local) para imprimir.
- **Configurações** (na faixa verde): leva a Locais e Grupos (só para quem tem a permissão de configurar).

Local com o selo "Indisponível nesta data" não tem horário à venda naquele dia. Veja os motivos em Dúvidas comuns.

Espaços sociais (churrasqueiras, salões) não aparecem nesta agenda: eles têm módulo próprio, **Espaços Sociais**, com a agenda do mês.

Nas quadras com luz ligada ao sistema, quem tem a permissão vê também a faixa **Luz da quadra**, para acender a luz por alguns minutos (veja "Acender a luz de uma quadra pela agenda").

## Agendar uma quadra para um sócio no balcão
<!-- telas: schedule.index -->

Na tela **Quadras › Novo Agendamento**:

1. Escolha o dia nas setas ou no calendário da faixa verde, no topo.
2. No cartão do local, clique nos horários **Livres** que o sócio quer. Pode marcar mais de um, mas só de um local por vez (marcar em outro local limpa a seleção).
3. Abaixo dos horários aparece o campo **Sócio (título ou nome)**. Digite a **matrícula** do sócio (mínimo de 5 caracteres). A lista "Pessoas encontradas" mostra todos da matrícula, com a marcação Titular ou Dependente.
4. Clique na pessoa certa. Ela aparece como "Sócio selecionado"; o **X** troca o sócio.
5. Confira o resumo "Reserva para:" (horários e total) e clique em **Confirmar reserva**.

A tela mostra "Agendamento criado com sucesso!". A reserva feita no balcão já nasce **confirmada**, e o sócio recebe o e-mail de confirmação.

## Acender a luz de uma quadra pela agenda
<!-- telas: schedule.index -->

Na tela **Quadras › Novo Agendamento**, o cartão de cada quadra que tem luz ligada ao sistema mostra a faixa **Luz da quadra**, com a situação da luz **agora** (por exemplo "Apagada", "Acesa manualmente até 20:30" ou "Acesa · Reserva até 21:10 · Quadra 1"). A faixa vale para o momento atual, qualquer que seja o dia escolhido na agenda.

1. Em **Minutos**, informe por quanto tempo a luz deve ficar acesa (o campo já vem com 120).
2. Clique em **Acender**.

A tela confirma com "Luz de Quadra 1 acesa até 20:30.". O Home Assistant aplica na próxima consulta ao Lara, o que pode levar alguns instantes. Passado o prazo, a luz volta ao automático (reservas e agendamentos de iluminação).

- **Acender uma quadra já acesa renova o prazo** para a nova minutagem, contada a partir de agora: acesa até 21:00, às 20:00 acender com 30 minutos faz a luz ir até 20:30.
- O prazo nunca passa da meia-noite (23:59).
- O máximo de uma vez é 720 minutos (12 horas).
- O comando vale para o interruptor da quadra: se o mesmo interruptor atende mais de uma quadra, todas acendem.
- Acender pela agenda vence agendamentos de iluminação "Manter desligado" e as faixas "Desliga", até o fim do prazo.

A faixa só aparece para quem tem a permissão **Quadras › Acender a luz da quadra pela agenda**, e só nas quadras com **Switch vinculado** (Quadras › Locais e Grupos › editar o local). Para apagar antes do prazo, use **Desligado** ou **Automático** no cartão do contator, na tela **Home Assistant** (pede a permissão do Home Assistant).

Lançar a reserva no balcão **não registra pagamento**. Se o sócio pagou na secretaria (dinheiro, Pix direto ao clube, maquininha), abra o agendamento e use a **Baixa manual de pagamento** (veja a seção sobre baixa manual).

O valor é sempre recalculado pelo sistema na hora de gravar: horário já começado é cobrado proporcionalmente ao tempo que falta.

## Como funcionam as reservas de quadra feitas pelo site

O sócio reserva quadras pelo **site do clube**, entrando com CPF e senha. Do lado de quem atende no Lara, o que acontece é:

1. Ao escolher os horários, a reserva nasce **Pendente** (aguardando pagamento). Na agenda, o horário fica amarelo com um cronômetro, e o sócio recebe um e-mail com o prazo para pagar.
2. O sócio tem **10 minutos** para pagar no cartão, pelo site (o pagamento é processado pela Rede).
3. Pagou: a reserva vira **Confirmada** e o sócio recebe o e-mail de confirmação com os dados do pagamento.
4. Não pagou em 10 minutos: a reserva **expira** sozinha e o horário volta a ficar livre. Ela continua visível em Todos os Agendamentos com o status Expirada.

Regras que o site aplica e que explicam reclamações comuns:

- O horário só aparece nos dias da semana do grupo e dentro da antecedência configurada.
- Para o próprio dia, a venda respeita a janela de vendas do grupo (horário de início e fim de venda).
- Cada grupo tem um **limite diário** de reservas por sócio.
- Horário em andamento continua à venda, com preço proporcional, até 10 minutos antes do fim.
- O sócio não consegue reservar dois horários que se sobrepõem.

A reserva confirmada também acende a luz da quadra automaticamente, se a quadra tiver o interruptor vinculado (veja o guia do Home Assistant).

## Encontrar um agendamento
<!-- telas: schedule.list -->

A tela **Quadras › Todos os Agendamentos** lista as reservas em qualquer status, inclusive canceladas e expiradas.

- **Buscar sócio:** digite o nome ou o CPF.
- **Filtros:** status (Todos os status, Confirmado, Pendente, Cancelado…), local (Todos os locais) e período (data inicial e final).
- Cada linha mostra o número da reserva, o sócio, o local, a data e o horário, o status (Confirmada, Pendente, Cancelada, Expirada) e o valor.
- **Detalhes** abre a tela **Gestão da reserva** daquele agendamento.

Na Gestão da reserva você vê:

- à esquerda, o **ingresso** da reserva: local, dia, horário, valor, o sócio (título e e-mail) e o carimbo do estado (Reserva confirmada, Pagamento pendente, Reserva cancelada);
- o histórico: **Criado por** (nome do funcionário ou "Via Site"), a última atualização e, se cancelada, quem cancelou, quando e o motivo;
- os **Agendamentos Vinculados**: o mesmo sócio no mesmo dia, para alterar vários de uma vez;
- o botão **Ver pagamento vinculado**, quando há pagamento (para quem tem a permissão de pagamentos);
- a área de cancelamento e a de baixa manual de pagamento.

Se o agendamento é a ocupação de um espaço social (o dia inteiro), a tela avisa "Reserva de espaço social" e oferece **Abrir reserva social**: tudo dessa reserva é feito no módulo Espaços Sociais.

## Cancelar um agendamento de quadra
<!-- telas: schedule.list -->

Abra o agendamento em **Quadras › Todos os Agendamentos › Detalhes** (ou clique no horário ocupado na agenda de Novo Agendamento).

1. Em **Agendamentos Vinculados**, a reserva aberta já vem marcada. Marque também os outros horários do mesmo sócio no mesmo dia, se quiser cancelar todos juntos.
2. Em **Alterar a reserva**, no campo **O que deseja fazer?**, escolha "Cancelar agendamento(s)".
3. Preencha o **Motivo do cancelamento** (obrigatório; vai no e-mail ao sócio).
4. Marque **Confirmo que desejo cancelar permanentemente**.
5. Se a reserva foi feita e paga pelo site, aparece **Solicitar estorno do valor pago (agendamento via site)**. Marque para devolver o valor no cartão do sócio pela Rede.
6. Clique em **Salvar alterações**.

O horário volta a ficar livre e o sócio recebe o e-mail de cancelamento com o motivo e, se houve estorno, o valor devolvido. Se o estorno falhar, o cancelamento continua valendo e o e-mail não promete devolução.

Reserva paga por **baixa manual** não tem estorno pela Rede: a opção não aparece, e a devolução, se houver, é feita fora do Lara.

Agendamento já cancelado não pode ser alterado. Reserva de espaço social não se cancela aqui: use a tela da reserva social.

## Dar baixa manual em pagamento feito fora do site
<!-- telas: schedule.list, schedule.index -->

Use a baixa manual quando o sócio pagou uma reserva de quadra **fora do site**: dinheiro, Pix direto ao clube, cartão na maquininha da secretaria ou transferência. Precisa da permissão de baixa manual.

1. Abra o agendamento (Quadras › Todos os Agendamentos › Detalhes, ou clique no horário na agenda).
2. Na área **Baixa manual de pagamento**, o agendamento aberto já vem marcado. Marque os outros horários do mesmo sócio no mesmo dia que ainda não têm pagamento, se for o caso.
3. Confira o **Valor recebido (R$)**: começa pela soma dos agendamentos marcados e pode ser ajustado.
4. Escolha a **Forma de pagamento**, informe **Pago em** (data e hora; não pode ser no futuro) e, se quiser, o **Comprovante / observação** (ex.: ID do Pix, número do recibo).
5. Clique em **Marcar como pago** e confirme.

O que acontece:

- É criado um pagamento marcado como "Baixa manual", com o nome de quem registrou. Ele aparece em **Financeiro › Reservas** e no **Caixa** de quem registrou.
- Agendamento **pendente** passa a **confirmado** e o sócio recebe o e-mail de confirmação. Agendamento já confirmado (lançado no balcão) só ganha o pagamento.

A baixa é recusada para agendamento que já tem pagamento, que está cancelado ou expirado, ou quando os agendamentos marcados são de sócios diferentes.

## Consultar pagamentos e fazer estorno
<!-- telas: payment.index -->

Mudou para o módulo **Financeiro** em 13/11/2026: a antiga tela **Reservas › Pagamentos** agora é **Financeiro › Reservas**, com os mesmos filtros, a extração em CSV, a consulta na Rede e o botão **Estornar Pagamento**. O passo a passo está no guia do Financeiro, em "Pagamentos das reservas e estorno". Links e favoritos antigos levam para a tela nova.

O estorno por essa tela devolve o dinheiro, mas **não cancela** a reserva. Para cancelar e estornar juntos, use o cancelamento no agendamento (quadra) ou na reserva social.

## Configurar um grupo de locais (modalidade)
<!-- telas: place-group.index -->

A tela **Quadras › Locais e Grupos** mostra os grupos esportivos (as modalidades) em cartões (nome, tipo, quantidade de locais e preço a partir de). **Novo grupo** cria um; clicar no cartão abre o grupo, com os dados, os **Locais** e as **Regras de locação**.

No formulário do grupo:

- **Nome do Grupo** e **Tipo de Espaço**: **Esportiva** (reserva por horário, paga na hora). Grupo do tipo **Social** vai para Espaços Sociais › Locais e Grupos (veja o guia de Espaços Sociais).
- **Horário de Agendamento** (Abertura e Fechamento), **Janela de Vendas (App)** (Início e Fim da venda para o próprio dia), **Duração** de cada horário e **Limite Diário** de reservas por sócio.
- **Ant. Mín. (d)** e **Ant. Máx. (d)**: com quantos dias de antecedência o sócio pode reservar. Os dois em 0 liberam só o dia de hoje.
- **Disponibilidade Semanal**: os dias em que o grupo funciona.
- **Mídia e Design**: **Imagem vertical** e **Imagem horizontal**, por arquivo (JPG, PNG, WEBP ou GIF) ou por link (Usar link).

Clique em **Enviar** para salvar.

Os grupos do tipo **Social** (churrasqueiras, salões) não aparecem nesta lista: ficam em **Espaços Sociais › Locais e Grupos**. Ao trocar o tipo de um grupo, ele passa para a lista do outro módulo.

## Cadastrar ou editar um local (quadra)
<!-- telas: place-group.index -->

Em **Quadras › Locais e Grupos**, abra o grupo e use **Novo local**, ou **Editar** no cartão do local. O lixo exclui o local.

- **Nome do Local**, **Status** (Ativo ou Inativo) e **Preço** (por horário).
- **Não pode ser usado no mesmo dia que**: marque os locais em conflito (segure Ctrl para marcar mais de um). Vale nos dois sentidos: uma reserva ativa em um ocupa o outro no dia. Serve para espaço combinado (ex.: "Sauna + Tênis") e para salão que ocupa uma quadra.
- **Switch vinculado** (o interruptor da luz; só quem tem a permissão do Home Assistant altera) e **Permitir que o sócio acenda a luz pelo aplicativo** (autoatendimento de iluminação).
- **Imagem do espaço**, por arquivo ou link.

Clique em **Enviar** (novo) ou **Atualizar** (edição).

## Bloquear ou liberar horários com regras de locação
<!-- telas: place-group.index -->

Para fechar uma quadra num evento, numa manutenção ou num feriado, ou para abrir horários extras, use as regras de locação. Em **Quadras › Locais e Grupos**, abra o grupo e clique em **Nova regra** (a tela mudou em 23/12/2026: tudo numa página só, com um resumo ao lado).

1. **O que a regra faz**: **Bloquear horários** (ninguém reserva no período) ou **Abrir horários extras** (libera horários fora da grade da modalidade).
2. **Nome**: aparece no horário bloqueado da agenda (ex.: "Torneio de Natal") e, se as luzes acenderem, no Home Assistant.
3. **Quando**:
   - **De** (obrigatório) e **Até**. **Só neste dia** copia a data de início; **Sem data final** deixa a regra valendo sem fim.
   - **Dias da semana**: clique nos dias, ou use **Todos**, **Seg a sex** e **Fim de semana**.
   - **Horário**: **Das** e **Às**, ou marque **O dia inteiro**. O término precisa ser depois do início, no mesmo dia.
4. **Quadras**: clique nas quadras (ou em **Marcar todas**). A lâmpada ao lado do nome mostra que a quadra tem luz no Home Assistant.
5. **Luzes das quadras** (só no bloqueio): veja a seção abaixo.
6. Confira a frase do **Resumo** (ex.: "Bloqueia Quadra 1 e Quadra 2, das 18:00 às 22:00, aos sábados e domingos, de 24/12/2026 a 26/12/2026.") e clique em **Criar regra** (ou **Salvar alterações**).

Se faltar alguma coisa, o Lara marca o campo em vermelho e nada do que você preencheu se perde.

Na agenda, os horários atingidos por um bloqueio aparecem como **Bloqueado**, com o nome da regra. Para bloquear um dia de espaço social, veja o guia de Espaços Sociais.

As regras ficam na área **Regras de locação** do grupo, em cartões: **Bloqueio** ou **Horário extra**, e **Vigente**, **Agendada** (começa depois de hoje) ou **Encerrada**. As encerradas ficam recolhidas em **Encerradas**. Use **Editar** ou a lixeira para excluir. Bloquear não cancela reservas já feitas: confira a agenda e cancele à parte o que for preciso.

### Acender as luzes durante um bloqueio
<!-- telas: place-group.index -->

Bloqueio costuma ser evento, e evento precisa de luz. Ao criar um bloqueio, a tela pergunta **Acender as luzes durante o bloqueio?**:

- **Sim, acender**: escolha o **Horário da luz**:
  - **Mesmo horário do bloqueio**: a luz acende quando o bloqueio começa e apaga quando ele termina.
  - **Estender a luz**: para acender antes ou apagar depois do bloqueio. Use os atalhos **Acender antes do início** e **Apagar depois do fim** (Na hora, 15 min, 30 min, 1h) ou digite a hora em **Acender às** e **Apagar às**. Exemplo: bloqueio das 18:00 às 20:00, luz das 17:00 às 20:15 (1h antes e 15 min depois). Se depois você mudar o horário do bloqueio, a luz vai junto e continua com a mesma folga.
  - No bloqueio do **dia inteiro** não há atalho: digite a hora de acender e de apagar.

  O Lara cria no **Home Assistant** um agendamento "Por horário" chamado **Bloqueio: \<nome da regra\>**, com as mesmas datas, os mesmos dias e as luzes das quadras marcadas. Apagar depois da meia-noite vale para a madrugada seguinte.
- **Não**: a luz continua seguindo só as reservas e os agendamentos.

A pergunta só aparece para quem tem a permissão **Home Assistant** ou **Quadras › Acender a luz da quadra pela agenda**, e só quando alguma quadra marcada tem luz cadastrada. Quem não tem essas permissões cria o bloqueio normalmente; para acender as luzes junto, peça a quem tem.

O agendamento acompanha a regra: editar a regra (datas, dias, quadras, horário da luz) muda o agendamento, e excluir a regra ou trocá-la para **Abrir horários extras** apaga o agendamento. No cartão da regra, o selo **Luz 18:00–22:00** mostra que ela acende as luzes. No painel do Home Assistant, o agendamento aparece com o selo **Da regra de locação**.

## Resolver "esqueci a senha" do site do clube
<!-- telas: site-accounts.index -->

O sócio entra no site do clube com o **CPF** e uma senha. Quando ele esquece a senha, a equipe gera uma senha provisória em **Quadras › Contas do site**.

1. Busque a conta por CPF, matrícula, nome ou e-mail e clique no nome.
2. **Confirme quem é a pessoa** antes de continuar (balcão ou telefone).
3. Na área **Senha**, clique em **Gerar senha provisória** e confirme.
4. A senha aparece **uma vez só**, em destaque ("anote agora — ela não aparece de novo"). São 8 letras e números minúsculos, sem caracteres que se confundem.
5. Passe a senha para a pessoa. Ela entra no site com o CPF e essa senha e troca por uma dela em "Alterar senha".

A senha anterior deixa de valer na hora. Conta desativada não recebe senha: reative antes.

Tudo o que a equipe faz fica na área **Histórico** da conta (quem fez e quando). A senha nunca é guardada no histórico.

## Resolver "meu login não entra" ou "meu e-mail está errado"
<!-- telas: site-accounts.index -->

Em **Quadras › Contas do site**, abra a conta do sócio. A área **Diagnóstico** aponta o que costuma explicar o problema:

- **CPF com mais de uma conta ativa:** o login entra só na conta mais antiga. Se a senha que a pessoa usa é a da outra conta, ela não entra. Desative a conta errada (veja a seção sobre contas duplicadas).
- **Sem sócio de título ativo no MultiClubes:** o site pode recusar reservas. Confira a situação do título no MultiClubes.
- **Matrícula diferente** entre a conta e o MultiClubes.
- **Conta sem e-mail:** os avisos de reserva e de torneio não chegam.
- **Senha no formato antigo:** é convertida no próximo login certo; se a pessoa não lembra, gere uma provisória.
- Uma tabela mostra as diferenças de nome, e-mail e telefone entre a conta e o MultiClubes.

Para corrigir:

- **E-mail e telefone:** edite os campos e clique em **Salvar**.
- **Trazer do MultiClubes:** copia nome, e-mail e telefone do cadastro oficial. O que estiver vazio no MultiClubes não apaga o que está na conta.

## Cadastrar a conta do site para um sócio
<!-- telas: site-accounts.index -->

Quando o sócio não consegue criar a conta pelo site, a equipe cria em **Quadras › Contas do site**.

1. Abra **Cadastrar conta para um sócio**.
2. Informe o **CPF** e a **Matrícula (título)**.
3. Clique em **Cadastrar**.

A pessoa precisa ser sócia de título ativo no MultiClubes: nome, nascimento, e-mail e telefone vêm de lá. O Lara gera uma **senha provisória**, que aparece uma vez na tela da conta; passe para a pessoa, que entra com o CPF e troca a senha no site.

CPF que já tem conta (mesmo desativada) é recusado: abra a conta existente para corrigir.

## Resolver conta duplicada do sócio no site
<!-- telas: site-accounts.index -->

Em **Quadras › Contas do site**, um aviso no topo conta os CPFs com mais de uma conta ativa ("o login entra só na mais antiga"). Clique em **Ver as duplicadas**, ou marque **Só duplicadas** na busca. Na lista, as contas trazem os selos *desativada*, *CPF duplicado* e *sem e-mail*.

Abra uma das contas. A área **Contas com este CPF** mostra cada conta com a data de criação, o e-mail, o que está ligado a ela (reservas, espaços sociais, inscrições em torneios, iluminação) e qual delas **o login usa**.

1. Decida qual conta fica (normalmente a que o login usa e tem as reservas).
2. Abra a conta errada, escreva o **Motivo** e clique em **Desativar esta**.

A conta desativada sai do login, mas reservas e inscrições ligadas a ela continuam guardadas. Só dá para desativar quando o CPF tem outra conta ativa. Para desfazer, abra a conta desativada e clique em **Reativar** — o que só é possível se o CPF não tiver outra conta ativa.

## Dar acesso aos dashboards do site
<!-- telas: site-accounts.index -->

O site do clube tem uma área de **dashboards** (gráficos das vendas de ingressos por evento). Quem entra nela é o sócio com perfil **Administrador**, usando o mesmo CPF e senha do site. Todo sócio nasce com perfil **Usuário**, que não vê os dashboards.

1. Em **Quadras › Contas do site**, busque a conta da pessoa e clique no nome.
2. Na área **Perfil no site**, escolha **Administrador** em **Perfil**.
3. Clique em **Salvar perfil** e confirme ("Tornar esta conta administradora?").

Para tirar o acesso, escolha **Usuário** e salve. A troca vale **na hora**, inclusive para quem já está logado no site: na próxima tela que abrir, a pessoa vê "sem acesso".

- Na lista, as contas administradoras têm o selo *administrador*; marque **Só administradores** na busca para ver todas de uma vez.
- A troca de perfil fica no **Histórico** da conta ("trocou o perfil no site", de qual para qual).
- Conta desativada não pode virar administradora. Se o CPF tem duas contas, o perfil que vale é o da conta que o login usa.
- Trocar o perfil pede uma permissão própria (veja "Quem faz o quê"). Quem só cuida das contas vê o perfil atual, mas não o botão **Salvar perfil**.

## Dúvidas comuns

### Por que o local aparece "Indisponível nesta data"?
<!-- telas: schedule.index -->

Na agenda de **Quadras › Novo Agendamento**, o local fica sem horários quando:

- o grupo não funciona naquele dia da semana (Disponibilidade Semanal);
- a data está fora da antecedência mínima ou máxima do grupo — no grupo esportivo, antecedência mínima e máxima em 0 liberam só o dia de hoje;
- é hoje e a hora atual está fora da **Janela de Vendas** do grupo;
- todos os horários de hoje já passaram (a venda de cada horário fecha 10 minutos antes do fim).

Ajustes no grupo são feitos em Quadras › Locais e Grupos, por quem tem a permissão de configurar.

### O que significa "Horário colide com outro agendamento."?
<!-- telas: schedule.index -->

Algum dos horários escolhidos foi ocupado entre a hora em que a agenda abriu e a hora da confirmação (por exemplo, um sócio reservou pelo site), ou o sócio escolhido já tem reserva nesse horário. Recarregue a agenda e escolha outro horário. Na grade, um horário ocupado por um espaço vinculado aparece como "Espaço bloqueado por reserva em …" — é o caso de salão ou espaço social marcado como "Não pode ser usado no mesmo dia que" a quadra.

### O que significa "Horário inválido para o local selecionado."?
<!-- telas: schedule.index -->

O horário deixou de estar à venda: passou do limite de venda do dia, saiu da janela de vendas ou foi bloqueado por uma regra de locação. Recarregue a agenda em Quadras › Novo Agendamento e escolha um horário que ainda aparece como Livre.

### Por que o horário custa menos que o preço da quadra?
<!-- telas: schedule.index -->

Horário que já começou continua à venda e é cobrado proporcionalmente ao tempo que falta, minuto a minuto. Exemplo: na quadra de R$ 100 das 20:00 às 21:00, às 20:30 o horário custa R$ 50. Na agenda ele aparece com "Em andamento · resta N min", o valor e a porcentagem. A venda fecha 10 minutos antes do fim.

### Não encontro o sócio na busca da agenda
<!-- telas: schedule.index, social-booking.index -->

A busca procura pela **matrícula** exata do título no MultiClubes, e só começa com 5 caracteres ou mais. Busca por nome não funciona. Se aparecer "Nenhuma pessoa encontrada com esses dados.", confira a matrícula; títulos de alguns tipos não aparecem. Na pré-reserva de espaço social, se o sistema mostrar "Não foi possível identificar o sócio no MultiClubes.", escolha a pessoa de novo na lista.

### A reserva que o sócio fez no site sumiu
<!-- telas: schedule.list -->

Reserva feita no site e não paga em 10 minutos **expira**, e o horário volta a ficar livre. Procure em **Quadras › Todos os Agendamentos** com o status Expirado (ou Todos os status): ela continua lá. Se o sócio diz que pagou, confira em **Financeiro › Reservas**.

### Por que não aparece a opção de estorno ao cancelar?
<!-- telas: schedule.list -->

"Solicitar estorno do valor pago (Agendamento via Site)" só aparece quando a reserva foi feita e paga pelo site, com cartão. Não aparece em reserva lançada no balcão, em reserva ainda pendente nem em reserva paga por baixa manual — nesse caso, a devolução é feita fora do Lara.

### Mensagens da baixa manual de pagamento
<!-- telas: schedule.list, social-booking.index -->

- "Este agendamento já tem pagamento registrado." — já existe pagamento (do site ou outra baixa); confira em Ver Pagamento Vinculado.
- "Agendamento cancelado ou expirado não recebe baixa de pagamento."
- "Uma baixa é de um sócio só: os agendamentos escolhidos são de sócios diferentes."
- "A data do pagamento não pode estar no futuro." — corrija o campo Pago em.
- "Escolha a forma em que o pagamento foi recebido."
- "Só a reserva de espaço social aprovada (aguardando pagamento) recebe baixa: aprove antes, para fixar o valor."
- "Reserva de espaço social: o valor da baixa tem de ser o total aprovado."

### Mensagens de Contas do site
<!-- telas: site-accounts.index -->

- "Este CPF já tem conta no site…: abra a conta para corrigir." — busque pelo CPF e abra a conta existente.
- "Não há sócio de título ativo no MultiClubes com este CPF e esta matrícula." — confira CPF, matrícula e a situação do título.
- "Esta conta está desativada: reative antes de gerar senha."
- "Só dá para desativar quando o CPF tem outra conta ativa: esta é a única, e a pessoa ficaria sem login."
- "O CPF já tem uma conta ativa: desative aquela antes, para não voltar a duplicar." — aparece ao tentar reativar.
- "Não foi possível consultar o MultiClubes agora." — tente de novo mais tarde.
- "Esta conta está desativada: reative antes de torná-la administradora." — aparece ao trocar o perfil no site.

### Onde foram parar os espaços sociais e o menu Reservas?
<!-- telas: schedule.index -->

Desde 26/11/2026, o antigo menu **Reservas** virou dois módulos: **Quadras** (este) e **Espaços Sociais** (churrasqueiras e salões, com a agenda do mês, a lista de reservas, as bebidas e mobiliário e os grupos sociais). As telas, os botões e as permissões continuam os mesmos; só mudou onde elas ficam no menu. Links e favoritos antigos continuam abrindo a mesma tela.

### Por que não vejo uma das telas de Quadras no menu?
Cada tela do módulo depende de uma permissão (veja "Quem faz o quê"). Fale com o coordenador do seu setor: ele coloca você num setor que já tem a permissão (tela **Meu setor**) ou pede à TI ou à Gerência que a liberem (tela **Setores**).
