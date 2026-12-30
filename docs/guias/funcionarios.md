---
modulo: Funcionários
palavras: funcionário, colaborador, RH, recursos humanos, cadastro de funcionário, matrícula, CPF, setor, cargo, admissão, rescisão, desligamento, demissão, férias, afastamento, licença, planilha, importar, excluir funcionário, restaurar, apto, bloqueado, escala, escala de trabalho, montar escala, publicar escala, turno, folga, plantão, 5x2, 12x36, compensação semanal, administrativo, 8h30, modelo de trabalho, sexo, jornada, 42 horas, 8h24, intervalo, domingo, feriado, minha escala, regras da escala, compensação, compensação semanal, 8h30, banco de horas semanal, filtrar escala, filtro por função, cargo, modalidade, marcar compensação, ajuste de saída, pdf da escala, formato do pdf, folha individual, escala por turno, mês em uma página, ciência da escala, totais do mês, total de folgas, domingos trabalhados, imprimir escala, mural, limpar a escala, apagar escala, zerar escala, semana que vira o mês, virada do mês, dezembro e janeiro, digitar horários, método manual, entrada e saída, horário manual, sem turno, intervalo por setor, intervalo de 1h30, almoço, refeição, horário de almoço, enviar ao RH, aprovar escala, aprovação do RH, devolver escala, escala devolvida, retirar o envio, aguardando o RH, escala travada, cargo de confiança, horário livre, gerente fora da escala, rascunho, rascunhos, guardar rascunho, mais de uma opção de escala, prévia, prévia em pdf, ver antes de enviar, máximo de folgas, três folgas, folga concedida, folga do clube, ponte, emenda de feriado, semana vazia, folga a mais, limite de horas por setor, setor de 36 horas
---

# Funcionários — guia de uso

O módulo **Funcionários** é o cadastro de quem trabalha no clube, mantido pelo RH: matrícula, nome, CPF, setor, cargo, admissão e, quando for o caso, rescisão, férias e afastamentos.

Esse cadastro é o que **confirma quem é funcionário** em dois lugares do Lara: no **pedido de carro de aplicativo** pelo WhatsApp (a portaria vê se quem pediu é funcionário apto) e na **frota** do SIV (só funcionário apto retira veículo da empresa). Funcionário desligado, de férias ou afastado fica **bloqueado** nesses dois lugares enquanto a situação valer.

O módulo também tem as **Escalas**: cada setor monta a escala de trabalho do mês dos seus funcionários, e o Lara confere as regras da jornada, e o setor envia ao RH: a escala só é publicada quando o RH aprova (veja "Montar a escala do mês" e "Enviar ao RH, aprovar e alterar a escala").

Funcionário não é o mesmo que usuário do Lara. Os dois só são tratados como a mesma pessoa quando a **matrícula** do usuário é igual à do funcionário; nesse caso, o setor do funcionário também passa a valer para o usuário.

## Quem faz o quê

| Para | Permissão (como aparece na tela Setores) |
|---|---|
| Ver a lista, cadastrar, editar, desligar, registrar férias e afastamentos, excluir, restaurar e importar planilha (**Funcionários**) | Funcionários › Cadastro de funcionários, férias, afastamentos e importação por planilha |
| Cadastrar os turnos e montar a escala do **próprio setor** (**Escalas**) | Funcionários › Escala: montar a escala do próprio setor (turnos, dias e padrões) |
| **Enviar ao RH** a escala do **próprio setor** (e retirar o envio) | Funcionários › Escala: enviar a escala do próprio setor ao RH para aprovação (e retirar o envio) |
| **Aprovar** (publicar) ou **devolver** as escalas enviadas (o RH) | Funcionários › Escala: aprovar (publicar) ou devolver ao setor as escalas enviadas ao RH |
| Ver as escalas de **todos** os setores (normalmente o RH) | Funcionários › Escala: ver as escalas de todos os setores (e montar, enviar ou aprovar, com as permissões acima) |
| Cadastrar os limites da jornada, os feriados e as folgas concedidas pelo clube (**Regras da Escala**) | Funcionários › Escala: limites de jornada com vigência e feriados |

Quem libera é a TI ou a Gerência, na tela **Setores** (ou só para uma pessoa, na tela **Usuários**); o coordenador do setor pede a liberação e coloca a equipe no setor pela tela **Meu setor** — normalmente ela fica com o RH. Toda a tela Funcionários depende da primeira permissão; sem ela, o item não aparece no menu. As Escalas são separadas: quem monta a escala do setor não precisa ver o cadastro de funcionários. Quem não tem a permissão continua sendo conferido pelo cadastro (no carro de aplicativo e na frota), só não vê nem altera os dados.

## Consultar a lista de funcionários
<!-- telas: employees.index -->

A tela **Funcionários** ("Quem trabalha no clube") lista os funcionários com **Nome** (e cargo), **Matrícula**, **CPF**, **Setor**, **Usuário** (o usuário do Lara com a mesma matrícula, se houver), **Situação** e **Ações**.

Para filtrar:

- **Buscar por nome, matrícula ou CPF**;
- o setor (**Todos os setores** ou um setor específico);
- a situação: **Todos (sem os excluídos)**, **Aptos**, **De férias ou afastados**, **Desligados** ou **Excluídos**.

A coluna **Situação** mostra **Apto** ou o motivo do bloqueio: "Desligado em dd/mm/aaaa", "Férias até dd/mm/aaaa", "Férias (sem data de retorno)", "Afastamento até dd/mm/aaaa", "Afastamento (sem data de retorno)" ou "Cadastro excluído".

Clique em **Abrir a ficha** para ver e editar o funcionário. Se a busca não trouxer nada, aparece "Nenhum funcionário com esses filtros." com o atalho **Limpar a busca**.

## Cadastrar um funcionário
<!-- telas: employees.index -->

Na tela **Funcionários**, clique em **Novo funcionário**. O formulário cadastra um por vez (para vários, veja a importação por planilha).

1. **Matrícula** (obrigatória): até 20 caracteres, só letras, números, ponto e hífen. Se um usuário do Lara tiver a mesma matrícula, ele é este funcionário e entra no setor dele.
2. **CPF** (obrigatório): com ou sem pontos; o Lara confere os dígitos e guarda só os números.
3. **Nome completo** (obrigatório). No pedido de carro de aplicativo, a pessoa é conferida pelo **primeiro nome**, então escreva o nome como ela se apresenta.
4. **Setor** (obrigatório): um dos setores cadastrados na tela Setores.
5. **Modelo de trabalho** (obrigatório): **5x2** ou **12x36**. É ele que decide as regras da escala da pessoa.
6. **Sexo** (obrigatório): **Masculino** ou **Feminino**. Na escala, funcionárias têm 2 domingos de folga no mês.
7. **Cargo** e **Data de admissão** (opcionais).
   Marque **Cargo de confiança** em quem tem horário livre: a pessoa fica de fora das escalas e o **Modelo de trabalho** deixa de ser obrigatório.
8. Clique em **Cadastrar**. Aparece "Funcionário Fulano cadastrado.", com o aviso de quando um usuário entrou no setor.

### Cargo de confiança

Quem tem cargo de confiança tem horário livre e **não aparece nas escalas** do setor. Marque ou desmarque na ficha (**Abrir a ficha**, quadro **Cadastro**, caixa **Cargo de confiança**, **Salvar**) ou pela planilha. A lista mostra o selo **Cargo de confiança**, e o filtro de situação **Cargo de confiança** traz só essas pessoas. Marcar não apaga nada: as escalas já publicadas continuam como estavam, e os dias de um rascunho em andamento voltam se você desmarcar. Carro de aplicativo e frota não mudam.

### Compensação semanal de uma pessoa

Quando só parte do setor tem o acordo de compensação (por exemplo, o administrativo do Comercial, de 08:00 às 17:30 com 1h de almoço = 8h30), marque a caixa **Compensação semanal** na ficha de cada uma dessas pessoas (**Abrir a ficha**, quadro **Cadastro**, **Salvar**). Só elas podem passar de 8h24 no dia (até 10h24); o resto do setor continua em 8h24. A semana de todos segue em 42 horas: com 4 dias de 8h30, o quinto é de 8h00 (08:00 às 17:00). Vale só para quem é **5x2**. Na escala, essas pessoas aparecem com **comp.** ao lado do nome. Se o setor inteiro compensa, marque o setor em **Regras da Escala**.

### O setor do funcionário leva o usuário junto

Quando existe um usuário do Lara com a mesma matrícula, ele é **colocado no setor do funcionário** como colaborador — ao cadastrar, ao trocar setor ou matrícula, ao restaurar e ao importar planilha. A regra **só acrescenta**: trocar o funcionário de setor não tira o usuário do setor antigo (tire na tela Setores, se for o caso), e quem já estava no setor mantém o papel. Funcionário desligado ou excluído não leva ninguém a setor nenhum. Cuidado: setor dá acesso a telas do Lara.

## Completar modelo de trabalho e sexo de vários funcionários
<!-- telas: employees.index -->

Quem foi cadastrado antes das Escalas não tem **Modelo de trabalho** nem **Sexo**, e sem os dois a escala da pessoa não publica. Enquanto faltar alguém, a tela **Funcionários** mostra o aviso "N funcionários ativos estão sem modelo de trabalho ou sexo" com o atalho **Completar em lote** (também no botão **Completar modelo e sexo**, no alto da tela).

1. Na tela **Completar modelo de trabalho e sexo**, a lista começa em **Só os incompletos**. Para conferir todo mundo, escolha **Todos os ativos**. Dá para filtrar por setor e buscar por nome ou matrícula.
2. Em cada linha, clique em **5x2** ou **12x36** e em **Masculino** ou **Feminino**. A linha mudada ganha uma faixa grená à esquerda, e o rodapé conta quantos funcionários mudaram.
3. Atalho: filtre um setor e clique em **Preencher os vazios desta página com: 5x2** (ou **12x36**). O modelo vai para quem ainda não tem; quem já tem não muda. Depois ajuste um por um, se precisar.
4. Clique em **Salvar as mudanças** no rodapé. Aparece "N funcionários atualizados.". Como a lista mostra só os incompletos, quem ficou completo sai dela.

A tela mostra até 100 funcionários por página: salve antes de trocar de página (o navegador avisa se você tentar sair com mudanças não salvas). Nada é apagado por esta tela; para trocar um valor, clique na outra opção.

## Importar vários funcionários por planilha
<!-- telas: employees.index -->

Na tela **Funcionários**, clique em **Novo funcionário** e use o bloco **Importar por planilha**.

1. Clique em **Baixar modelo** e preencha uma linha por funcionário (apague a linha de exemplo). Não altere nem remova as colunas do cabeçalho.
2. Colunas: **Matrícula**, **Nome**, **CPF** e **Setor** (obrigatórias), **Cargo**, **Data de admissão** (dd/mm/aaaa), **Modelo de trabalho** (5x2 ou 12x36), **Sexo** (M, F, Masculino ou Feminino) e **Cargo de confiança** (Sim ou Não), opcionais na planilha. Quem foi cadastrado antes das Escalas não tem modelo de trabalho e sexo: complete pela planilha ou pela ficha.
3. Em **Arquivo .xlsx**, escolha o arquivo e clique em **Importar**.

Regras:

- **A matrícula é a chave**: matrícula nova cadastra; matrícula que já existe **atualiza** o funcionário. Célula opcional em branco não apaga o que já estava gravado.
- O **setor** é escrito pelo nome e precisa já existir na tela Setores (a planilha não cria setor).
- O CPF pode vir com ou sem máscara; zeros à esquerda cortados pelo Excel são recompostos.
- **Tudo-ou-nada**: havendo qualquer erro, nada é gravado. A tela mostra "N problema(s) encontrado(s) — nenhum registro foi importado:" com a lista de erros e o número da linha. Corrija e envie de novo.
- Matrícula ou CPF repetidos no próprio arquivo, CPF de outro funcionário ativo e matrícula de funcionário **excluído** são erros.
- Rescisão, férias e afastamento **não** entram pela planilha: são registrados na ficha de cada um.

## Registrar férias ou afastamento
<!-- telas: employees.index -->

Na tela **Funcionários**, procure a pessoa e clique em **Abrir a ficha**. No quadro **Férias e afastamentos**:

1. **Tipo**: **Férias** ou **Afastamento**.
2. **Início** (obrigatório).
3. **Fim (opcional)**: deixar em branco registra um período **em aberto**, que vale até alguém informar o fim.
4. **Observação** (opcional).
5. Clique em **Registrar**.

**Enquanto o período vale, o funcionário fica bloqueado**: não consegue pedir carro de aplicativo como funcionário (a portaria vê "Funcionário bloqueado") nem retirar veículo da frota. A lista mostra o período com a marca **Vigente** e a coluna Situação passa a mostrar, por exemplo, "Férias até 15/11/2026".

A tabela da ficha lista **Tipo**, **Início**, **Fim** (ou "Em aberto"), **Observação** e o botão **Remover** (pede confirmação). Para encerrar um afastamento em aberto, remova o registro e registre de novo com a data de fim.

## Desligar um funcionário (rescisão)
<!-- telas: employees.index -->

Para quem saiu da empresa, o caminho é **registrar a rescisão**, não excluir. Na tela **Funcionários**, abra a ficha (**Abrir a ficha**) e, no quadro **Cadastro**:

1. Preencha **Rescisão** com a data de desligamento.
2. Preencha **Motivo da rescisão** (ex.: "Pedido de demissão", "dispensa").
3. Clique em **Salvar**. Aparece "Cadastro de Fulano atualizado.".

A partir da data de rescisão, o funcionário não pede carro de aplicativo nem dirige a frota, e a Situação passa a "Desligado em dd/mm/aaaa". Rescisão com **data futura** (aviso prévio) só bloqueia quando a data chega. O histórico do funcionário é mantido.

Para desfazer, apague a data de **Rescisão** e salve — limpar a data limpa o motivo junto.

No mesmo quadro **Cadastro** dá para corrigir matrícula, CPF, nome, setor, modelo de trabalho, sexo, cargo e data de admissão. A ficha mostra ainda o **Usuário do painel** de mesma matrícula (ou "Nenhum"), a **Origem do cadastro** e a **Estrutura no espelho de ponto**.

## Excluir ou restaurar um funcionário
<!-- telas: employees.index -->

Na ficha do funcionário (tela **Funcionários** › **Abrir a ficha**), o botão **Excluir** (com confirmação) tira o funcionário das listas e da conferência de carro de aplicativo e frota, mas **guarda o histórico** (banco de horas, viagens, pedidos de carro). Para quem saiu da empresa, prefira registrar a rescisão.

Aparece "Funcionário Fulano excluído. Ele deixa de valer para carro de aplicativo e frota; dá para restaurar pelo filtro \"Excluídos\"."

Para **restaurar**: na lista, escolha a situação **Excluídos**, abra a ficha e clique em **Restaurar**. A ficha do excluído avisa: "Este cadastro foi excluído e não vale para carro de aplicativo nem para a frota. Restaurar traz tudo de volta." Não existe exclusão definitiva.

Um funcionário excluído continua ocupando a matrícula: para trazê-lo de volta, restaure — não cadastre de novo. Um setor que tenha funcionários (mesmo excluídos) não pode ser apagado na tela Setores.

## Cadastrar os turnos do setor
<!-- telas: work-schedules.index -->

Antes da primeira escala, o setor cadastra os seus turnos (ou digita os horários de cada um: veja **Digitar os horários**, em Montar a escala do mês). Na tela **Escalas**, clique em **Turnos** (ou, dentro de uma escala, em **Turnos do setor**):

1. Escolha o **Setor** (aparecem só os seus).
2. Preencha **Nome** (ex.: "Manhã"), **Sigla na grade** (até 4 letras, ex.: "M"), **Entrada** e **Saída**.
3. Clique em **Cadastrar**.

**Não cadastre o intervalo de refeição**: o Lara desconta sozinho. Acima de 6 horas entre entrada e saída, desconta 1 hora; de 4 a 6 horas, 15 minutos. Exemplos: 5x2 das 07:00 às 16:24 (8h24 de trabalho + 1h de intervalo); 12x36 das 07:00 às 19:00. Saída antes da entrada é um turno que passa da meia-noite.

Na lista dá para mudar nome, sigla, horários e **Ativo**, e clicar em **Salvar**. Dias já marcados na escala mantêm o horário antigo: marque o dia de novo para usar o novo. O botão **Excluir** de um turno já usado o deixa **inativo** (some da grade para dias novos).

## Montar a escala do mês
<!-- telas: work-schedules.index -->

Na tela **Escalas**, escolha o **Mês** e clique em **Ver**. A lista mostra os seus setores e a situação da escala: **Ainda não montada**, **Rascunho**, **Aguardando o RH**, **Publicada** ou **Alterada, não publicada** (com o selo **Devolvida pelo RH** quando o RH devolveu; passe o mouse para ler o motivo). Clique em **Montar** (ou **Abrir**). Se a escala já tem versão publicada, ao lado de **Abrir** aparece **Visualizar**: ele abre a versão publicada mais recente numa nova guia, de onde sai o **PDF**.

A grade tem um funcionário por linha e um dia por coluna. Cada turno tem uma cor, e cada dia de trabalho mostra, em letra pequena, a **entrada em cima e a saída embaixo** (passe o mouse para ver o nome e a sigla do turno). O dia de folga aparece escrito **folga**, com contorno tracejado. Fim de semana fica com fundo cinza, feriado com fundo amarelo claro e um ponto amarelo no número do dia, e hoje aparece destacado. Dia antes da admissão ou depois da rescisão fica listrado e não se marca. Depois de cada domingo, a coluna **Sem.** mostra o **total de horas da semana, de segunda a domingo**, já contando os dias do mês vizinho quando a semana vira o mês; no 5x2 o número fica vermelho se passar do limite da semana (42 horas). A coluna **Mês**, que só o coordenador do setor e o RH veem, soma as horas de trabalho e os dias, e mostra quantas **folgas** e quantos **domingos trabalhados** cada um tem (férias e afastamento não contam como folga), e a linha **Trabalhando no dia**, no rodapé, conta quantos trabalham em cada dia.

A grade não tem rolagem própria para cima e para baixo: a roda do mouse rola a página, mesmo com o mouse em cima da grade. Ao descer, a linha dos dias acompanha logo abaixo da barra do Lara, e **Trabalhando no dia** fica presa no pé da tela. Para os lados, use a barra de rolagem da grade (ou Shift + roda do mouse); o nome e o total do mês ficam sempre à vista.

Para a grade ocupar menos espaço na largura, clique em **Siglas** (na barra de **Filtrar**): cada dia mostra só a sigla do turno (✎ no dia digitado), e o horário aparece ao passar o mouse. **Horários** volta a mostrar a entrada e a saída. O Lara lembra a escolha neste navegador.

Para tirar uma semana inteira da frente, clique no cabeçalho **Sem.** dela: os sete dias somem e fica só a coluna com o total da semana, em grená. Clique de novo para abrir. **Abrir todas as semanas**, na barra de **Filtrar**, mostra tudo de volta. Recolher não muda a escala: só esconde os dias. As setas do teclado e o Shift+clique pulam os dias recolhidos, e clicar num item da conferência que cai numa semana recolhida abre a semana. O Lara lembra as semanas recolhidas de cada escala neste navegador.

Os domingos aparecem numerados no mês (**1º Dom**, **2º Dom**...), para conferir de olho os 2 domingos de folga das funcionárias. A numeração também está na tela da versão e no PDF.

**Filtrar a grade por nome, matrícula, função e modalidade**

Acima da grade, em **Filtrar**:

- No campo **Nome ou matrícula…**, digite parte do nome ou da matrícula: a grade vai mostrando só quem combina enquanto você digita. Não precisa de acento nem de maiúscula, e dá para juntar as duas coisas (por exemplo, `maria 0123`). **Esc** apaga a busca. A busca não fica guardada: ao abrir a escala de novo, o campo vem vazio.
- **Todas as funções** abre a lista das funções (o cargo do cadastro) com quantos funcionários há em cada uma. Marque **uma ou mais**: a grade mostra só quem tem alguma das funções marcadas. **Marcar todas** e **Limpar** ficam no fim da lista; com muitas funções aparece a busca **Buscar função…**. **Sem função** reúne quem não tem cargo no cadastro.
- **Todas as modalidades**, **5x2** e **12x36** mostram só quem trabalha naquele modelo.
- Os filtros se somam: por exemplo, só os **Porteiros** e **Vigias** do **12x36**, ou só quem se chama **Silva** entre os **Porteiros**. Ao lado aparece **Mostrando N de M**, e **Limpar filtros** volta a mostrar todos.

O filtro só esconde linhas: a escala continua a mesma e a conferência vale para todos. Com filtro, a linha **Trabalhando no dia** conta só quem está aparecendo, o que mostra quantos de cada função trabalham em cada dia. A caixa do título, **todos os visíveis** e o **Preencher com padrão** alcançam só quem está aparecendo, e quem o filtro esconde é desmarcado. Clicar num item da conferência de alguém escondido limpa o filtro. O Lara lembra o último filtro de cada setor neste navegador.

**O jeito mais rápido: preencher com padrão, para vários de uma vez**

1. Marque a caixa ao lado do nome de quem vai receber o padrão. Atalhos em **Preencher com padrão**: marcar **todos os visíveis**, **os 5x2**, **os 12x36** ou **ninguém**. A caixa do título marca a lista inteira. Com alguém marcado, aparece na barra o botão **Limpar a escala (N)**: ele deixa de folga o mês inteiro de quem está marcado, depois de confirmar (dá para desfazer com Ctrl+Z).
2. Clique em **Preencher com padrão** e escolha:
   - **5x2**: o turno e as **2 folgas da semana** (já vem Sáb e Dom; clique em outro dia para trocar);
   - **12x36**: o turno e o **Primeiro plantão** (**Dia 1**, **Dia 2** ou outra data); os seguintes caem um dia sim, um dia não. Para duas equipes que se revezam, aplique o Dia 1 a uma e o Dia 2 à outra.
3. Clique em **Preencher N funcionários**.

O padrão troca o mês inteiro de quem estava marcado e deixa de folga os dias de férias, de afastamento e de fora do contrato. Se você marcar só gente de um modelo, o padrão já vem escolhido.

**Ajustar dia a dia: o pincel**

- No alto da grade, escolha um turno no **Pincel** (ou **Folga**) e clique nos dias. Também dá para **arrastar** o mouse por vários dias e funcionários de uma vez.
- Clicar num dia que já tem o turno do pincel o devolve à folga. Arrastar a partir dele apaga o trecho.
- **Shift+clique** preenche do último dia clicado até ali, na mesma linha.
- No teclado: as **setas** andam pela grade; **1** a **9** põem o turno com esse número (aparece no pincel); **0**, **Delete** ou **Backspace** dão folga; **Espaço** aplica o pincel. Depois de marcar, o cursor anda para o dia seguinte, então dá para digitar a semana: 1 1 1 1 1 0 0.
- **Desfazer** (Ctrl+Z) e **Refazer** (Ctrl+Y) desfazem e refazem qualquer mudança, inclusive um padrão.

**Marcar a compensação (sem criar turno)**

Quando o setor compensa na semana (por exemplo, 4 dias de 8h30 e 1 de 8h00 no lugar de 5 de 8h24), não cadastre turno especial: marque os dias na grade.

1. No **Pincel**, escolha **Compensação** (ou tecla **C**). Aparece **Saída**: escolha **mais tarde** ou **mais cedo** e quanto, em horas:minutos (ex.: **00:06**).
2. Clique (ou arraste) nos dias de trabalho em que a saída muda. O dia continua com o turno e ganha um selo com os minutos: **+6** ou **−24**. Clicar de novo no dia com o mesmo ajuste tira a marca. Folga não recebe compensação.
3. Para o exemplo: **mais tarde 00:06** de segunda a quinta e **mais cedo 00:24** na sexta. Depois, **Repetir a 1ª semana no mês** leva as marcas junto.

Passando o mouse no dia aparece o horário já ajustado (ex.: 07:00 a 16:30). Trocar o turno do dia pelo pincel tira a compensação. Dia acima de 8h24 só passa se o setor (em **Regras da Escala**) ou a pessoa (na ficha) tiver a **compensação semanal** marcada pelo RH.

**Digitar os horários (método manual)**

Quando o horário não segue um turno cadastrado, digite a entrada e a saída de cada dia. Não precisa cadastrar turno.

1. Clique em **Digitar horários** na barra (abre quem está marcado; sem ninguém marcado, o primeiro da lista) ou no **⋯** ao lado do nome, em **Digitar horários (entrada e saída)**.
2. Aparece a folha do funcionário, um dia por linha. Digite a **Entrada**: o Lara **sugere a Saída** (em cinza) e o dia já vai para a grade. Se a saída for outra, é só digitar por cima; Tab passa para a próxima caixa. A sugestão é o turno do setor que começa nessa hora; sem turno assim, no 5x2 é a jornada do dia mais o intervalo (07:00 → 16:24) e no 12x36 o plantão de 12 horas (07:00 → 19:00). Trocou a entrada, a sugestão acompanha; a saída que você digitou não muda. Para folga, clique em **Folga** na linha do dia (ou deixe as duas vazias); o dia mostra **Folga**. Saída antes da entrada é horário que passa da meia-noite (ex.: 22:00 a 07:24).
3. Para vários dias iguais, use o alto da folha: digite **Entrada** (a **Saída** também vem sugerida) e confira a **Saída**, escolha os dias da semana (já vem Seg a Sex) e clique em **Preencher esses dias**. Férias e afastamento ficam de folga. **Folga nesses dias** marca folga nos dias da semana escolhidos (ex.: Sáb e Dom).
4. Use **‹** e **›** para passar ao próximo funcionário e **Pronto** para fechar.

O **intervalo sai sozinho** (1 hora, ou o intervalo do setor, se o RH marcou outro em **Regras da Escala**): não digite a saída e a volta do almoço. Ao lado de cada dia aparece o trabalho já calculado (ex.: 07:00 a 16:24 = 8h24) e um aviso em vermelho se passar do limite do dia. Depois de cada domingo, a folha mostra o total da semana de segunda a domingo, com os dias do mês vizinho quando a semana vira o mês, e quantas folgas ela tem. Cada dia vai para a grade e salva na hora; na grade ele aparece com o horário e um **✎** pequeno no canto. No alto da folha aparecem os **bloqueios** (em vermelho) e os **avisos** da Conferência só desse funcionário, e o dia envolvido fica marcado com uma faixa vermelha (ou amarela) e a palavra **bloqueio** ou **aviso** (passe o mouse para ler). Eles se atualizam a cada salvamento; enquanto isso aparece **Conferindo…**. Clique num bloqueio para ir ao dia. As contas da folha são uma prévia: quem decide é a **Conferência**. Ctrl+Z na grade desfaz. Na grade dá para trocar o dia digitado por um turno com o pincel; a compensação não vale para dia digitado, porque o horário já é o exato.

**Ações da linha**: o botão **⋯** ao lado do nome tem **Digitar horários (entrada e saída)**, **Repetir a 1ª semana no mês** (os 7 primeiros dias se repetem até o fim do mês), **Copiar a escala de…** (copia o mês de outro funcionário) e **Limpar o mês (tudo folga)**. Repetir e copiar deixam de folga os dias de férias e afastamento.

**Não há botão Salvar**: o Lara grava o rascunho sozinho logo depois de cada mudança. Ao lado de Desfazer aparece **Mudanças ainda não salvas…**, **Salvando…** ou **Tudo salvo às HH:MM**. Se a gravação falhar, aparece a mensagem em vermelho: clique nela para tentar de novo. O navegador avisa se você tentar sair antes de gravar. Os funcionários **só veem a escala publicada**.

## Guardar vários rascunhos da escala
<!-- telas: work-schedules.index -->

A grade salva sozinha, mas dá para guardar cópias com nome e montar mais de uma opção da mesma escala. Na tela da escala, clique em **Rascunhos** (no alto):

1. Digite um nome (ex.: "Opção com a Ana à noite") e clique em **Guardar**. A grade não muda; continue montando.
2. Para voltar a um rascunho, clique em **Abrir na grade** e confirme. Ele troca a grade inteira, com os horários como estavam. Se a grade que você estava montando ainda não estava guardada, ela fica em **Grade anterior (cópia automática)**, na mesma lista. Essa cópia é uma só: a próxima troca a substitui.
3. **Atualizar** troca o conteúdo do rascunho pela grade de agora. O que você muda na grade depois de abrir **não** vai para o rascunho sozinho.
4. **Excluir** apaga o rascunho, sem mexer na grade.

Os rascunhos são do setor: todos que montam a escala veem, com quem guardou e quando. Cada escala guarda até 20. Vai ao RH só o que está **na grade**. Enquanto a escala está com o RH, os rascunhos ficam bloqueados junto com ela.

## Ver a escala em PDF antes de enviar ao RH
<!-- telas: work-schedules.index -->

Na tela da escala, clique em **Prévia em PDF** (no alto) ou em **Ver a prévia em PDF** (no quadro **Enviar ao RH**) e escolha o formato: **Semanal**, **Mês em uma página**, **Folha individual** ou **Por turno**. A escala abre numa nova guia, igual ao PDF da versão publicada, com a tarja **PRÉVIA — escala ainda não publicada** e quantos bloqueios e avisos ela tem. Abre mesmo com bloqueio e não envia nem publica nada. O RH também vê a prévia antes de aprovar. Depois de publicada, use o **PDF** da versão.

## O que a escala confere
<!-- telas: work-schedules.index -->

A cada gravação, o quadro **Conferência** (embaixo da grade) se atualiza. O dia com problema ganha **contorno vermelho** (bloqueio: não publica) ou **amarelo** (aviso: publica com justificativa). Um traço amarelo embaixo do dia indica férias ou afastamento lançado pelo RH. **Clique num item da Conferência** para a grade mostrar os dias dele, piscando. As regras aparecem resumidas em **Regras que a escala confere**.

**Bloqueia:**

- **5x2**: mais de **8h24 de trabalho no dia** (mais 1h de intervalo), mais de **42 horas de segunda a domingo** ou **menos de 2 folgas** na semana de segunda a domingo. No setor com **compensação semanal**, ou para a pessoa com ela marcada na ficha, o dia vai até **10h24** (8h24 + 2h), e as 42 horas da semana continuam valendo.
- **12x36**: plantão de mais de **12 horas** ou menos de **36 horas de descanso** depois dele. O 12x36 não passa pela conta das 42 horas da semana.
- **Todos**: menos de **11 horas de descanso** entre um dia de trabalho e o outro, mais de **6 dias seguidos** de trabalho e turnos sobrepostos. Os dias seguidos contam mesmo virando a semana ou o mês: folgar segunda e terça numa semana e sábado e domingo na seguinte cumpre as 2 folgas de cada semana, mas dá 10 dias seguidos e bloqueia.
- **Funcionárias**: menos de **2 domingos de folga no mês**.
- Funcionário sem **modelo de trabalho** ou sem **sexo** no cadastro, dia **antes da admissão** ou **depois da rescisão**, e o mesmo dia já marcado na escala de **outro setor**.

**Só avisa:**

- Funcionário escalado em **férias** ou **afastamento** lançado pelo RH.
- **5x2** trabalhando em **feriado**: pague em dobro ou dê folga compensatória. No 12x36, o feriado já é compensado.
- **5x2** com **3 folgas ou mais** na semana de segunda a domingo. Só vale para a semana que tem pelo menos um dia de trabalho marcado: semana em branco não é conferida, então dá para preencher só a última semana de dezembro e montar janeiro. Não contam como folga a mais os dias de férias, de afastamento, fora do contrato, o feriado sem trabalho e a **folga concedida pelo clube** (cadastrada pelo RH em **Regras da Escala**; na grade, o dia tem um ponto verde).

A semana que atravessa o mês soma os dias da escala do mês vizinho. Exemplo: janeiro/2027 começa numa sexta-feira, então a primeira semana vai de segunda 28/12 a domingo 03/01 e conta as horas e as folgas de 28 a 31/12 (da escala de dezembro, de qualquer setor) junto com 01 a 03/01. Para você enxergar isso, a grade mostra esses dias do mês vizinho em cinza, antes do dia 1 (e depois do último dia, quando o mês não acaba num domingo). Eles são **só para leitura**: passe o mouse para ver o horário e o setor; para mudar, abra a escala daquele mês. Se o mês vizinho ainda não foi montado, os dias dele não contam como folga a mais, e a semana é conferida de novo quando ele for montado. Os limites (42h, 8h24, 2 folgas) seguem a regra vigente em **Regras da Escala**: em 16/12/2027 a semana cai para 40 horas.

## Enviar ao RH, aprovar e alterar a escala
<!-- telas: work-schedules.index -->

O setor não publica a escala sozinho: ele **envia ao RH**, e a escala só é **publicada** quando o RH **aprova**.

**O setor envia.** No quadro **Enviar ao RH**, embaixo da grade:

1. Espere gravar: enquanto houver mudança não gravada, o botão fica desligado ("Aguarde o salvamento para enviar.").
2. Com **bloqueio**, não envia ("Corrija os bloqueios para enviar.").
3. Com **aviso**, escreva a **Justificativa dos avisos**.
4. Clique em **Enviar ao RH**. A situação vira **Aguardando o RH** e a grade **fica travada**: ninguém mexe até o RH decidir. Para mexer antes disso, clique em **Retirar o envio** (a escala volta a ser editável; depois envie de novo).

**O RH aprova ou devolve.** No alto da tela **Escalas**, o RH vê a lista **Aguardando a aprovação do RH** (de qualquer mês), com o setor, o mês e quem enviou. Clique em **Conferir**: a escala abre só para leitura, com a Conferência e o quadro **Aprovação do RH** (justificativa e motivo da alteração escritos pelo setor).

- **Aprovar e publicar**: a escala vira a versão publicada ("Escala aprovada e publicada (versão N)."). O Lara confere as regras de novo; se desde o envio a escala passou a ter bloqueio (mudou uma regra, um cadastro ou a escala do mês vizinho), não aprova: devolva ao setor.
- **Devolver ao setor**: escreva o que precisa ser corrigido (obrigatório) e clique em **Devolver ao setor**. A grade destrava para o setor, e o motivo aparece em vermelho no alto da escala ("Devolvida pelo RH") até o setor enviar de novo.

**Avisos do envio e da resposta.** Quando o setor envia, quem aprova escalas no RH recebe um aviso no sino e uma **janela (pop-up)** no meio da tela do Lara: "Escala para aprovar", com o setor, o mês e quem enviou. Quem não estava no Lara vê a janela ao entrar. Quando o RH responde, quem enviou recebe o retorno do mesmo jeito: **Escala aprovada pelo RH** (com quem aprovou e a versão publicada) ou **Escala devolvida pelo RH** (com quem devolveu e o motivo). Na janela:

- **Abrir a escala** leva direto à escala e marca o aviso como lido.
- **Depois** (ou a tecla Esc) só fecha a janela: ela não abre de novo, mas o aviso continua no **sino** até ser lido.

Para receber esses avisos como notificação do Windows mesmo com o Lara fechado, abra o sino e clique em **Receber avisos no computador** (veja "Receber avisos no computador" em Primeiros passos).

Se o setor retirar o envio, ou outra pessoa do RH já tiver respondido, o aviso "Escala para aprovar" some sozinho. Os funcionários ainda não são avisados da escala publicada: avise a equipe e use o PDF para o mural.

Cada publicação é uma **versão** que não muda mais. Em **Versões publicadas**, cada uma diz quem enviou e quem aprovou. Em **Versões publicadas**, **Ver** abre a escala daquela versão, e **PDF** baixa a escala para o mural. Na tela da escala, o botão **Visualizar** (no alto, ao lado de **Turnos do setor**, e de novo no fim da tela) abre a versão publicada mais recente numa nova guia.

A tela da versão mostra a escala **Por semana**: uma tabela para cada semana, de segunda a domingo, com o horário de cada um no dia (**07:00 a 16:24**) ou **folga** (o coordenador do setor e o RH veem também o total de horas da semana). Dia de férias aparece como **Férias**, afastamento como **Afastado** (sem o motivo) e dia fora do contrato como **—**. Para ver todos os dias do mês lado a lado, clique em **Mês inteiro** (cada dia mostra a entrada em cima e a saída embaixo). Passe o mouse num dia para ver o turno. O Lara lembra a sua escolha neste navegador.

No fim da tela da versão, **Totais do mês** mostra dias, horas, folgas e domingos trabalhados de cada um. Só o **coordenador do setor** e o **RH** veem esses totais, na tela: **não saem em nenhum PDF**. Quem só monta a escala não vê o quadro, a coluna **Mês** nem as horas de cada um na tela da versão.

**O PDF** tem quatro formatos. Clique em **PDF** e escolha o **Formato**:

- **Semanal** (o que já vem marcado, para o mural): uma tabela por semana, de **segunda a domingo**, com a entrada em cima e a saída embaixo;
- **Mês em uma página**: folha deitada com o mês inteiro, uma cor por turno e quantos trabalham em cada dia (com equipe grande, usa mais de uma folha);
- **Folha individual**: um calendário por funcionário, com linha para assinar a ciência;
- **Por turno**: quem está em cada turno em cada dia, e quem está de folga, de férias ou afastado.

Em todos, folga, **Férias** e **Afastado** aparecem escritos (no **Mês em uma página**, a folga é **F**). As versões publicadas antes de 30/12/2026 mostram férias e afastamento como folga. Depois escolha de quem:

- **Todos**: a escala inteira;
- **Só alguns**: marque os funcionários (com muitos nomes aparece a busca) e clique em **Baixar PDF de N funcionários**. Se você tiver marcado gente na grade (caixa ao lado do nome), a lista já vem com eles marcados.

Para **alterar** uma escala publicada: mude a grade (ao gravar, a situação vira **Alterada, não publicada**), escreva o **Motivo da alteração** e envie ao RH de novo. A versão publicada continua valendo até o RH aprovar a nova; aprovada, sai a versão seguinte, e as anteriores ficam guardadas como estavam.

## Ver a minha escala

Quem tem usuário no Lara com a mesma matrícula do cadastro de funcionários vê a **Minha escala** (endereço /minha-escala; por enquanto não há notificação nem item no menu): cada dia do mês com o horário ou **Folga**. Os botões **Mês anterior** e **Próximo mês** trocam o mês. Só aparece a escala publicada, nunca o rascunho.

## Regras da Escala: limites, feriados e folgas concedidas
<!-- telas: work-schedules.rules.index -->

A tela **Regras da Escala** guarda os limites que a escala confere, os feriados e as folgas concedidas pelo clube.

**Limites da jornada**: cada linha vale **a partir da data de vigência** até a próxima. O Lara já vem com duas regras: desde **16/12/2026**, 42 horas na semana, 8h24 por dia, 1h de intervalo e 2 folgas (Emenda Constitucional 141/2026 e decisão do STF); desde **16/12/2027**, 40 horas e 8 horas por dia. Se a lei, a convenção coletiva ou o STF mudarem, cadastre uma regra nova: **Vale a partir de**, **Semana (hh:mm)**, **Dia (hh:mm)**, **Intervalo (min)**, **Folgas na semana** e **Observação**, e clique em **Cadastrar**. Para corrigir uma regra, exclua-a e cadastre de novo. É preciso manter pelo menos uma.

Cada regra também tem o **Extra na compensação** (o Lara vem com 02:00): quanto o dia pode passar do limite nos setores com compensação semanal.

**Intervalo por setor**: em cada setor, digite o intervalo de refeição em horas e minutos (ex.: **1:30**) e clique em **Salvar intervalos**. Vazio = o da regra (1 hora). Vale de 1 hora a 2 horas, que é o que a lei permite; fora disso o Lara recusa e mostra a faixa. Os limites do dia e da semana continuam os mesmos, então com 1h30 o dia de 8h24 vai, por exemplo, de 07:00 a 16:54. A escala, os turnos e a folha **Digitar horários** passam a descontar esse intervalo sozinhos, e a escala do setor mostra o selo **Intervalo 1h30**. Só quem tem acesso a Regras da Escala marca. Vale na hora para as escalas em montagem; as versões já publicadas não mudam.

**Limite de horas por setor**: em cada setor, digite o limite do **Dia** e o da **Semana** em horas e minutos (ex.: **7:00** e **36:00**) e clique em **Salvar limites**. Vazio = o da regra. O setor pode ter limite **menor** que o da regra, nunca maior: acima dela o Lara recusa. Se a lei baixar o limite depois, vale o menor dos dois. Vale para quem é 5x2. A escala do setor mostra o selo com o limite dele, e a conferência bloqueia o que passar. Vale na hora para as escalas em montagem; as versões já publicadas não mudam.

**Compensação semanal**: marque os setores que têm acordo de compensação e clique em **Salvar setores**. Nesses setores, o dia do 5x2 pode passar do limite diário em até 2 horas (até 10h24), desde que a semana de segunda a domingo não passe das 42 horas. Exemplo: 4 dias de 8h30 e 1 dia de 8h00 fecham 42 horas. Só quem tem acesso a Regras da Escala marca, porque depende do acordo assinado: o setor não marca sozinho. Para tirar, desmarque e salve. Vale na hora para as escalas em montagem; as versões já publicadas não mudam. Na escala do setor marcado aparece o selo **Compensação semanal**. Se só algumas pessoas têm o acordo, não marque o setor: use a caixa **Compensação semanal** na ficha de cada uma.

**Feriados**: informe a **Data** e o **Nome** e clique em **Cadastrar**. A escala avisa quem do 5x2 trabalha no feriado.

**Folgas concedidas pelo clube**: use quando o clube dá folga num dia específico (ex.: sexta 01/01/2027). Informe a **Data** e o **Motivo** e clique em **Cadastrar**. Quem estiver de folga nesse dia não o tem contado no máximo de folgas da semana: folga na sexta concedida, no sábado e no domingo não gera aviso. Vale para todos os setores, na hora, nas escalas em montagem. Quem trabalha nesse dia não recebe aviso; se o dia for feriado, cadastre também em **Feriados**. Para tirar, clique na lixeira.

## Dúvidas comuns

### "Já existe um funcionário com esta matrícula (confira também os excluídos)."
<!-- telas: employees.index -->

A matrícula já está em uso, possivelmente por um funcionário **excluído**. Na lista de **Funcionários**, escolha a situação **Excluídos** e busque pela matrícula: se for a mesma pessoa, abra a ficha e clique em **Restaurar** em vez de cadastrar de novo. A planilha recusa matrícula de excluído pelo mesmo motivo.

### "Já existe um funcionário ativo com este CPF."
<!-- telas: employees.index -->

Outro funcionário ativo já tem esse CPF. Busque o CPF na tela **Funcionários**: pode ser um cadastro duplicado com outra matrícula. Corrija ou exclua o duplicado antes.

### "O CPF informado não é válido." ou "A matrícula aceita só letras, números, ponto e hífen."
<!-- telas: employees.index -->

O CPF é conferido pelos dígitos verificadores: revise o número no documento. A matrícula não aceita espaço, barra nem outros símbolos além de ponto e hífen.

### "Nenhum funcionário foi importado. Corrija a planilha e envie novamente."
<!-- telas: employees.index -->

A importação é tudo-ou-nada: um erro em qualquer linha impede a gravação de todas. Leia a lista de problemas exibida no bloco **Importar por planilha** (cada um com o número da linha), corrija no arquivo e envie de novo. Erros comuns: setor escrito diferente do nome da tela Setores ou ainda não criado, CPF inválido, matrícula ou CPF repetidos no arquivo, matrícula de funcionário excluído, e cabeçalho alterado.

### Por que o funcionário não consegue retirar o carro da frota ou aparece "Funcionário bloqueado" no pedido de Uber?
<!-- telas: employees.index -->

Abra a ficha em **Funcionários** e veja a **Situação**. Rescisão com data de hoje ou anterior, férias ou afastamento vigentes e cadastro excluído bloqueiam. Se a pessoa já voltou e o período estava "Em aberto", remova o registro e registre de novo com a data de fim. Se a rescisão foi lançada por engano, apague a data de **Rescisão** e salve.

### O funcionário não aparece como motorista na frota
<!-- telas: employees.index -->

A busca de motorista da frota só mostra funcionários **aptos**. Confira na tela **Funcionários** se ele está cadastrado, se a situação é **Apto** e se a matrícula e o CPF estão certos.

### O usuário do Lara não entrou no setor do funcionário
<!-- telas: employees.index -->

O vínculo é só pela **matrícula**: a matrícula do usuário (na tela Usuários) precisa ser exatamente igual à do funcionário. Funcionário desligado ou excluído não leva ninguém a setor. Na ficha, o quadro **Usuário do painel** mostra "Nenhum" quando não há usuário com a mesma matrícula.

### Troquei o funcionário de setor e o usuário continua no setor antigo
<!-- telas: employees.index -->

É de propósito: a regra só acrescenta, porque o acesso ao setor antigo pode ter sido dado de forma intencional. Para tirar o usuário do setor antigo, use a tela **Setores**.

### "A escala tem N bloqueio(s). Corrija os dias marcados em vermelho antes de enviar ao RH."
<!-- telas: work-schedules.index -->

Algum dia fere uma regra da jornada. Leia o quadro **Conferência** da escala: cada linha diz o funcionário, o dia e o motivo (ex.: "Semana de 05/01 a 11/01: 44h de trabalho; o limite é 42h."). Clique no item da Conferência para ver os dias na grade, troque o turno ou dê folga nos dias com contorno vermelho, espere aparecer **Tudo salvo** e envie ao RH.

### "Semana de 11/01 a 17/01: 3 folgas; o máximo é 2."
<!-- telas: work-schedules.index -->

É um aviso: não impede o envio. Quem é 5x2 tem 2 folgas por semana, de segunda a domingo. Se foi engano, marque trabalho num dos dias em amarelo. Se está certo, escreva o motivo em **Justificativa dos avisos** e envie ao RH. Se a pessoa está de férias ou afastada, peça ao RH para lançar na ficha; se o dia é feriado ou folga dada pelo clube, peça para cadastrar em **Regras da Escala** (**Feriados** ou **Folgas concedidas pelo clube**): nesses casos o dia deixa de contar.

### Um funcionário está na escala sem nenhum dia marcado
<!-- telas: work-schedules.index -->

A escala não acusa nada para quem está com o mês em branco: confira a lista antes de enviar e marque os dias dessa pessoa. Se ela tem horário livre, peça ao RH para marcar **Cargo de confiança** na ficha: ela sai da escala.

### "A escala está com o RH para aprovação. Retire o envio para alterar."
<!-- telas: work-schedules.index -->

A escala foi enviada ao RH e a grade fica travada até o RH aprovar ou devolver. Se precisar mexer antes, clique em **Retirar o envio** no quadro **Enviada ao RH** (embaixo da grade), faça as mudanças e envie de novo.

### "Desde o envio, a escala passou a ter N bloqueio(s)…" (ao aprovar)
<!-- telas: work-schedules.index -->

Depois que o setor enviou, mudou algo que a escala usa: uma regra da jornada, o cadastro de um funcionário (férias, rescisão, modelo de trabalho) ou a escala do mês vizinho. O RH não consegue aprovar assim: clique em **Devolver ao setor** explicando o que mudou, e o setor corrige e envia de novo.

### O setor trabalha 8h30 em 4 dias e 8h00 em 1, mas a escala bloqueia os dias de 8h30

O limite do dia é 8h24. Para compensar na semana (4 × 8h30 + 8h00 = 42h), o setor precisa ter o acordo de compensação marcado: peça a quem cuida das **Regras da Escala** (RH) para marcar o setor em **Compensação semanal** ou, se forem só algumas pessoas, a mesma caixa na ficha de cada uma. Depois, na grade, use o pincel **Compensação**: **mais tarde 00:06** nos 4 dias e **mais cedo 00:24** no outro, sobre o turno normal (sem cadastrar turno novo). Marque a primeira semana e use **Repetir a 1ª semana no mês**.

### O setor faz 1h30 (ou outro intervalo) de almoço, e a escala acusa mais de 8h24 no dia

A escala desconta 1 hora de intervalo, a não ser que o setor tenha intervalo próprio. Peça a quem cuida das **Regras da Escala** (RH) para marcar o intervalo do setor em **Intervalo por setor** (de 1 hora a 2 horas). Depois, a escala passa a descontar esse intervalo e o dia de 07:00 a 16:54 conta 8h24 com 1h30 de almoço.

### "Falta o modelo de trabalho (5x2 ou 12x36) no cadastro do funcionário."
<!-- telas: work-schedules.index -->

O funcionário foi cadastrado antes das Escalas. O RH completa **Modelo de trabalho** e **Sexo** em **Funcionários** › **Completar modelo e sexo** (vários de uma vez), na ficha ou pela planilha. Depois, abra a escala de novo.

### O funcionário não aparece na escala do setor
<!-- telas: work-schedules.index -->

A escala lista quem está no **setor** do cadastro de funcionários e está empregado em algum dia do mês (admitido até o fim do mês e sem rescisão antes do começo). Confira o setor e as datas na ficha. Quem trocou de setor aparece no setor novo. Quem tem **Cargo de confiança** marcado na ficha não aparece.

### "A escala tem avisos: escreva a justificativa para enviar ao RH."
<!-- telas: work-schedules.index -->

Há férias, afastamento, feriado trabalhado ou uma semana com 3 folgas ou mais na escala. Se estiver certo (por exemplo, as férias foram remarcadas com o RH), escreva o motivo em **Justificativa dos avisos** e envie ao RH. O RH lê a justificativa antes de aprovar, e ela fica guardada na versão.

### A Minha escala diz que meu usuário não está ligado a um funcionário

A ligação é pela **matrícula**: a do seu usuário precisa ser igual à do cadastro de funcionários. Peça ao RH para conferir.

### Não vejo o menu Escalas
<!-- telas: work-schedules.index -->

Ele depende de uma das permissões da escala (ver "Quem faz o quê"). Fale com o coordenador do seu setor: ele pede à TI ou à Gerência que liberem para o setor (tela **Setores**).

### Não vejo o menu Funcionários
A tela depende da permissão **Funcionários › Cadastro de funcionários, férias, afastamentos e importação por planilha**. Fale com o coordenador do seu setor: ele coloca você num setor que já tem a permissão (tela **Meu setor**) ou pede à TI ou à Gerência que a liberem (tela **Setores**).
