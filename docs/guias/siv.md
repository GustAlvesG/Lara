---
modulo: SIV
palavras: placa, carro, veículo, câmera, estacionamento, quem estava no carro, buscar pessoa, buscar sócio, buscar terceirizado, buscar freelancer, por onde entrou, que horas entrou, com qual carro, placa da pessoa, busca por horário, quem entrou, quem passou, período, entradas do dia, condutor, foto do carro, cancela, diretoria, abrir cancela, frota, carro da empresa, viagem, quilometragem, km, hodômetro, saída, retorno, motorista, Celta, caminhão, identificação de veículos, corrigir km, km errada, quilometragem errada, moto elétrica, scooter, scooter elétrica, identificação da moto, chassi, sem placa, cadastrar moto
---

# SIV — guia de uso

O **SIV** (Sistema de Identificação de Veículos) reúne o que o Lara sabe sobre os carros que entram no clube e sobre os veículos da própria empresa.

A **Busca** mostra, a partir de uma placa e de uma data, todas as passagens do carro pelas câmeras de leitura de placas, a foto de cada passagem e **quem provavelmente estava no carro** — sócios que passaram na catraca no mesmo instante, terceirizados e freelancers registrados na portaria e pedidos de carro de aplicativo feitos para aquela placa. A mesma tela também busca **por pessoa** (quando um sócio, terceirizado ou freelancer entrou e com quais placas) e **por horário** (todos os carros de um período e quem estava em cada um).

As **Placas Diretoria** são a lista de placas que abrem a cancela da diretoria sozinhas. A **Frota**, as **Viagens** e os **Veículos** controlam os carros da empresa: quem saiu, para onde, com qual quilometragem e quando voltou. A portaria normalmente registra saída e retorno pelo sistema da guarita; as telas do Lara servem para acompanhar e, se a guarita estiver fora, para registrar.

As **Motos Elétricas** são o cadastro das motos e scooters elétricas dos sócios, que não têm placa para a câmera ler: a secretaria cadastra o sócio, a identificação e as fotos, e a portaria consulta.

Na guarita, o porteiro digita **só os 3 últimos números** da quilometragem do painel (ex.: painel em 45.260, digita **260**); o Lara completa o número sozinho a partir da última quilometragem do carro e mostra o número inteiro gravado. Nas telas do Lara, digite a quilometragem inteira. Para isso funcionar, todo veículo precisa ter a **Quilometragem atual** cadastrada em **SIV › Veículos**. Uma viagem de mais de 949 km não cabe nos 3 números: registre o retorno dela pela tela do Lara.

## Quem faz o quê

| Para | Permissão (como aparece na tela Setores) |
|---|---|
| Buscar uma placa e ver quem estava no carro (**SIV › Busca**) | SIV › Busca de placas |
| Buscar as entradas de uma pessoa ou os carros de um período (abas **Pessoa** e **Horário** de **SIV › Busca**) | SIV › Busca de placas (a mesma) |
| Cadastrar placas liberadas na cancela da diretoria e abrir a cancela pela tela (**SIV › Placas Diretoria**) | SIV › Placas da diretoria |
| Ver a situação da frota e registrar saída e retorno (**SIV › Frota**) | SIV › Frota (saída e retorno) |
| Ver o histórico de viagens e cancelar uma saída registrada por engano (**SIV › Viagens**) | SIV › Viagens |
| Cadastrar, editar, desativar e excluir veículos da frota (**SIV › Veículos**) | SIV › Cadastro de veículos |
| Consultar as motos elétricas dos sócios (**SIV › Motos Elétricas**) | SIV › Motos elétricas: consultar |
| Cadastrar, editar e dar baixa em motos elétricas (**SIV › Motos Elétricas**) | SIV › Motos elétricas: cadastrar, editar e dar baixa (também consulta) |

Quem libera é a TI ou a Gerência, na tela **Setores** (ou só para uma pessoa, na tela **Usuários**); o coordenador do setor pede a liberação e coloca a equipe no setor pela tela **Meu setor**. Cada tela do SIV tem permissão própria: ter uma não dá acesso às outras, e os atalhos entre elas (como **Histórico** e **Veículos** no painel da Frota) só aparecem para quem tem a permissão de destino.

## Descobrir quem estava num carro pela placa
<!-- telas: parking.search -->

Na tela **SIV › Busca** ("Identificação de veículos"), a faixa escura traz três abas — **Placa**, **Pessoa** e **Horário** — e, ao lado, o quadro **Hoje na cancela**: os veículos registrados pelas câmeras hoje, as **Placas identificadas** (com o percentual e uma barra) e as **Sem placa identificada**.

Na aba **Placa** (a que abre), a pergunta é **Qual placa você procura?**:

1. Digite a placa **dentro da placa desenhada** (a tela coloca em maiúsculas e tira hífen e espaço).
2. Em **Data do acesso**, escolha o dia (vem com hoje).
3. Clique em **Buscar acessos**.

A tela **Dados do acesso** mostra:

- No alto, a **placa** em tamanho grande, a **Cor** (com uma bolinha da cor do carro, quando a câmera informa uma cor conhecida) e os **Acessos no dia**.
- **Passagens no dia**: uma linha de 0h a 24h com um ponto em cada passagem. Clique num ponto para descer direto até aquele registro.
- **Pedidos de carro de aplicativo**: aparece quando houve pedido pelo WhatsApp para essa placa no dia, com quem pediu, matrícula/CPF, situação, hora do pedido, hora em que a entrada foi liberada, local no clube, WhatsApp, a conferência do sócio e o link **Abrir print da corrida**. Aparece mesmo que a câmera não tenha lido o carro. Quem tem a permissão de Carros de aplicativo vê o atalho **Ver em Carros de aplicativo**.
- **Condutores mais prováveis**: calculados sobre os **10 acessos mais recentes** da placa (de qualquer dia). Os três mais frequentes aparecem em destaque, com telefone, percentual e "Em N de M acessos" (em quantos desses acessos a pessoa foi encontrada). Abaixo, **Outras pessoas encontradas** lista todas as demais, mesmo com percentual baixo. O percentual é a parte de cada pessoa no total de vezes em que alguém foi ligado a esses acessos, por isso a soma de todos dá 100%. Entram sócios e externos liberados; passageiro de carro de aplicativo não entra.
- **Histórico de acessos**: cada passagem do dia numa linha do tempo (o horário fica à esquerda, no computador), com foto do carro (clique em **Ampliar**) e a tabela **Tipo · Nome · Vínculo · Telefone · Horário** das pessoas ligadas àquela passagem: Associado (com a matrícula), Terceirizado (com a empresa), Freelancer, Liberação pontual ou Carro de aplicativo.

Use o filtro do histórico para procurar por horário, nome, matrícula, empresa ou telefone. **Nova busca** reabre o formulário sem sair da tela.

### Como o Lara liga a pessoa ao carro

- **Sócio**: quem passou na catraca da mesma portaria até 15 segundos antes ou depois da leitura da placa. Sem cadastro, aparece como "Visitante".
- **Terceirizado, freelancer e liberação pontual**: quem foi registrado no Monitor de Acesso até 60 segundos antes ou depois. Quem foi registrado mas **negado** aparece com o selo **Negado**.
- **Carro de aplicativo**: pela placa informada no pedido, na passagem mais próxima da liberação (até 30 minutos).

Como a ligação é pelo horário, uma pessoa que passou a pé no mesmo minuto pode aparecer junto. O quadro de condutores mais prováveis, que soma dez acessos, ajuda a separar coincidência de padrão.

## Descobrir quando uma pessoa entrou e com qual carro
<!-- telas: parking.search -->

Na tela **SIV › Busca**, clique na aba **Pessoa** ("Quem você procura?").

1. Em **Nome, CPF ou matrícula**, digite:
   - parte do **nome** (pelo menos 3 letras) — procura sócios, terceirizados e freelancers;
   - o **CPF** (com ou sem pontos) — também nos três;
   - a **matrícula** — só sócios; aparecem todas as pessoas do título (titular e dependentes).
2. Em **De** e **Até**, escolha o período (vem com os últimos 7 dias; no máximo 31 dias).
3. Clique em **Buscar**.

Se mais de uma pessoa combinar com o que você digitou, a tela **Busca por pessoa** lista todas, com o tipo (**Sócio**, **Terceirizado** ou **Freelancer**), a matrícula ou a empresa e o CPF com parte escondida. Clique em **Ver entradas** na pessoa certa. Se só uma combinar, a tela já abre nela.

A tela da pessoa mostra:

- No alto, o **nome**, o tipo, a matrícula ou a empresa e o telefone, com os números **Entradas** (no período), **Com placa** (entradas em que a câmera leu algum carro) e **Placas** (quantas placas diferentes).
- **Placas mais prováveis**: as placas que a câmera leu no instante das entradas, da mais frequente para a menos. O percentual é em quantas das entradas com placa cada uma apareceu ("Em 3 de 4"), com a cor e a última vez em que foi vista.
- **Motos elétricas**: as motos e scooters elétricas cadastradas na matrícula do sócio, dele e da família. Aparece só quando há alguma e para quem pode consultar motos elétricas. Como não têm placa, elas não aparecem nas leituras da câmera.
- **Entradas**: cada entrada, da mais recente para a mais antiga, com data, hora, portaria e as placas lidas naquele instante. Ao lado do horário da placa, a diferença para a entrada: **(−10 s)** quer dizer que a câmera leu o carro 10 segundos antes de a pessoa passar. "Nenhuma leitura da câmera nesse instante" quer dizer que a pessoa provavelmente entrou a pé. Terceirizado ou freelancer barrado aparece com o selo **Negado**.

Use o filtro da lista para procurar por data, horário, placa ou cor. **Ver placa** abre a busca daquela placa no dia, com as fotos, **numa aba nova** — o resultado da pessoa continua aberto.

### Como o Lara liga a placa à pessoa

É a mesma regra da busca por placa, no outro sentido:

- **Sócio**: as entradas são as da catraca das **Portarias A e B** (as das câmeras), inclusive a entrada pela tag do carro, que conta para o titular. Entrada de convidado não conta para o sócio que convidou. As placas são as lidas na **mesma portaria** até 15 segundos antes ou depois.
- **Terceirizado e freelancer**: as entradas são os registros do Monitor de Acesso. As placas são as lidas até 60 segundos antes ou depois, em qualquer portaria.

Por ser pelo horário, um carro que passou no mesmo instante sem a pessoa pode aparecer. As **Placas mais prováveis** somam o período inteiro e ajudam a separar coincidência de padrão.

## Ver todos os carros que entraram num período e quem estava neles
<!-- telas: parking.search -->

Na tela **SIV › Busca**, clique na aba **Horário** ("Quem passou e quando?").

1. Em **De** e **Até**, escolha o dia e a hora do começo e do fim (no máximo 12 horas). Vem preenchido com a última hora.
2. Clique em **Buscar passagens**.

A tela **Busca por horário** mostra no alto o período e os números **Leituras** (carros lidos pela câmera), **Com pessoa** (leituras com alguém ligado) e **Sem placa** (leituras em que a câmera não conseguiu ler a placa). Abaixo, **Passagens**: cada leitura, da mais antiga para a mais recente, com o horário, a placa, a cor, a portaria e as pessoas ligadas a ela — Associado (com a matrícula), Terceirizado (com a empresa), Freelancer, Liberação pontual ou Carro de aplicativo, com telefone e o horário da catraca ou do registro. A regra para ligar a pessoa ao carro é a mesma da busca por placa.

Use o filtro para procurar por horário, placa, cor, nome, matrícula ou empresa. **Ver placa** abre a busca daquela placa no dia, com as fotos, numa aba nova. Como o período fica no endereço da página, dá para recarregar ou mandar o link para alguém que também tenha a permissão.

Um dia de movimento tem cerca de 2 mil leituras: se o período passar de 1.000, a tela mostra as primeiras 1.000 e pede um período menor.

## Cadastrar uma moto ou scooter elétrica
<!-- telas: electric-vehicles.index -->

Moto e scooter elétrica não têm placa. Para a portaria saber de quem é, a secretaria cadastra o veículo em **SIV › Motos Elétricas**. Dá para fazer pelo celular ou tablet, tirando as fotos na hora.

1. Clique em **Nova moto elétrica**.
2. Em **Sócio**, digite a matrícula, o nome ou o CPF e clique em **Buscar**. Escolha a pessoa na lista: pode ser o titular ou um dependente. Só aparecem sócios ativos.
3. Em **Identificação**, digite o número gravado no veículo (o chassi ou outro número de identificação). Pode usar espaço ou hífen. Se não houver identificação ou não der para ler, marque **Sem identificação / ilegível** e escreva o **Motivo**.
4. Preencha **Marca e modelo**, **Cor** e **Observação**, se quiser. Marca, modelo e cor ajudam a portaria a achar o veículo. A observação aparece só no Lara.
5. Em **Fotos**, inclua de 1 a 3. No celular ou tablet, **Tirar foto** abre a câmera; **Escolher arquivo** usa uma foto já guardada. O melhor é uma do veículo inteiro, de lado, e uma da identificação de perto. A lixeira sobre a foto tira a que não ficou boa.
6. Clique em **Cadastrar**. A ficha abre com a mensagem "Moto elétrica cadastrada.".

Para corrigir um cadastro ou trocar as fotos, abra a ficha e clique em **Editar**.

O cadastro serve só para identificar o veículo: não abre a cancela nem registra a entrada.

## Descobrir de quem é uma moto elétrica
<!-- telas: electric-vehicles.index -->

Na tela **SIV › Motos Elétricas**, digite no campo de busca e clique em **Buscar**:

- a **matrícula**, inteira;
- parte do **nome** do sócio;
- a **identificação**, inteira ou só um pedaço (pelo menos 3 letras ou números);
- a **marca**, o **modelo** ou a **cor**. Com mais de uma palavra, como "scooter vermelha", aparecem só os que combinam com todas.

Cada cartão mostra a foto, o sócio, a matrícula e a identificação. Clique no cartão para abrir a ficha, com todas as fotos e as outras motos elétricas da mesma matrícula. Clique numa foto para vê-la inteira numa aba nova.

A lista traz só os cadastros **Ativos**. Para ver os que receberam baixa, escolha **Com baixa** ou **Todos** ao lado da busca.

## Dar baixa numa moto elétrica vendida
<!-- telas: electric-vehicles.index -->

Cadastro de moto elétrica não se apaga. Quando o sócio vende ou deixa de usar:

1. Abra a ficha e clique em **Dar baixa**.
2. Escreva o **Motivo da baixa** (ex.: "vendeu a moto") e clique em **Confirmar baixa**.

A moto sai da consulta da portaria e a identificação fica livre. Se ela foi vendida para outro sócio, faça um cadastro novo no nome dele. Baixa dada por engano se desfaz na ficha, com **Reativar**.

## Liberar uma placa na cancela da diretoria
<!-- telas: parking-authorizations.index -->

Na tela **SIV › Placas Diretoria** ficam as "placas liberadas na cancela sem depender de cadastro de sócio". A câmera da cancela confere a placa e abre sozinha para as que estão na lista e dentro da validade.

Para cadastrar:

1. Clique em **Nova placa**.
2. Preencha **Placa** (ex.: ABC1D23), **Nome** (o titular) e **Data de Validade** — todos obrigatórios.
3. Salve. Aparece "Placa cadastrada com sucesso.".

A lista mostra **Placa**, **Nome**, **Validade** e **Status**: **Válida** ou **Expirada**. Placa expirada **não abre** a cancela: para renovar, clique no lápis (**Editar**), mude a **Data de Validade** e salve. A lixeira (**Remover**) apaga a placa, com confirmação. Use a busca "Buscar por placa ou nome" e clique nos títulos das colunas para ordenar.

Os **veículos ativos da frota** com placa cadastrada abrem a cancela automaticamente, sem precisar estar nesta lista e sem validade. Para tirar um carro da frota da cancela, desative-o em **SIV › Veículos**.

### Abrir a cancela pela tela (Push manual)

No quadro escuro **Cancela da portaria** (Push manual), no alto da mesma tela, informe o **Tempo aberto (seg)** e clique em **Abrir cancela**. O comando vai direto ao equipamento da cancela, sem depender da leitura da placa; o tempo escolhido recebe 5 segundos extras de segurança. A mensagem "Comando enviado ao dispositivo." confirma o envio (a tela não tem como confirmar que a cancela abriu). O comando só chega ao equipamento a partir de um computador na rede do clube.

## Registrar a saída de um veículo da frota
<!-- telas: fleet.index -->

Na tela **SIV › Frota** há um cartão para cada veículo ativo, com a placa, a quilometragem atual no formato de hodômetro e o selo **No Clube**, **Em rota** ou **Aguardando baixa** — a faixa colorida no topo do cartão repete a situação (verde no clube, amarela em rota, vermelha aguardando baixa). No alto, na faixa escura, os números: **Em rota agora**, **Aguardando baixa**, **Saídas hoje**, **Km hoje** e **Km no mês**.

No cartão de um veículo **No Clube**:

1. **Motorista**: nome, matrícula ou CPF do funcionário.
2. **Destino**: para onde o carro vai.
3. **Km de saída**: a quilometragem do painel (vem com a última registrada).
4. **Observação** (opcional).
5. Clique em **Registrar saída**. Aparece "Saída registrada." e o cartão passa a **Em rota**.

O horário gravado é sempre o do registro: não se digita hora.

Regras importantes:

- **O motorista precisa estar apto.** Funcionário desligado, de férias, afastado ou com cadastro excluído no módulo Funcionários é recusado com o motivo (ex.: "Fulano não pode retirar veículo da frota: Férias até 10/11/2026."). Não há como forçar.
- Uma **matrícula ou CPF que não encontra ninguém** é recusado ("Nenhum funcionário encontrado para ..."). Digitando o nome, quem não está no cadastro de funcionários é registrado assim mesmo.
- **Um veículo só sai de novo depois do retorno.** Se ele já está fora, a mensagem diz com quem e desde quando.
- Quilometragem **menor que a última registrada** é recusada com aviso. Se o número estiver certo, marque **Confirmar mesmo com quilometragem menor que a última registrada** e envie de novo: a viagem fica marcada como "km a conferir".

## Registrar o retorno de um veículo da frota
<!-- telas: fleet.index -->

Na tela **SIV › Frota**, o cartão de um veículo **Em rota** mostra **Motorista**, **Destino**, **Saída** (data, hora, quilometragem e há quanto tempo) e a **Obs** da saída.

1. Em **Km de retorno**, digite a quilometragem do painel.
2. **Observação** (opcional).
3. Clique em **Registrar retorno**. Aparece "Retorno registrado. N km nesta viagem." e o veículo volta a **No Clube**.

O Lara recusa, com aviso, o retorno com quilometragem **menor que a de saída** ou uma viagem acima do limite de quilometragem permitido para uma viagem só. Se o número estiver certo, marque **Confirmar mesmo com quilometragem fora do esperado** e envie de novo: a viagem fica marcada como "km a conferir", para alguém revisar depois.

### Viagem "Aguardando baixa"

Nada fecha sozinho: só quem viu o carro voltar sabe a quilometragem. A viagem aberta há mais tempo que o limite (o painel informa quantas horas, normalmente 12h) fica destacada como **Aguardando baixa** — quase sempre é um retorno que ninguém registrou. Registre o retorno com a quilometragem atual do carro.

### Saída registrada por engano

No cartão do veículo em rota, clique em **Cancelar saída (registro errado)** e confirme. A viagem fica como **Cancelada** no histórico e o veículo volta a ficar disponível. O cancelamento exige também a permissão **SIV › Viagens**.

## Consultar o histórico de viagens da frota
<!-- telas: fleet.trips -->

Na tela **SIV › Viagens** ("Histórico de viagens") ficam todas as saídas e retornos, os registrados pela guarita e os feitos no Lara.

Filtros:

- **Veículo** e **Situação** (Em rota, Concluída ou Cancelada).
- **Motorista**: nome ou matrícula.
- **Saída de** e **Saída até**: período.
- **Somente viagens com quilometragem a conferir**: as viagens em que alguém confirmou uma quilometragem fora do esperado.

Clique em **Filtrar**; **Limpar** tira os filtros.

Colunas: **Veículo** (com a placa), **Motorista** (com a matrícula, quando é funcionário cadastrado), **Destino** (com as observações), **Saída** e **Retorno** (data, hora e quilometragem), **Km** rodados e **Situação**. A etiqueta **km a conferir** aponta as viagens a revisar.

## Corrigir a quilometragem de uma viagem
<!-- telas: fleet.trips -->

Quando a portaria registrou a quilometragem errada (um zero a mais, um número trocado), corrija em **SIV › Viagens**. É preciso a permissão **SIV › Corrigir a quilometragem de viagens registradas**, liberada na tela de Setores.

1. Ache a viagem. O filtro **Somente viagens com quilometragem a conferir** costuma trazer as erradas.
2. Na linha da viagem, clique em **Corrigir km**.
3. Digite a **Km de saída** e a **Km de retorno** certas, com o número inteiro do painel. Viagem ainda **Em rota** só tem a km de saída.
4. Escreva o **Motivo da correção** (ex.: "porteiro digitou 452100 no lugar de 45210") e clique em **Salvar correção**.

Aparece "Quilometragem corrigida." com os km rodados da viagem. O Lara recalcula os km rodados e a **km atual do veículo**, que passa a ser a da última viagem dele. Assim, uma km errada para cima deixa de travar as próximas saídas. A viagem perde a etiqueta **km a conferir**.

O número antigo não some: na coluna **Situação**, **km corrigida (N)** abre o histórico com a data, quem corrigiu, o antes e o depois e o motivo.

Se a correção ainda não fecha com a viagem anterior ou a seguinte do mesmo carro, o Lara salva assim mesmo e mostra um aviso **Atenção** dizendo qual delas conferir. A viagem continua como **km a conferir**. Corrija a outra também, se for o caso.

Não dá para corrigir viagem **Cancelada**. Retorno menor que a saída é recusado.

O botão **Painel da frota** leva para **SIV › Frota** (para quem tem essa permissão).

## Cadastrar ou desativar um veículo da frota
<!-- telas: fleet.vehicles -->

Na tela **SIV › Veículos**, clique em **Novo veículo**.

1. **Nome** (obrigatório e único): como a portaria chama o carro, ex.: "Celta". A guarita encontra o carro por esse nome, mesmo sem acento.
2. **Placa** (opcional): também identifica o carro. Com placa, o veículo ativo **abre a cancela da diretoria** sozinho.
3. **Descrição**: modelo, cor, ano.
4. **Quilometragem atual**: só o ponto de partida; depois, quem atualiza são as saídas e os retornos.
5. **Ativo (aparece para a portaria)**: deixe marcado.
6. Salve. Aparece "Veículo cadastrado.".

A lista mostra **Nome**, **Placa**, **Descrição**, **Km atual**, número de **Viagens** e **Situação** (Ativo ou Inativo). A portaria só enxerga os ativos.

Para tirar um carro de uso (vendido, quebrado), clique no lápis, desmarque **Ativo** e salve: ele some da portaria e do painel da Frota, **perde a liberação da cancela** e o histórico fica guardado. A lixeira exclui de vez, mas só funciona para veículo **sem nenhuma viagem**.

## Dúvidas comuns

### Por que a foto do carro não aparece ("Sem foto deste acesso")?
<!-- telas: parking.search -->

As câmeras guardam as fotos por pouco tempo. O Lara copia a foto na primeira vez que alguém busca a placa; de uma passagem antiga só existe foto se alguém buscou enquanto ela ainda estava disponível. A foto também falta quando o servidor das câmeras está fora do ar — nesse caso, tente de novo em alguns minutos. Se nenhuma foto recente aparece, avise a TI.

### A busca não encontra nenhum acesso da placa
<!-- telas: parking.search -->

A tela mostra "Nenhum acesso encontrado para a placa ... em ...". Confira a **Data do acesso** (vem com hoje) e a placa — a câmera pode ter lido um caractere errado. Os pedidos de carro de aplicativo para a placa aparecem mesmo sem leitura da câmera.

### A busca por pessoa não encontra ninguém
<!-- telas: parking.search -->

Confira a grafia, ou busque pelo CPF ou pela matrícula. Matrícula só encontra sócio: terceirizado e freelancer são por nome ou CPF. Se aparecer o aviso "O MultiClubes não respondeu", a lista veio sem sócios — tente de novo em alguns minutos.

### A pessoa entrou, mas nenhuma placa aparece
<!-- telas: parking.search -->

"Nenhuma leitura da câmera nesse instante" quer dizer que a câmera não leu nenhum carro perto do horário da entrada: normalmente a pessoa entrou a pé. Para sócio, só contam as entradas pelas Portarias A e B, que são as que têm câmera.

### "O período pode ter no máximo 12 horas" (ou 31 dias)
<!-- telas: parking.search -->

A busca por horário aceita até 12 horas e a busca por pessoa até 31 dias. Divida o período em partes menores.

### Por que aparece "Visitante" no lugar do nome do sócio?
<!-- telas: parking.search -->

A catraca registrou uma passagem no mesmo instante, mas sem cadastro de sócio correspondente. Também pode ser outra pessoa que passou a pé na mesma hora: a ligação entre carro e catraca é feita pelo horário.

### "Esta identificação já está cadastrada para..."
<!-- telas: electric-vehicles.index -->

Já existe uma moto elétrica ativa com essa identificação, e a mensagem diz em nome de quem. Se a moto mudou de dono, dê baixa no cadastro antigo e salve de novo: o que você preencheu e as fotos continuam na tela. Se não mudou, confira se o número foi digitado certo.

### Não acho o sócio para cadastrar a moto elétrica
<!-- telas: electric-vehicles.index -->

A busca do cadastro só traz sócios **ativos**, de títulos ativos. Confira a matrícula ou tente pelo CPF. Se o sócio estiver inativo no MultiClubes, regularize lá primeiro. "O MultiClubes não respondeu" quer dizer que o sistema está fora do ar: tente de novo em alguns minutos.

### "Esta placa já está cadastrada."
<!-- telas: parking-authorizations.index -->

A placa já está na lista da diretoria (a comparação ignora hífen, espaço e maiúsculas). Procure-a com a busca da tela **SIV › Placas Diretoria** e edite a existente em vez de criar outra.

### A placa da diretoria está na lista e a cancela não abre
<!-- telas: parking-authorizations.index -->

Veja o **Status**: placa **Expirada** não abre — edite e mude a **Data de Validade**. Se estiver válida, a câmera pode ter lido a placa errado; na urgência, use o **Push manual** da mesma tela para abrir a cancela.

### "Falha ao acionar a cancela. Verifique a conexão com o dispositivo."
<!-- telas: parking-authorizations.index -->

O computador não conseguiu falar com o equipamento da cancela. O Push manual só funciona a partir da rede do clube; confira se você está conectado nela e tente de novo. Persistindo, avise a TI.

### O motorista foi recusado ao registrar a saída da frota
<!-- telas: fleet.index -->

A mensagem traz o motivo. "Não pode retirar veículo da frota: Férias até ...", "Desligado em ..." ou um afastamento vêm do cadastro do módulo Funcionários: o funcionário não está apto naquele dia e não há como forçar. "Nenhum funcionário encontrado para ..." quer dizer que a matrícula ou o CPF digitado não existe — confira o número ou digite o nome do motorista.

### "O veículo ... já saiu em ... e ainda não teve o retorno registrado."
<!-- telas: fleet.index -->

O carro tem uma viagem aberta. Registre o **retorno** no cartão dele em **SIV › Frota** antes da nova saída. Se a saída anterior foi lançada por engano, use **Cancelar saída (registro errado)**.

### "A quilometragem informada é menor que a última registrada" ou "acima do limite"
<!-- telas: fleet.index -->

Confira o hodômetro. Se o número estiver certo (painel trocado, erro num registro anterior), marque a caixa de confirmação do cartão e envie de novo. A viagem fica marcada como "km a conferir" e aparece no filtro **Somente viagens com quilometragem a conferir** de **SIV › Viagens**.

### "Corrigir km" não aparece em SIV › Viagens
<!-- telas: fleet.trips -->

O botão só aparece para quem tem a permissão **SIV › Corrigir a quilometragem de viagens registradas** e não aparece em viagem **Cancelada**. Peça a liberação ao responsável pelo seu setor.

### "Este veículo tem viagens registradas. Desative-o em vez de excluir."
<!-- telas: fleet.vehicles -->

Veículo com histórico não pode ser apagado. Edite-o e desmarque **Ativo (aparece para a portaria)**: ele sai da portaria e da cancela, e as viagens antigas ficam guardadas.

### "Esta placa já está cadastrada em outro veículo."
<!-- telas: fleet.vehicles -->

Outro veículo da frota já usa essa placa. Procure na lista de **SIV › Veículos** e corrija o cadastro duplicado. O **Nome** também não pode se repetir entre veículos.
