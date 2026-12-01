# Prompt para o agent da VM da IA (HAL): buscar nas documentações do módulo Docs

**Sistema externo:** IA (VM do HAL, que consulta O Lara por `/api/information/search`, `/api/avisos/search`, `/api/guias/search` e, agora, `/api/docs/search`)

## Contexto

O Lara ganhou em 01/12/2026 o módulo **Docs**: a documentação dos processos do clube (como um serviço funciona, passo a passo de tarefas, configuração de servidores, decisões). Ele substitui o site docs.clubedosfuncionarios.com.br. Cada documentação é **geral** (todos leem) ou de **setores** (só quem está no setor lê).

O HAL passa a poder consultar essas documentações para responder perguntas como "como funciona o backup do Multiclubes?", "qual a porta do SQL Server?" ou "como libero a VPN?". O Lara aplica a régua de setor: a busca só devolve o que **a pessoa que pergunta** leria na tela.

## O que fazer na IA

1. Criar uma ferramenta de busca nova, ao lado das de informações, avisos e guias:

   `GET {LARA_URL}/api/docs/search?q=<pergunta ou palavras-chave>&user_id=<usuario_id>`

   - Mesmo header das outras: `Authorization: Bearer <token da IA>` (o token de escopo `ia` já alcança esta rota; não precisa de token novo).
   - `user_id`: o mesmo `usuario_id` (`portal_{id}`) que o Lara manda em `/perguntar`. **Obrigatório** — sem ele a resposta é 422.
   - Opcionais: `include_archived=1` (inclui as arquivadas, que podem estar desatualizadas) e `limit` (1 a 20, padrão 8).

2. Quando usar: perguntas sobre **processos, procedimentos, infraestrutura, configurações e "como o clube faz X"**. Para "como uso tal tela do Lara" continue preferindo `/api/guias/search`; para comunicados, `/api/avisos/search`; para atividades, horários e preços, `/api/information/search`. Na dúvida, consulte mais de uma.

3. Formato da resposta (cada item de `data`):

   | Campo | O que é |
   |---|---|
   | `title`, `summary` | Título e resumo |
   | `content` | Texto puro da versão atual (inclui comandos e código), até 8000 caracteres |
   | `truncated` | `true` quando o texto foi cortado — nesse caso, mande o link |
   | `sections` | Os títulos da documentação (o índice) |
   | `audience` | `geral` ou `setores`; `sectors` traz os nomes |
   | `tags` | Tags |
   | `archived` | `true` = arquivada (só com `include_archived=1`): avise que pode estar desatualizada |
   | `version`, `updated_at` | Versão atual e quando foi salva |
   | `url` | Link da documentação no Lara (abre para quem está logado) |
   | `relevance` | Nota da busca (maior = melhor) |

4. Ao responder:
   - Baseie-se no `content`; cite o título e mande a `url` para a pessoa ler a documentação inteira.
   - **Nunca** repita para uma pessoa o que veio de uma busca feita em nome de outra (o resultado depende do `user_id`).
   - Se a documentação estiver arquivada, diga isso.
   - Se nada vier, diga que não encontrou documentação sobre o assunto **para ela** (pode existir uma de outro setor). Não invente procedimento.
   - Não reproduza senhas ou tokens, mesmo que apareçam no texto: as documentações não deveriam ter credenciais, e o Lara avisa quem escreve. Se aparecer algo assim, diga que a credencial fica no cofre de senhas.

5. Erros: igual às outras buscas — 401/403 é configuração do token (não é "nada encontrado"); 422 é parâmetro faltando (`q` com menos de 2 caracteres ou `user_id` ausente/inexistente).

## Guias de uso e documentação técnica nesta busca

Os `.md` do repositório do Lara também são documentações do Docs desde 01/12/2026: os **guias de uso** (os mesmos de `/api/guias/search`) como documentações **gerais**, e a documentação técnica do Lara (instalação, arquitetura, funcionalidades) **só para quem é da TI**. Então:

- Um guia pode aparecer nas duas buscas. Para "como uso tal tela", use o resultado de `/api/guias/search` (diz se a pessoa alcança a tarefa e traz os links das telas); não responda duas vezes com o mesmo guia.
- Resultado com `sectors: ["TI"]` e conteúdo técnico (classes, tabelas, rotas) só vem para quem é da TI. Para essa pessoa pode usar; nunca leve esse conteúdo para a resposta de outra.

## O que não muda

- As outras três buscas e o `/perguntar` (contexto e erro da tela) continuam iguais.
- As chamadas do Lara para a VM (`/perguntar`, `/reiniciar`, `/health`) não mudaram.

## Como conferir

Com o token da IA e o id de um usuário de teste:

```bash
curl -s -H "Authorization: Bearer $TOKEN_IA" \
  "$LARA_URL/api/docs/search?q=backup&user_id=portal_<id>" | jq '.total, .data[].title'
```

Compare com a tela **Docs › Documentações** do mesmo usuário: os títulos devem ser os mesmos que ele encontra buscando "backup" (sem os rascunhos).

Contrato completo no repositório do Lara: `docs/funcionalidades/lara-ia-consultas.md`, seção "Busca de documentações (Docs)".
