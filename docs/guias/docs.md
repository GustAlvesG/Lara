---
modulo: Docs
palavras: documentação, documentacao, docs, tutorial, procedimento, processo, passo a passo, manual, instrução, como funciona, backup, servidor, configuração, wiki, base de conhecimento, artigo, ler, leitura, concluída, concluir, progresso, conjunto, trilha, assunto, tag, setor, histórico, versão, versão antiga, comparar, restaurar, markdown, html, código, script, comando, tabela, quadro de atenção, link para outra documentação, imagem, print, rascunho, arquivar, quem leu, importar, importar pacote, enviar vários arquivos, zip, upload, várias documentações, links automáticos, print pendente
---

# Docs — guia de uso

O módulo **Docs** guarda a documentação dos processos do clube: como um serviço funciona, o passo a passo de uma tarefa, as configurações de um servidor, as decisões tomadas. Cada documentação tem **setores** (quem lê), **tags**, **histórico de alterações** e o seu **progresso de leitura**. Documentações sobre o mesmo assunto podem ser juntadas num **conjunto**, na ordem de leitura.

Ler não pede permissão: todo mundo que entra no Lara vê as documentações **gerais** e as dos **setores em que está**. Documentação de outro setor não aparece nem na busca.

## Quem faz o quê

| Para | Permissão (como aparece na tela Setores) |
|---|---|
| Ler as documentações gerais e as do seu setor, marcar como concluída, ver o histórico | Nenhuma: é de todo mundo |
| Escrever documentações novas, editar as gerais e as dos seus setores, restaurar uma versão antiga, importar um pacote, montar conjuntos | Docs › Escrever e editar as documentações gerais e as dos próprios setores, e montar conjuntos |
| Ler e editar documentações de qualquer setor, arquivar, excluir, excluir conjuntos e ver quem leu | Docs › Documentações de qualquer setor: ler, editar, arquivar, excluir e ver quem leu |

Quem libera é a TI ou a Gerência, na tela **Setores** (ou só para uma pessoa, na tela **Usuários**); o coordenador do setor pede a liberação e coloca a equipe no setor pela tela **Meu setor**. Sem a permissão de escrever, os itens **Nova documentação** e **Importar pacote** não aparecem no menu.

## Guias de uso e documentação técnica do Lara
<!-- telas: club-docs.collections.index -->

Na tela **Docs › Conjuntos** ficam, além dos conjuntos que os setores montam, três que O Lara cria a partir das próprias documentações:

- **Guias de uso**: um guia por módulo, o passo a passo de cada tela. Abre para **todos os setores**.
- **O Lara — documentação técnica** e **O Lara — funcionalidades**: como o sistema foi feito. Só a **TI** lê.

Essas documentações vêm do próprio Lara e são atualizadas a cada nova versão do sistema. Por isso não têm botão **Editar** nem **Arquivar**: aparece o aviso "Vem do repositório do Lara". Encontrou algo errado num guia? Avise a TI.

Os três **conjuntos**, ao contrário, se editam como qualquer outro (botão **Editar** no cartão ou dentro do conjunto): dá para mudar o nome, a ordem, tirar ou pôr documentações. Quando sai um guia novo, ele entra sozinho no fim do conjunto; o que você tirou não volta.

O atalho **Documentação**, no menu das suas iniciais, abre o Docs.

## Encontrar uma documentação
<!-- telas: club-docs.index -->

Na tela **Docs › Documentações** aparecem as documentações que você pode ler, em cartões. Cada cartão mostra o título, o resumo, para quem ela é (**Geral** ou os nomes dos setores), as tags e um selo com a **sua leitura**: Não lida, Lendo, Concluída ou Atualizada desde a sua leitura.

Para achar o que procura:

- **Busca**: procura no título, no resumo, no texto inteiro e nas tags.
- **Setor**, **Conjunto**, **Leitura** e **Situação**: filtros ao lado da busca. Em Leitura, "Não lidas" mostra o que você ainda não abriu e "Atualizadas desde a leitura" mostra o que mudou depois que você concluiu.
- **Tags**: clique numa tag da faixa de cima (ou na tag de uma documentação) para ver só as que têm aquela tag. Clique de novo para tirar o filtro.

Os números da faixa do alto também são atalhos: "Ainda não lidas" e "Atualizadas desde a sua leitura" abrem a lista já filtrada.

## Ler uma documentação e marcar como concluída
<!-- telas: club-docs.index -->

Na tela **Docs › Documentações**, clique no cartão. A leitura mostra, no alto, para quem ela é, quem criou, o tempo de leitura e a versão. Ao lado fica o índice **Nesta documentação**, que acompanha a rolagem: clique num título para pular até ele.

Nos **blocos de código** (comandos, scripts, configurações), o botão **Copiar** no canto copia o código inteiro, sem precisar selecionar. Os links com uma setinha levam a outra documentação.

Enquanto você lê, a barra fina no topo da tela e o quadro **Sua leitura** mostram quanto já foi lido. No fim da página, clique em **Marcar como concluída**. Se a documentação mudar depois (uma versão nova que não seja só correção pequena), ela volta a aparecer como **Atualizada desde a sua leitura**, com o link **Ver o que mudou**. Marcou sem querer? Clique em **Desmarcar**.

Ninguém é obrigado a ler: o progresso é para você acompanhar o que já leu.

## Escrever uma documentação nova
<!-- telas: club-docs.create -->

No menu **Docs › Nova documentação** (ou no botão **Nova documentação** da lista), preencha:

1. **Título** e **Resumo** (uma ou duas frases: aparece no cartão e no topo da leitura).
2. **Quem lê**: **Geral** (todo mundo) ou **Só alguns setores**. Você escolhe entre os seus setores; quem gerencia as documentações escolhe qualquer um.
3. **Situação**: **Publicada** (aparece para quem lê) ou **Rascunho** (só quem pode editar vê; publique depois).
4. **Tags**: digite e tecle **Enter** para cada tag, como nos Avisos. As tags já usadas aparecem embaixo: clique para acrescentar.
5. O **Texto**, numa das três abas (veja a seção seguinte).
6. Clique em **Salvar**.

O endereço da documentação é criado a partir do título e não muda depois, mesmo que o título mude.

Se o texto tiver algo parecido com uma senha ou um token, O Lara salva mas avisa a linha. Senha de verdade fica no cofre de senhas: troque por `********`. Lembre que a versão salva fica no histórico, então troque também a senha que vazou.

## Importar várias documentações de uma vez
<!-- telas: club-docs.import.create -->

Quando um assunto tem vários arquivos `.md` (por exemplo, os que o Claude gera), não precisa criar um por um. Em **Docs › Importar pacote**, O Lara cria todas as documentações, faz os links entre elas e monta o conjunto na ordem de leitura.

1. Arraste os arquivos para a tela, ou clique para escolher. Pode ser um `.zip` com a pasta inteira. Junte o `README.md` e as imagens, se houver.
2. Clique em **Conferir**. Nada é gravado ainda.
3. Se aparecer **Nome do conjunto**, digite e clique em **Conferir** de novo. Se já importou esse pacote antes, use o mesmo nome.
4. Confira cada documentação: título, resumo, **Quem lê**, tags e situação. Os avisos em amarelo mostram o que merece atenção: link para arquivo que não veio, print que falta, algo parecido com senha. **Ver o texto** mostra o conteúdo.
5. Clique em **Importar**. Entra tudo ou nada: se algo falhar, nenhuma documentação é criada pela metade.

Para os links saírem sozinhos, o texto precisa citar o outro arquivo pelo nome, como em `[como restaurar](02-restaurar.md)`. A ordem do conjunto vem do número no começo do nome dos arquivos.

Se a ficha do arquivo não diz quem lê, ou cita um setor que não existe, você precisa escolher antes de importar. Arquivo com algo parecido com senha vem marcado como **Rascunho**.

## Reenviar um pacote atualizado
<!-- telas: club-docs.import.create -->

Mudou algum arquivo? Envie o pacote de novo em **Docs › Importar pacote** (inteiro, ou só o que mudou junto com o `README.md`). O Lara reconhece cada documentação pelo nome do arquivo, sem contar o número, e mostra a situação:

- **Nova**: será criada.
- **Atualizada**: o arquivo mudou; vira uma versão nova, e a anterior fica no **Histórico**.
- **Sem mudança**: fica como está.
- **Editada pela tela**: alguém corrigiu no Lara depois da última importação. A correção é mantida. Para trocar pelo arquivo, escolha **Atualizar com o arquivo**.
- **Sem permissão**: já existe e você não pode editá-la.

Quem lê continua como está no Lara, mesmo que o arquivo diga outra coisa. Documentação que não veio no envio não é apagada.

## Usar o editor: código, tabela, quadros, imagem e link
<!-- telas: club-docs.create -->

O bloco **Texto** tem três abas: **Editor visual** (o padrão, como um editor de texto), **Markdown** e **HTML**. A **prévia** ao lado mostra a documentação como ela vai sair. **Esconder prévia** dá mais espaço para escrever.

Na barra do **Editor visual**:

- **Título** e **Subtítulo**: viram o índice lateral da leitura. Use para dividir o texto em seções.
- **</>**: código no meio da frase (nome de arquivo, comando curto).
- **Bloco de código**: pergunta a linguagem (powershell, sql, bash, cmd, php, json, html…) e cria o bloco com as cores certas. Selecione o código antes de clicar, ou cole dentro do bloco depois: dentro do bloco, o texto colado entra exatamente como foi copiado.
- **Tabela**: pergunta colunas e linhas (ex.: 3x4).
- **Atenção**, **Dica** e **Obs.**: quadros de destaque (grená, verde e cinza).
- **Documentação**: link para outra documentação (veja abaixo).
- **Imagem**: envia um print ou foto (PNG, JPG, GIF ou WEBP, até 5 MB). A imagem fica no servidor de arquivos do clube e só abre para quem está logado no Lara. Se aparecer "O servidor de arquivos (FTP) não respondeu", tente de novo em alguns minutos.

Texto colado de outro lugar entra sem a formatação de lá: formate aqui.

Na aba **Markdown**, os botões inserem o trecho pronto, e **Abrir arquivo .md** traz um arquivo inteiro. Quadros são citações que começam com `[!ATENCAO]`, `[!DICA]` ou `[!NOTA]`. O texto do editor visual **não** é convertido para Markdown. O contrário funciona: ao voltar do Markdown para o editor visual, O Lara converte o texto.

## Anexar arquivos a uma documentação
<!-- telas: club-docs.index -->

Planilha, PDF, manual do fornecedor, script ou `.zip` vão como anexo, na seção **Anexos** da documentação (abaixo do texto). A documentação precisa estar salva: anexo se põe na página dela, não no editor.

1. Abra a documentação e desça até **Anexos**.
2. Clique em **Escolher arquivos** e selecione um ou mais (até 10 de uma vez, 20 MB cada, 30 por documentação).
3. Clique em **Anexar**.

Quem lê a documentação baixa os anexos; PDF e imagem abrem no navegador. Quem edita tira um anexo em **Tirar**: ele sai da página, mas continua no **Histórico**, de onde quem edita ainda o baixa. Os arquivos ficam no servidor de arquivos do clube, não no Lara.

Não são aceitos cofre de senhas (`.kdbx`), chaves e certificados (`.pem`, `.key`, `.pfx`), `.env`, programas (`.exe`) e páginas (`.html`, `.svg`). Se um arquivo de texto (`.txt`, `.ini`, `.ps1`, `.sql`…) tiver algo com cara de senha, o Lara avisa a linha, como faz com o texto.

## Colocar um link para outra documentação
<!-- telas: club-docs.create -->

No editor, selecione o texto que vai virar link e clique em **Documentação** (ou **Link para documentação**, no Markdown e no HTML). Busque pelo título e clique na documentação, ou num dos títulos dela para levar direto àquele trecho.

O link continua funcionando se o título da outra documentação mudar. Quem não pode ler a outra documentação (por ser de outro setor, ou por ter sido excluída) vê o texto riscado, marcado como "Documentação indisponível", sem o título dela. No fim da leitura, **Citada em** lista as documentações que apontam para aquela.

## Editar, ver o histórico e voltar uma versão
<!-- telas: club-docs.index -->

Na leitura, clique em **Editar** (aparece para quem pode editar aquela documentação). Ao salvar, O Lara cria uma **versão nova**: nada é sobrescrito. Preencha **O que mudou** para o histórico. Se foi só um erro de digitação, marque **Correção pequena**: assim quem já concluiu a leitura não recebe o aviso de documentação atualizada.

Se outra pessoa salvar a mesma documentação enquanto você edita, O Lara não passa por cima: avisa quem salvou e quando, mantém o seu texto na tela e pede para você conferir. Depois, marque **Salvar mesmo assim**. A versão da outra pessoa continua no histórico.

Na leitura, **Histórico** mostra todas as versões, com quem salvou, quando e o que mudou. Em cada uma:

- **Ler**: abre a versão antiga.
- **O que mudou**: compara com a versão anterior, linha a linha (verde = linha nova, vermelho = linha tirada). Para comparar duas quaisquer, escolha no alto e clique em **Comparar**.
- **Tornar atual**: a versão antiga vira a atual. Ela é copiada para uma versão nova, então nada é apagado.

## Montar e seguir um conjunto
<!-- telas: club-docs.collections.index -->

Na tela **Docs › Conjuntos** ficam as documentações agrupadas por assunto (ex.: "Backups"), com o seu progresso em cada conjunto. Ao abrir um conjunto, as documentações aparecem em ordem; **Começar** ou **Continuar** abre a primeira que você ainda não concluiu. Lendo pelo conjunto, a leitura ganha **Anterior** e **Próxima**.

Para montar um, quem escreve documentações clica em **Novo conjunto**, dá título e descrição e acrescenta as documentações buscando pelo título. As setas mudam a ordem e o **x** tira a documentação do conjunto. Um rascunho pode entrar: ele guarda o lugar, mas só aparece para quem lê depois de publicado. Ao abrir o conjunto, quem edita vê os rascunhos dele e pode clicar em **Publicar todos**.

Cada pessoa vê, de um conjunto, só as documentações que pode ler. Por isso as de outros setores que já estavam lá continuam no conjunto quando você o edita, mesmo sem aparecerem para você.

## Arquivar, excluir e ver quem leu
<!-- telas: club-docs.index -->
<!-- permissoes: documentacoes.gerenciar -->

Quem gerencia as documentações tem, na leitura, o quadro **Gerenciar**:

- **Quem leu**: quem abriu, quanto leu e quem concluiu (e quando).
- **Arquivar**: tira a documentação da lista, mas o endereço e os links continuam abrindo, com o aviso "Arquivada". Para ver as arquivadas, use o filtro **Situação › Arquivadas**. **Desarquivar** devolve à lista.
- **Excluir**: some da lista e da busca; os links para ela ficam como indisponíveis.

## Dúvidas comuns

### Por que não acho uma documentação que um colega citou?
<!-- telas: club-docs.index -->

Ela deve ser de um setor em que você não está, ou ainda é rascunho. Documentação de setor só aparece para quem está no setor. Peça ao coordenador para colocar você no setor (tela **Meu setor**) ou peça a quem escreveu para deixá-la geral.

### Por que o botão Editar não aparece?
<!-- telas: club-docs.index -->

Editar pede a permissão de escrever documentações, e só vale para as gerais e as dos seus setores. Documentação de outro setor só quem gerencia as documentações edita. Os guias de uso e a documentação técnica do Lara não se editam por aqui: vêm do próprio Lara (aviso "Vem do repositório do Lara").

### Posso escrever em Markdown ou colar um arquivo .md?
<!-- telas: club-docs.create -->

Pode. Na aba **Markdown**, cole o texto ou use **Abrir arquivo .md**. Tabelas, listas, código com três crases e a linguagem (ex.: ```` ```powershell ````) funcionam.

### Importei um pacote e aparece "Print pendente"
<!-- telas: club-docs.import.create -->

O texto pede uma imagem que não veio no pacote. Salve o print com o nome que o texto pede, na pasta `prints`, e reenvie o `.zip`. Ou abra a documentação, clique em **Editar** e coloque a imagem no lugar do aviso.

### Onde estão as documentações do site antigo (docs.clubedosfuncionarios.com.br)?
<!-- telas: club-docs.index -->

Vieram para cá, com o mesmo setor e as mesmas tags. A primeira versão no **Histórico** diz "Importada do site antigo". As imagens passaram a ficar no Lara e os links entre elas abrem aqui. O progresso de leitura não veio: todo mundo começa do zero. Ficaram de fora só as que estavam vazias ou só falavam do site antigo. As senhas que estavam no texto foram trocadas por `********`.

### Aparece "O servidor de arquivos (FTP) não respondeu" ao anexar ou baixar
<!-- telas: club-docs.index -->

Os anexos ficam no servidor de arquivos do clube, e ele não respondeu naquela hora. Tente de novo em alguns minutos. Se continuar, avise a TI. O texto da documentação continua abrindo normalmente.

### Apaguei um trecho sem querer. Perdi?
<!-- telas: club-docs.index -->

Não. Abra o **Histórico**, ache a versão de antes, confira em **O que mudou** e clique em **Tornar atual**. Nenhuma versão é apagada.

### O HAL responde sobre as documentações?
<!-- telas: club-docs.index -->

Responde, sobre as que você pode ler: as gerais e as dos seus setores. Ele nunca conta o que está numa documentação de outro setor, nem em rascunho.
