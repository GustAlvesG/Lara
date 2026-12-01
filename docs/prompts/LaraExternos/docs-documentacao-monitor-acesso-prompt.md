# Prompt para o agent do Monitor de Acesso (app da guarita): documentar o Monitor de Acesso no módulo Docs do Lara

**Sistema externo:** Lara Externos (Monitor de Acesso, app da guarita)

## Contexto

O Lara ganhou em 01/12/2026 o módulo **Docs**, a documentação dos processos e sistemas do clube. Ele substitui o site docs.clubedosfuncionarios.com.br, que saiu do ar. Cada documentação é **geral** (todo funcionário lê) ou de **setores** (só quem está no setor lê). O Docs guarda o histórico de versões e tem tags, conjuntos (documentações em ordem de leitura) e busca. O HAL, a IA do Lara, responde a partir dele.

O Monitor de Acesso é o app da guarita. Ele libera a entrada de terceirizados e freelancers, da frota, dos carros de aplicativo e dos convidados de espaços sociais (liberação pontual), e faz o check-in dos ingressos, sempre consultando o Lara pela API da portaria. Queremos que ele tenha a própria documentação no Docs: a parte técnica para a TI e a de uso para quem opera.

O Docs **não tem API de escrita**, e você não chama o Lara. Você escreve arquivos Markdown neste repositório. Depois, uma pessoa da TI cria cada documentação no Lara em **Docs › Nova documentação › aba Markdown › Abrir arquivo .md**, escolhe quem lê e as tags, e publica.

## O que fazer

1. **Levante o que já existe** neste repositório antes de escrever: README, comentários, `.env.example`, rotas, telas e scripts de deploy. Documente o que o código faz **hoje**. O que não conseguir confirmar no código, marque com `> [!NOTA] A confirmar: …` em vez de inventar.
2. Crie a pasta `docs/lara-docs/` com **um arquivo `.md` por documentação**, com nome em kebab-case (ex.: `01-visao-geral.md`). Esta é uma sugestão de conjunto; ajuste ao que o sistema tem:

   - `01-visao-geral.md`: o que o app faz, onde roda (máquina da guarita, navegador, tablet), as tecnologias e como fala com o Lara.
   - `02-instalacao-e-deploy.md`: como instalar e atualizar na guarita, as variáveis de ambiente (só os nomes) e o que fazer quando a máquina é trocada.
   - `03-integracao-com-o-lara.md`: todas as rotas da API da portaria que ele chama, o token e o que acontece quando o Lara não responde (sem rede, lento, fora do ar).
   - Um arquivo por fluxo de liberação: `04-terceirizados-e-freelancers.md`, `05-frota.md`, `06-carros-de-aplicativo.md`, `07-convidados-e-liberacao-pontual.md` e `08-ingressos-check-in.md`. Em cada um: a regra, o que aparece na tela, os motivos de bloqueio (funcionário bloqueado, fora do horário, ingresso já usado) e o que o porteiro faz em cada caso.
   - `09-solucao-de-problemas.md`: sintomas ("não lê o QR", "diz que não encontrou o CPF", "a tela travou"), como diagnosticar e quem acionar, inclusive fora do horário da TI.
   - `10-manual-do-porteiro.md` (de uso): o dia a dia na guarita, passo a passo e em linguagem simples, para a Portaria.

3. Crie `docs/lara-docs/README.md` com uma tabela de uma linha por arquivo. A pessoa da TI vai copiar essa tabela para o formulário do Lara:

   | Arquivo | Título | Resumo (1 frase, até 300 caracteres) | Quem lê | Tags |
   |---|---|---|---|---|
   | `01-visao-geral.md` | Monitor de Acesso — visão geral | … | TI | monitor de acesso, portaria, guarita |

   - **Quem lê**: `TI` para o técnico. Para o de uso, o setor que opera (Portaria ou Segurança) ou `Geral` quando qualquer funcionário precisa saber. Na dúvida, `TI`.
   - **Tags**: de 2 a 5, minúsculas e sem `#` (ex.: monitor de acesso, portaria, guarita). Use sempre a tag `monitor de acesso`, para achar tudo do sistema junto.
   - No fim do README, escreva a **ordem de leitura**: com ela a TI monta no Lara o conjunto "Monitor de Acesso".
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

Documente, a partir do código deste repositório, cada chamada que ele faz ao Lara: método e rota, para que serve, o que manda e o que recebe (campos principais), os erros tratados e o que a tela mostra em cada um. Explique o token: é um por instalação, gerado no Lara em **Administração › Integrações** com escopo `portaria`, e vai no header `Authorization: Bearer`. Diga em qual variável ele fica. Se algum comportamento depende do Lara (cache, nova tentativa, fila sem rede), explique também.

## Como conferir

- Abra cada arquivo num visualizador de Markdown. Títulos, tabelas e blocos de código devem aparecer certos.
- Procure `password`, `senha`, `token`, `secret` e `key=` nos arquivos e confirme que nenhum traz valor real.
- Confira que o README lista todos os arquivos, com título, resumo, quem lê e tags, além dos prints pendentes e da ordem de leitura.
- Entregue um resumo com os arquivos criados, o que ficou "A confirmar" e os prints que a TI precisa tirar.
