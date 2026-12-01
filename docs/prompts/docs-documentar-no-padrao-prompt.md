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

Você **não publica nada**. Você entrega os arquivos Markdown e uma ficha de cada um. Uma pessoa com permissão cria cada documentação no Lara em **Docs › Nova documentação › aba Markdown › Abrir arquivo .md** e publica.

## O que entregar

1. **Um arquivo `.md` por documentação**, com nome em kebab-case. Se houver mais de um, numere na ordem de leitura (`01-visao-geral.md`, `02-…`). Num repositório, salve em `docs/lara-docs/`; numa conversa, entregue cada arquivo num bloco separado.
   - **Uma documentação = um assunto que alguém procura sozinho.** Se o texto passar de umas 15 telas ou misturar públicos (técnico e uso), divida.
   - Para quem opera e para a TI, faça documentações separadas: o setor de cada uma é diferente.
2. **Uma ficha** (num repositório, em `docs/lara-docs/README.md`) com uma linha por arquivo:

   | Arquivo | Título | Resumo (1 frase, até 300 caracteres) | Quem lê | Tags |
   |---|---|---|---|---|

   Depois da tabela, inclua:
   - a **ordem de leitura**, quando houver mais de uma documentação: com ela se monta um conjunto no Lara;
   - os **prints pendentes** (ver "Imagens");
   - os **links entre arquivos** que precisam ser refeitos no Lara;
   - os pontos marcados **"A confirmar"**.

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
- **Imagens**: o Lara não alcança arquivos locais nem do repositório. Onde precisar de print, escreva `![o que o print mostra](PRINT: tela e o que destacar)` e liste na ficha. A pessoa tira o print e sobe pelo botão **Imagem** do editor. Use print só quando ele poupa explicação.
- **Links**: para outra documentação que você entregou, escreva `[texto](arquivo.md#secao)` e anote na ficha; no Lara, o link é refeito pelo botão **Link** do editor, que liga as documentações. Link externo (`https://…`) funciona como está. A âncora de uma seção é o título em minúsculas, sem acento e com hífens (`## Se der errado` → `#se-der-errado`).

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
- A ficha tem todos os arquivos, com título, resumo, quem lê e tags, mais ordem de leitura, prints, links e pontos "A confirmar".

No fim, entregue um resumo curto: os arquivos criados, o que ficou "A confirmar" e os prints a tirar.
