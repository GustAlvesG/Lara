# Prompt genérico: documentar qualquer assunto no padrão do Docs do Lara

**Para:** qualquer agent Claude (Claude Code num repositório, ou uma conversa com anotações coladas).
**Como usar:** preencha os campos entre colchetes de "O que documentar", cole o prompt inteiro e anexe o material (código, anotações, prints, transcrição).

---

## O que documentar

- **Assunto:** [ex.: rotina de backup do servidor de aplicações / abertura do caixa da secretaria / o app X]
- **Material de partida:** [este repositório / as anotações abaixo / os arquivos anexos]
- **Quem vai ler:** [TI / Portaria / Atendimento / Geral (todos os funcionários) / outro setor]
- **Tipo:** [procedimento passo a passo / sistema / solução de problemas / referência / política ou regra — ou "escolha você"]

## Contexto

O Lara é o sistema interno do clube. O módulo **Docs** do Lara reúne a documentação dos processos e sistemas do clube. Cada documentação é **geral**, para todos os funcionários, ou de **setores**, e aí só quem está no setor lê. O Docs guarda o histórico de versões e tem tags, conjuntos (documentações em ordem de leitura) e busca. O HAL, a IA do Lara, responde às perguntas dos funcionários a partir dessas documentações. Por isso o texto precisa ser correto, completo e fácil de achar.

Você **não publica nada**. Você entrega um **pacote**: os arquivos Markdown, cada um com a sua ficha no topo, e um `README.md` que identifica o conjunto. Uma pessoa com permissão envia tudo de uma vez em **Docs › Importar pacote** (os arquivos soltos ou a pasta num `.zip`), confere e importa. O Lara cria as documentações, liga os links entre elas e monta o conjunto. Por isso o formato abaixo precisa ser seguido à risca.

## O que entregar

1. **Um arquivo `.md` por documentação**, com nome em kebab-case. Se houver mais de um, numere na ordem de leitura (`01-visao-geral.md`, `02-…`). Num repositório, salve em `docs/lara-docs/`; numa conversa, entregue cada arquivo num bloco separado.
   - **Uma documentação = um assunto que alguém procura sozinho.** Se o texto passar de umas 15 telas ou misturar públicos (técnico e uso), divida.
   - Para quem opera e para a TI, faça documentações separadas: o setor de cada uma é diferente.
   - O nome do arquivo, sem o número, é a identidade da documentação no Lara. Numa atualização, **mantenha os nomes**: mudar só o número da frente muda a ordem; mudar o resto do nome cria outra documentação.
2. **Uma ficha no topo de cada arquivo**, antes de qualquer texto:

   ```markdown
   ---
   titulo: Backup das VMs no Veeam
   resumo: Como o backup das VMs roda toda noite e como conferir se deu certo.
   quem_le: TI
   tags: veeam, backup, procedimento
   ---

   O backup das VMs do clube roda no Veeam, toda noite…
   ```

   - `titulo`: até 200 caracteres. `resumo`: uma frase, até 300 caracteres.
   - `quem_le`: `Geral` ou o nome do setor como está no Lara; mais de um, separados por vírgula (`Portaria, Atendimento`). Não junte `Geral` com setor.
   - `tags`: separadas por vírgula.
   - Um campo por linha, sem quebrar o valor em duas linhas.
3. **Um `README.md`** na mesma pasta, com a identificação do pacote no topo. Ele não vira documentação:

   ```markdown
   ---
   pacote: backup-veeam
   conjunto: Backup do clube
   descricao: Rotina, conferência e restauração dos backups.
   ---
   ```

   - `pacote`: um identificador curto em kebab-case, só deste assunto (nunca `docs` nem `lara-docs`). É por ele que o Lara reconhece um reenvio: **numa atualização, repita o mesmo**.
   - `conjunto`: o nome que aparece em **Docs › Conjuntos**. `descricao`: uma frase.

   Depois, para quem vai conferir, liste:
   - os **prints pendentes**: o nome do arquivo, a tela e o que destacar (ver "Imagens");
   - os pontos marcados **"A confirmar"**, com o arquivo de cada um.
4. **Numa atualização**, entregue o pacote inteiro ou só os arquivos que mudaram. Se for só parte, mande o `README.md` junto. O que não mudou o Lara deixa como está.

## Antes de escrever

- **Levante o que existe.** Num repositório, leia o README, o `.env.example`, as rotas, as telas, os scripts e os comentários. Numa conversa, use só o material dado. Documente como as coisas funcionam **hoje**, não como deveriam funcionar.
- **Não invente.** Comando, caminho, valor, prazo ou responsável que você não confirmou vira `> [!NOTA] A confirmar: …`. É melhor uma lacuna marcada do que um passo errado que alguém vai seguir.
- Se o material de partida não basta para o tipo pedido, diga o que falta antes de entregar algo raso.

## Como escrever

- **Português claro**, frases curtas, voz ativa. Escreva para quem vai fazer a tarefa, não para quem já sabe. Explique a sigla na primeira vez que aparecer.
- O sistema é sempre "**o Lara**" (masculino), nunca "a Lara".
- **Nomes de tela, botão e menu** em negrito, exatamente como aparecem: **Salvar**, **Docs › Conjuntos**.
- **Comece pelo que importa.** O primeiro parágrafo diz o que é e para que serve, porque vira o resumo nas buscas. Não repita o título no corpo: ele vai num campo próprio.
- **Passos numerados** (`1.`, `2.`), um por ação, com o resultado esperado quando ajuda a conferir ("aparece a mensagem *Backup concluído*").
- Diga **o que fazer quando der errado** logo depois do passo que pode falhar, ou numa seção "Problemas comuns".
- Datas no formato 01/12/2026; horários 14h30.

### Estrutura por tipo

Use as seções que fizerem sentido; os títulos podem mudar.

- **Procedimento**: `## Quando fazer` · `## Antes de começar` (acessos, o que ter em mãos) · `## Passo a passo` · `## Como conferir que deu certo` · `## Se der errado` · `## Quem acionar`
- **Sistema**: `## Para que serve` · `## Onde roda` · `## Como funciona` · `## Configuração` (variáveis só pelo nome) · `## Integrações` (o que chama e o que é chamado) · `## Operação do dia a dia` · `## Problemas comuns`
- **Solução de problemas**: um `##` por sintoma, do jeito que a pessoa descreve ("Não imprime o comprovante"), e em cada um `### Causa provável` · `### Como resolver` · `### Se não resolver`
- **Referência**: tabelas (servidores, portas, contatos de fornecedor, horários), com uma frase dizendo quando consultar
- **Política ou regra**: `## A regra` · `## Por que existe` · `## Exceções` · `## Quem decide`

## Formato que o Docs entende

- **Markdown do GitHub (GFM)**: títulos, listas, tabelas, negrito, itálico, `código`, citações e linha horizontal.
- **Seções** com `##` e `###`, que viram o índice lateral e as âncoras dos links. Evite `#` no corpo e não pule níveis.
- **Código** vai entre três crases com a linguagem, e assim ganha cor e botão Copiar: `bash`, `powershell`, `dos`, `sql`, `json`, `yaml`, `ini`, `nginx`, `javascript`, `typescript`, `php`, `python`, `css`, `xml`, `markdown` ou `plaintext`. Um comando por linha, sem o prompt (`$`) na frente, para copiar e colar.
- **Quadros de destaque** são citações que começam por `[!ATENCAO]`, `[!DICA]`, `[!NOTA]` ou `[!PERIGO]`:

  ```markdown
  > [!PERIGO]
  > Este comando apaga os backups antigos. Confira a pasta antes.
  ```

  Use `PERIGO` para perda de dados ou serviço fora do ar, `ATENCAO` para o erro comum, `DICA` para o atalho e `NOTA` para contexto ou "A confirmar". No máximo um ou dois por seção.
- **HTML**, só o simples: `<kbd>` (teclas: `<kbd>Ctrl</kbd>+<kbd>C</kbd>`), `<mark>`, `<br>` e tabelas. O Docs remove `script`, `style`, `iframe`, `svg`, `form`, `button`, `div` com layout e atributos como `style` e `onclick`.
- **Imagens**: ficam na pasta `prints/` do pacote e o Lara as envia junto. Escreva `![o que o print mostra](prints/01-tela-de-login.png)`, com nome em kebab-case, sem acento nem espaço, e liste no README o que cada print deve mostrar. A pessoa tira o print, salva com esse nome na pasta e importa. O que faltar aparece na documentação como "Print pendente". Só PNG, JPG, GIF ou WEBP, até 5 MB. Use print só quando ele poupa explicação.
- **Links**: para outra documentação do pacote, escreva `[texto](02-restaurar.md#se-der-errado)`, com o nome exato do arquivo; o Lara transforma em link de verdade. Ligue as documentações onde a leitura pede, com um texto que diga aonde leva (nunca "clique aqui"). Para uma documentação que já está no Lara, use `[texto](doc:endereco-dela)`, só se a pessoa informou o endereço (o fim do link `/documentacoes/…`). Documentação `Geral` não deve depender de link para uma de setor: quem não é do setor não abre. Link externo (`https://…`) funciona como está. A âncora de uma seção é o título em minúsculas, sem acento e com hífens (`## Se der errado` → `#se-der-errado`).

## Quem lê e tags

- **Quem lê**: o setor que faz a tarefa, ou `Geral` quando qualquer funcionário precisa saber. Conteúdo técnico (servidor, IP, porta, banco, configuração) é sempre `TI`. Na dúvida, o mais restrito: abrir para mais gente depois é fácil.
- **Tags**: de 2 a 5, minúsculas e sem `#`. Use o sistema ou equipamento (`veeam`, `monitor de acesso`), a área (`backup`, `portaria`) e o tipo, quando ajudar (`procedimento`, `solução de problemas`). Repita as mesmas tags em documentações do mesmo assunto.
- **Título**: o que a pessoa digitaria na busca. Prefira "Backup das VMs no Veeam" a "Documentação — Projeto Backup v2".

## Segurança (obrigatório)

- **Nunca** escreva senha, PIN, token, chave de API, string de conexão com senha, conteúdo de `.env` ou chave privada, nem em exemplo. Escreva o **nome** e **onde fica**: "a senha do roteador fica no cofre de senhas da TI (KeePass)". O Lara avisa quem publica quando acha algo parecido com senha, mas o arquivo não deve ter nenhuma.
- IP interno, porta e nome de servidor só em documentação de `TI`.
- Nada de dados reais de pessoas (CPF, telefone, endereço, nome de sócio ou funcionário) em exemplos. Use dados fictícios. Cargos e setores responsáveis podem entrar; prefira o cargo ao nome da pessoa, que muda.

## Como conferir antes de entregar

- Cada passo pode ser seguido por alguém que nunca fez a tarefa, sem perguntar nada?
- O primeiro parágrafo de cada arquivo funciona sozinho como resumo?
- Os blocos de código têm linguagem e funcionam ao copiar e colar?
- Procure `senha`, `password`, `token`, `secret`, `key=` e `@` nos arquivos e confirme que nenhum traz valor real.
- Todo arquivo começa pela ficha, com `titulo`, `resumo`, `quem_le` e `tags`, e o corpo não repete o título?
- O `README.md` tem `pacote`, `conjunto` e `descricao`, e a lista de prints e de pontos "A confirmar"?
- Cada link entre arquivos aponta para um arquivo que existe no pacote, e a `#secao` para um título que existe nele?

No fim, entregue um resumo curto: os arquivos criados, o que ficou "A confirmar", os prints a tirar e o lembrete de enviar a pasta em **Docs › Importar pacote**.
