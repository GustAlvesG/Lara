# Prompt para o agent do site Next.js: documentar o site do clube no módulo Docs do Lara

**Sistema externo:** NextJS (site do clube)

## Contexto

O Lara ganhou em 01/12/2026 o módulo **Docs**, a documentação dos processos e sistemas do clube. Ele substitui o site docs.clubedosfuncionarios.com.br, que saiu do ar. Cada documentação é **geral** (todo funcionário lê) ou de **setores** (só quem está no setor lê). O Docs guarda o histórico de versões e tem tags, conjuntos (documentações em ordem de leitura) e busca. O HAL, a IA do Lara, responde a partir dele.

O site Next.js do clube usa o Lara como backend: reservas de quadras e espaços sociais, torneios, ingressos, assinatura remota por link, dashboards e a área do sócio. Queremos que ele tenha a própria documentação no Docs: a parte técnica para a TI e a de uso para quem opera.

O Docs **não tem API de escrita**, e você não chama o Lara. Você escreve arquivos Markdown neste repositório. Depois, uma pessoa da TI cria cada documentação no Lara em **Docs › Nova documentação › aba Markdown › Abrir arquivo .md**, escolhe quem lê e as tags, e publica.

## O que fazer

1. **Levante o que já existe** neste repositório antes de escrever: README, comentários, `.env.example`, rotas, telas e scripts de deploy. Documente o que o código faz **hoje**. O que não conseguir confirmar no código, marque com `> [!NOTA] A confirmar: …` em vez de inventar.
2. Crie a pasta `docs/lara-docs/` com **um arquivo `.md` por documentação**, com nome em kebab-case (ex.: `01-visao-geral.md`). Esta é uma sugestão de conjunto; ajuste ao que o sistema tem:

   - `01-visao-geral.md`: o que o site faz e para quem; as áreas (sócio logado, não sócio, administrador do site); as tecnologias; como as partes se ligam (em lista ou tabela).
   - `02-instalacao-e-deploy.md`: como rodar local, as variáveis de ambiente (só os nomes), o build, onde está hospedado, como publicar e como voltar uma versão.
   - `03-integracao-com-o-lara.md`: todas as rotas `/api/...` do Lara que o site chama, os tokens e o proxy das imagens (o navegador do sócio não alcança o Lara, então as imagens passam pelo servidor do Next).
   - Um arquivo por fluxo: `04-reservas-de-quadras.md`, `05-espacos-sociais.md`, `06-torneios.md`, `07-ingressos.md`, `08-assinatura-remota.md`, `09-dashboards.md` e `10-login-e-conta-do-socio.md`. Em cada um: o que o sócio vê, as regras, as mensagens de erro e o que cada uma quer dizer.
   - `11-solucao-de-problemas.md`: sintomas comuns ("o sócio não consegue pagar", "o calendário veio vazio", "a imagem não carrega"), como diagnosticar (logs, onde olhar) e quem acionar.
   - `12-atendimento-ao-socio.md` (de uso): passo a passo, para quem atende o sócio, de como orientá-lo no site.

3. Crie `docs/lara-docs/README.md` com uma tabela de uma linha por arquivo. A pessoa da TI vai copiar essa tabela para o formulário do Lara:

   | Arquivo | Título | Resumo (1 frase, até 300 caracteres) | Quem lê | Tags |
   |---|---|---|---|---|
   | `01-visao-geral.md` | Site do clube — visão geral | … | TI | site do clube, next.js, reservas |

   - **Quem lê**: `TI` para o técnico. Para o de uso, o setor que opera (Atendimento, Comercial ou Secretaria) ou `Geral` quando qualquer funcionário precisa saber. Na dúvida, `TI`.
   - **Tags**: de 2 a 5, minúsculas e sem `#` (ex.: site do clube, next.js, reservas). Use sempre a tag `site do clube`, para achar tudo do sistema junto.
   - No fim do README, escreva a **ordem de leitura**: com ela a TI monta no Lara o conjunto "Site do clube".
   - Liste também os prints pendentes (ver "Imagens" abaixo).

4. Quando o sistema mudar, atualize o arquivo e diga no commit qual documentação mudou. A TI cola a versão nova em **Editar › Markdown**, e o histórico do Lara guarda a anterior.

## Formato que o Docs entende

- **Markdown do GitHub (GFM)**: títulos, listas, tabelas, negrito, `código`, citações e linha horizontal.
- **Não repita o título no corpo**, porque o título vai num campo próprio. O primeiro parágrafo deve servir de resumo. Use `##` e `###` nas seções: elas viram o índice lateral e as âncoras dos links.
- **Código** vai entre três crases com a linguagem, e assim ganha cor e botão Copiar: `bash`, `powershell`, `dos`, `sql`, `json`, `yaml`, `ini`, `nginx`, `javascript`, `typescript`, `php`, `python`, `css`, `xml`, `markdown` ou `plaintext`.
- **Quadros de destaque** são citações que começam por `[!ATENCAO]`, `[!DICA]`, `[!NOTA]` ou `[!PERIGO]`:

  ```markdown
  > [!ATENCAO]
  > Reiniciar o serviço derruba quem estiver usando.
  ```

- **HTML**, só o simples: `<kbd>`, `<mark>`, `<br>` e tabelas. O Docs remove `script`, `style`, `iframe`, `svg`, `form`, `button` e atributos como `onclick` e `style`.
- **Imagens**: não aponte para arquivos deste repositório, porque o Lara não os alcança. Escreva `![descrição do print](PRINT: o que mostrar)` e liste os prints no README. A TI tira o print e sobe pelo botão **Imagem** do editor.
- **Links**: para outra documentação deste conjunto, escreva `[texto](arquivo.md#secao)` e anote no README. A TI troca pelo botão **Link** do editor, que liga as documentações no Lara. Link externo comum (`https://…`) funciona como está.

## Segurança (obrigatório)

- **Nunca** coloque senha, token, chave de API, string de conexão com senha nem o conteúdo do `.env`. Documente o **nome** da variável e onde fica o valor (ex.: "`LARA_API_TOKEN`: gerado no Lara em Administração › Integrações; o valor fica no cofre de senhas da TI"). O Lara avisa quem publica quando acha algo parecido com senha, mas o arquivo neste repositório também não pode ter.
- IP interno, porta e nome de servidor podem entrar no técnico, que só a TI lê. Não entram no de uso.
- Não use dados de pessoas (CPF, telefone, nome de sócio), nem em exemplos. Use dados fictícios.

## Integração com o Lara (seção obrigatória no técnico)

Documente, a partir do código deste repositório, cada chamada que ele faz ao Lara: método e rota, para que serve, o que manda e o que recebe (campos principais), os erros tratados e o que a tela mostra em cada um. Explique o token: é um por instalação, gerado no Lara em **Administração › Integrações** com escopo `site`; a tela de quem assina pelo link usa um token separado, com escopo `assinatura-remota`, e vai no header `Authorization: Bearer`. Diga em qual variável ele fica. Se algum comportamento depende do Lara (cache, nova tentativa, fila sem rede), explique também.

## Como conferir

- Abra cada arquivo num visualizador de Markdown. Títulos, tabelas e blocos de código devem aparecer certos.
- Procure `password`, `senha`, `token`, `secret` e `key=` nos arquivos e confirme que nenhum traz valor real.
- Confira que o README lista todos os arquivos, com título, resumo, quem lê e tags, além dos prints pendentes e da ordem de leitura.
- Entregue um resumo com os arquivos criados, o que ficou "A confirmar" e os prints que a TI precisa tirar.
