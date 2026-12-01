# Docs — documentação dos processos do clube

Desde 01/12/2026. Junta ao Lara o que era o site docs.clubedosfuncionarios.com.br (NestJS + MongoDB
+ Vue, repositório `Erick-Porto/documentation`): documentações com setores, tags, conjuntos,
histórico de alterações, progresso de leitura e links entre elas. As documentações do site
antigo entram pelo `php artisan docs:import-legacy` (ver "Importação do site antigo", no fim).

Guia de quem usa as telas: [docs/guias/docs.md](../guias/docs.md). Resumo para agentes:
[docs/resumo-modulos/Docs.md](../resumo-modulos/Docs.md).

## Telas e rotas

Menu **Docs** (`App\View\Navigation`), prefixo `/documentacoes`, rotas `club-docs.*` (o nome
`docs.*` já era do leitor dos `.md` deste repositório, no menu da conta).

| Tela | Rota | Quem |
|---|---|---|
| Documentações (lista, busca, filtros) | `club-docs.index` | Todos |
| Leitura | `club-docs.show` (`/documentacoes/{slug}`) | Quem lê a documentação |
| Nova / Editar | `club-docs.create`, `club-docs.edit` | `escrever-documentacoes` + a régua da documentação |
| Histórico, versão antiga, comparar | `club-docs.history`, `club-docs.history.show`, `club-docs.compare` | Quem lê |
| Tornar versão atual | `club-docs.history.restore` | Quem edita |
| Quem leu, arquivar, excluir | `club-docs.readers`, `club-docs.archive`, `club-docs.destroy` | `documentacoes.gerenciar` |
| Conjuntos (lista, conjunto) | `club-docs.collections.index`, `.show` | Todos (cada um vê só o que lê) |
| Novo / editar conjunto | `club-docs.collections.create`, `.edit` | `escrever-documentacoes` |
| Excluir conjunto | `club-docs.collections.destroy` | `documentacoes.gerenciar` |
| Apoio do editor: prévia, busca de links, imagens | `club-docs.preview`, `club-docs.link-search`, `club-docs.images.store` | `escrever-documentacoes` |
| Imagem | `club-docs.images.show` | Logado |
| Progresso, concluir, desmarcar | `club-docs.progress`, `club-docs.complete`, `club-docs.reopen` | Quem lê |

`nova`, `conjuntos`, `previa`, `imagens` e `buscar-links` são rotas fixas antes de `{doc}`: o
`Doc::uniqueSlug` nunca gera esses slugs (`Doc::RESERVED_SLUGS`). O slug nasce do título e **não
muda** quando o título muda.

## Permissões

No catálogo (`App\Authorization\Permissions`, grupo **Docs**), criadas pelo
`PermissionCatalogSeeder` no deploy e sem setor:

- `documentacoes.editar` — escrever e editar as documentações gerais e as dos próprios setores,
  restaurar versão e montar conjuntos.
- `documentacoes.gerenciar` — tudo de qualquer setor, arquivar, excluir, excluir conjunto e ver
  quem leu.
- Habilidade composta `escrever-documentacoes` (`Permissions::ANY_OF`): editar **ou** gerenciar.
  É a do item "Nova documentação" do menu e das rotas de escrita.

Ler não pede permissão. Setor com acesso total (TI, Gerência, Diretoria) alcança
`documentacoes.gerenciar`, então lê tudo.

## Régua de acesso (`App\Models\Docs\Doc`)

- **Público da documentação**: `visibility = general` (todo mundo) ou `sectors` (os setores de
  `doc_sector`). `isAddressedTo(user)` = geral ou algum setor da pessoa.
- **Ler** (`isReadableBy`, `scopeReadableBy`): gerencia → tudo; rascunho → só quem pode editar;
  publicada ou arquivada → público da documentação. Quem não lê recebe **404** (a documentação de
  outro setor não "existe" para ela), inclusive na edição.
- **Editar** (`isEditableBy`): gerencia → tudo; senão `documentacoes.editar` + público.
- **Setores ao salvar** (`DocWriter::resolveSectors`): quem gerencia escolhe qualquer setor; quem
  só edita escolhe entre os próprios, e os setores alheios que já estavam na documentação **ficam**
  (aparecem travados no formulário). Documentação de setores sem nenhum setor válido é recusada.
- A busca da lista, a busca de links do editor, os conjuntos, o "Citada em", os links do texto e
  a API da IA usam a mesma régua.

## Modelo de dados

Migrations `2026_12_01_100000_create_docs_tables.php` e
`2026_12_01_110000_add_repository_source_to_docs.php` (`docs.source_path`,
`doc_collections.source_key`), idempotentes, nomes de índice curtos, sem FK para `users`, que
vive noutra conexão.

| Tabela | O que guarda |
|---|---|
| `docs` | Slug, cópia do título/resumo da versão vigente, `search_text` (título + resumo + tags + texto puro, para a busca), `status` (`draft`, `published`, `archived`), `visibility`, `current_version_id`, `major_version_id` (a última versão que não foi correção pequena), `versions_count`, `legacy_id` (o `_id` do Mongo, da importação do site antigo), autor, quem alterou por último, `published_at`, soft delete |
| `doc_versions` | **Uma linha por salvamento**: `number`, título, resumo, `format` (`visual`, `markdown`, `html`), `source` (o que a pessoa escreveu), `html` (o resultado limpo), `note`, `minor`, `restored_from_id`, autor, data |
| `doc_sector` | Setores da documentação |
| `doc_tag` | Tags (tabela `tags` compartilhada com Avisos e InfoClube, `Tag::normalize`) |
| `doc_links` | Quem cita quem (refeito a cada salvamento) |
| `doc_collections` + `doc_collection_items` | Conjuntos e a ordem (`position`); soft delete no conjunto |
| `doc_reads` | Por pessoa: maior `percent` rolado, `opened_at`, `completed_at`, `completed_version_id` |
| `doc_attachments` | Anexos: `name` (original), `path` (caminho no FTP), `mime`, `size`, `uploaded_by`, `removed_by`, soft delete (ver "Anexos") |

Nada é sobrescrito: editar cria versão, "Tornar versão atual" copia a antiga para uma nova
(`DocWriter::restore`), excluir é soft delete (as versões ficam).

## Conteúdo (`App\Services\Docs\DocContent`)

Único caminho de gravação de `doc_versions.html`; a prévia do editor (`club-docs.preview`) usa o
mesmo `compile()`, então a prévia é a documentação que vai sair.

1. **Markdown** → HTML por `Str::markdown` (CommonMark + GFM: tabelas, riscado, listas de tarefa),
   com `html_input = allow` (o site antigo usava `marked`, que aceita HTML cru) — a limpeza vem
   depois. Sem dependência nova no composer: o `league/commonmark` já vem com o Laravel.
2. **Links para documentação** viram `<a data-doc-id="12" data-doc-anchor="secao">`: `doc:12`,
   `doc:slug`, `doc:slug#secao`, `/documentacoes/slug` ou o endereço completo do Lara. Destino que
   não existe vira `data-doc-missing` (vermelho na prévia, aviso no editor).
3. **Quadros**: citação que começa com `[!ATENCAO]`, `[!DICA]`, `[!NOTA]`, `[!PERIGO]` (ou
   `WARNING`, `TIP`, `NOTE`, `CAUTION`) vira `<aside class="doc-callout doc-callout--warn|tip|note|danger">`.
4. **`DocHtmlSanitizer`** (allow-list própria, mais larga que a do `App\Support\HtmlSanitizer`):
   títulos `h1`–`h4`, listas, `pre`/`code` (só `class="language-x"`), tabelas
   (`colspan`/`rowspan`), `aside` (só as classes de quadro), `a` (`http`, `https`, `mailto`, `tel`,
   `#âncora`, caminho relativo, `data-doc-*`), `img` (`http(s)`, `/images/`,
   `/documentacoes/imagens/`). Some com conteúdo: `script`, `style`, `iframe`, `form`, `svg`…; o
   resto é desembrulhado. Nenhum `style`, `on*`, `target` ou `id` sobrevive. `<div>` do
   contenteditable vira `<p>`.
5. Cada título ganha `id` (`GuideMarkdown::anchor`, a mesma âncora dos guias). O índice lateral
   (`toc()`) lê os `h1`–`h3` do HTML gravado, nivelados pelo mais alto.

**Na leitura**, `DocLinkResolver::forViewer($html, $user)` transforma cada `data-doc-id` em link
para **aquela pessoa**: lê o destino → `href` com o slug atual e o título no `title`; não lê,
excluído ou inexistente → `<span class="doc-link-off">` "Documentação indisponível", sem dizer o
título. Por isso o link guarda o id: renomear não quebra.

**Código**: `resources/js/docs.js` (entrada própria do Vite, carregada com `@vite` só nas telas do
módulo) registra no highlight.js só as linguagens usadas (PowerShell, Bash, CMD, SQL, PHP, JS/TS,
JSON, YAML, INI, XML/HTML, CSS, Nginx, Python, Markdown), põe a etiqueta da linguagem e o botão
**Copiar** (com o `execCommand('copy')` de reserva, porque O Lara roda em http na rede interna) e
marca no índice o título visível. As cores do código e de `.doc-prose` estão no fim de
`resources/css/app.css`. Tela mexida → `npm run build`.

## Editor (`resources/views/docs/form.blade.php`)

Três abas, como no Disparo de E-mails: **Editor visual** (`contenteditable` com Título,
Subtítulo, negrito/itálico/sublinhado/riscado, código em linha, listas, citação, bloco de código
com linguagem, tabela, quadros Atenção/Dica/Obs., link, link para documentação, imagem,
divisória), **Markdown** e **HTML** (trechos prontos e "Abrir arquivo"). Grava o `source` da aba
ativa e o `format`.

- Visual ⇄ HTML levam o texto (é HTML dos dois lados). Markdown → Visual/HTML converte pelo
  servidor (`source_html` da prévia). Visual/HTML → Markdown **não** converte.
- Colar no visual entra como texto puro; dentro de `<pre>`, exatamente como copiado.
- **Tags** como nos Avisos e no InfoClube: chips, Enter (ou vírgula) adiciona, `tags[]` no
  formulário, até 15, 50 caracteres cada.
- **Conflito**: o formulário manda `base_version_id`; se outra pessoa salvou depois, o `update`
  volta com `doc_conflict` (quem, quando) e o texto na tela; "Salvar mesmo assim" (`force`) grava.
- **Correção pequena** (`minor`): não move `major_version_id`, então quem concluiu não vê
  "Atualizada desde a sua leitura".
- **Senha no texto**: `SecretScanner` procura senha, `Bearer`, chave de API, chave privada e URL
  com senha. **Só avisa** (ao salvar, `doc_warnings`, e ao vivo na prévia) e devolve **tipo e
  linha, nunca o trecho**. Ignora `********`, `$variavel` e `{placeholder}`.
- **Imagens**: até 5 MB (PNG, JPG, GIF, WEBP). Desde 03/12/2026 ficam **no FTP** (disco `docs_ftp`,
  pasta `DOCS_FTP_IMAGES_FOLDER`, padrão `Lara/Docs/imagens`, nome `{uuid}.ext`), nunca no servidor
  do Lara, por decisão do usuário. São servidas por `club-docs.images.show`, **só para quem está
  logado**: documentação de setor pode ter print de servidor, então elas não vão para
  `public/images`. O texto guarda só `/documentacoes/imagens/{uuid}.ext`, então não troque a pasta
  sem mover os arquivos. Com o FTP fora, o envio devolve 503 com a mensagem (o editor mostra) e a
  leitura da imagem dá 503.
- **Imagens de antes do FTP**: as enviadas antes de 03/12/2026 ficaram em `storage/app/docs/images`.
  A leitura ainda as acha lá, e o `php artisan docs:images-to-ftp` (no deploy, depois do
  `docs:sync-repo`) as leva para o FTP. Ele confere o tamanho antes de apagar a cópia local, não
  faz nada quando não há o que levar e, com o FTP fora, só avisa sem derrubar o deploy.

## Anexos (`DocAttachmentController`, `DocAttachment`)

Desde 03/12/2026. Arquivos anexos à documentação, na seção **Anexos** da leitura (`#anexos`).

- **Onde ficam**: no FTP, disco `docs_ftp` (config/filesystems.php, o mesmo das imagens, por
  `App\Services\Docs\DocFiles`), **nunca no servidor do Lara**, por decisão do usuário. Por padrão
  é o mesmo servidor e a mesma conta das fotos do SIV (`FTP_*`); as variáveis `DOCS_FTP_*` mudam
  isso. `DOCS_FTP_ATTACHMENTS_FOLDER` (padrão `Lara/Docs/anexos`) é a pasta, criada no primeiro
  envio, com uma subpasta por documentação e nome UUID. O caminho
  inteiro fica em `doc_attachments.path`, então mudar a pasta não quebra os antigos. O FTP não é
  exposto: o Lara repassa o arquivo a quem tem acesso.
- **Régua**: baixar = `Doc::isReadableBy` (404 para quem não lê). Pôr e tirar = `Doc::isEditableBy`
  (rotas sob `escrever-documentacoes`). A documentação do repositório não tem anexos. Sem
  permissão nova.
- **Tirar** é soft delete (`deleted_at` + `removed_by`): o arquivo continua no FTP, e o
  **Histórico** lista quem pôs e quem tirou cada anexo. Tirado, só quem edita ainda baixa. Anexo
  não é versionado com o texto: "Tornar atual" não mexe nos anexos.
- **Tipos**: allow-list em `DocAttachment::EXTENSIONS` (documentos, planilhas, texto, scripts,
  imagens, compactados, drawio). Ficam de fora de propósito cofre (`.kdbx`), chaves e certificados,
  `.env`, executáveis e HTML/SVG. Até 20 MB cada, 10 por envio e 30 por documentação. PDF e
  imagem abrem no navegador; o resto baixa como `application/octet-stream`, com `nosniff`.
- **Senha em arquivo de texto** (`TEXT_EXTENSIONS`, até 2 MB): passa pelo `SecretScanner` e cai no
  mesmo aviso do texto (`doc_warnings`, tipo e linha, nunca o valor). Não bloqueia.
- **FTP fora**: o disco tem `throw`. Ao anexar, a tela diz que o FTP não respondeu e quantos
  arquivos já tinham entrado (o registro só é criado depois que o arquivo foi gravado). Ao baixar,
  dá 503 com a mesma mensagem. Os dois casos vão para o log, sem o conteúdo.
- O HAL não vê os anexos: `/api/docs/search` continua só com o texto.

## Histórico (`DocHistoryController`, `DocDiff`)

Lista as versões (quem, quando, nota, "correção pequena", título se mudou, formato). A comparação
é linha a linha sobre o `source` (LCS, com as linhas iguais do começo e do fim tiradas antes, e as
iguais longas resumidas em "… N linhas iguais"). Acima de `DocDiff::MAX_CELLS` a tela manda abrir
as duas versões. Versões em formatos diferentes ganham um aviso.

## Progresso de leitura (`DocRead`, `DocProgressController`)

- Abrir a leitura cria a linha (`opened_at`) → **Lendo**.
- A tela manda o maior percentual rolado a cada 4 s e ao sair (`sendBeacon`); o servidor **só
  sobe** o valor.
- **Marcar como concluída** grava `completed_at` e `completed_version_id`; **Desmarcar** apaga.
- Estado (`DocRead::stateFor`): sem linha = Não lida; sem `completed_at` = Lendo;
  `completed_version_id < major_version_id` = Atualizada desde a sua leitura; senão Concluída.
- Ninguém é obrigado a ler (decisão de 01/12/2026). Quem gerencia vê **Quem leu**.

## Conjuntos (`DocCollectionController`)

Sem setor próprio: cada pessoa vê só as documentações do conjunto que lê (rascunho não entra), e o
conjunto sem nenhuma some para quem não escreve. Ao salvar, documentações que quem monta não
enxerga e já estavam no conjunto ficam, no fim, na ordem de antes. A leitura aberta pelo conjunto
leva `?conjunto=slug` e ganha "x de y", Anterior e Próxima.

## Documentações do repositório (`docs:sync-repo`)

Desde 01/12/2026 os `.md` que a antiga tela **Documentação** (menu da conta, `DocumentationController`)
mostrava viram documentações do Docs. Decisão do usuário: **guias para todos os setores, o resto
só para a TI**.

| Pasta | Quem lê | Conjunto (`doc_collections.source_key`) |
|---|---|---|
| `docs/guias/*.md` | Geral | Guias de uso (`repo-guias`) |
| `docs/*.md` | Setor **TI** | O Lara — documentação técnica (`repo-tecnica`) |
| `docs/funcionalidades/*.md` | Setor **TI** | O Lara — funcionalidades (`repo-funcionalidades`) |

`resumo-modulos/` e `prompts/` não entram (são para os agentes; a tela antiga também não os
listava).

- **Quando roda**: `php artisan docs:sync-repo` (`App\Services\Docs\RepositoryDocsSync`), nos dois
  scripts de deploy, depois do `PermissionCatalogSeeder`. Pode rodar de novo à vontade.
- **O arquivo é a fonte.** `docs.source_path` (ex.: `docs/guias/ingressos.md`) marca a
  documentação; ela não se edita, não se restaura, não se arquiva nem se exclui pela tela
  (`Doc::isEditableBy` devolve falso, as rotas respondem 403), e a leitura mostra "Vem do
  repositório do Lara".
- **Os três conjuntos se editam pela tela** (desde 02/12/2026 — o usuário achou que estavam
  "imutáveis"): o sync os cria uma vez, com todos os arquivos na ordem da pasta, e depois só
  acrescenta no fim os arquivos que ainda não tinha oferecido (`doc_collections.source_seen`,
  migration `2026_12_02_100000`). Nome, descrição, ordem e o que foi tirado ficam como a pessoa
  deixou; conjunto excluído não é recriado.
- **Versão só quando muda** (`DocWriter::saveFromRepository`): título, resumo, texto ou o HTML
  resultante. Nota da versão: "Atualizada pelo deploy (caminho)". Setores e tags sempre seguem o
  arquivo. Sem autor (`created_by` nulo; a tela mostra "O Lara (repositório)").
- **Conteúdo**: Markdown com o **HTML cru escapado** (`compile(..., rawHtml: false)`, como o leitor
  antigo — nestes arquivos `<x-icon>` no texto é exemplo). Nos guias saem o cabeçalho e as
  anotações (`GuideMarkdown::forDisplay`). O primeiro `#` vira o título e sai do corpo; o primeiro
  parágrafo vira o resumo. Tags: as da pasta + o `modulo:` do guia.
- **Links** `[x](outro.md#secao)` para outro arquivo trazido viram `doc:slug#secao` (duas passadas:
  todas as documentações existem antes de compilar). Link para o que não veio fica só o texto.
- **Arquivo apagado** → documentação arquivada. Documentação excluída por quem gerencia não volta
  (o sync a pula). Setor TI inexistente → as técnicas ficam sem setor (só quem gerencia lê) e o
  comando avisa.
- **A tela antiga** (`/docs`, `/docs/{slug}`) só redireciona para a documentação do Docs — o
  navegador mantém a âncora, então os links que a busca de guias do HAL manda
  (`/docs/guias/x#secao`) continuam funcionando, agora com a régua do setor. Caminho que o Docs não
  traz (ou documentação excluída) dá 404, exceto para quem gerencia as documentações. Antes da
  primeira sincronização (ou sem as tabelas, como em parte dos testes), mostra o arquivo como antes.
- A busca de guias do HAL (`/api/guias/search`) continua lendo os arquivos (`UserGuides`); nada
  mudou nela.

## HAL (IA): `GET /api/docs/search`

`DocSearchController`, escopo `ia` (`api_token:ia`). Mesma régua da tela (`scopeReadableBy`), só
publicadas (arquivadas com `include_archived=1`). Contrato em
[lara-ia-consultas.md](lara-ia-consultas.md#busca-de-documentações-docs). Mudou essa API ou o
formato da resposta → atualize lá e gere o prompt para o agent da VM da IA
(`docs/prompts/IA/`).

## Documentação dos sistemas externos

O site Next.js e o Monitor de Acesso (app da guarita) documentam a si mesmos no Docs. Não existe
API de escrita: o agent de cada sistema escreve os `.md` em `docs/lara-docs/` no próprio
repositório. Lá fica também um README com título, resumo, quem lê, tags, ordem de leitura e
prints pendentes. A TI cria cada documentação pela tela (**Abrir arquivo .md**) e monta o
conjunto. Prompts: `docs/prompts/NextJS/docs-documentacao-do-site-prompt.md` e
`docs/prompts/LaraExternos/docs-documentacao-monitor-acesso-prompt.md`. Para qualquer outro
assunto (procedimento, sistema, solução de problemas), use o prompt genérico
`docs/prompts/docs-documentar-no-padrao-prompt.md`, com os campos a preencher. Mudou o formato que
o Docs aceita (tags do sanitizador, linguagens de código, quadros), ajuste os três.

## Testes

`tests/Feature/Docs/*` (conteúdo, régua e telas, histórico e progresso, links e conjuntos, API,
documentações do repositório, importação do site antigo, anexos)
e `tests/Unit/Docs/DocDiffAndSecretsTest`. O banco é montado por `tests/Concerns/CreatesDocsSchema`
(acesso de verdade + a migration do módulo; `withoutVite()`, para não depender do build local).

## Importação do site antigo (F7, `docs:import-legacy`)

Feita em 01/12/2026 por `App\Services\Docs\LegacyDocsImport` e o comando
`php artisan docs:import-legacy [pasta] [--dry-run] [--sem-imagens]`. **Roda à mão, uma vez — não
está no deploy.** Lê o export do Mongo do site antigo em JSON (`documents.json`, `tags.json`,
`sectors.json`, `users.json`; padrão `storage/app/legacy-docs/export-docs`, ignorada pelo git —
o export tem senhas, não o mande por e-mail nem chat). O site antigo sai do ar depois: não há
redirecionamento.

Rode depois do deploy do módulo (migrations e `docs:sync-repo` já feitos: o link para o SIV
precisa do guia sincronizado). O export não vai pelo git nem pelo deploy: copie os `.json` para
`storage/app/legacy-docs/export-docs/` no servidor (ex.: `scp`) e apague a pasta depois de
importar, porque ela tem as senhas antes de serem mascaradas. Como rodar: `php artisan docs:import-legacy --dry-run` (ensaio: não grava nem baixa nada, mostra
documento a documento o que acontece, quem lê, autor, imagens, links e senhas mascaradas) e, se
estiver certo, o mesmo sem `--dry-run`. A importação grava tudo numa transação: ou entra tudo,
ou nada. Se o ensaio mostrar ERRO (setor que não existe no Lara), a importação se recusa a rodar.
Pode rodar de novo: o que já veio (`docs.legacy_id` = `_id` do Mongo) fica como está, mesmo
editado ou excluído depois.

| Site antigo (Mongo) | No Lara |
|---|---|
| `title`, `content` (Markdown + HTML cru, renderizado por `marked`) | `docs` + versão 1 em `format = markdown`, HTML do autor permitido e limpo pelo `DocContent`; o resumo é o primeiro parágrafo |
| `slug` | o mesmo, sem traços repetidos (`zabbix---x` → `zabbix-x`), se livre |
| `_id` | `docs.legacy_id` |
| `targetSector` (um setor ou nenhum) | `visibility = sectors` pelo **nome** do setor, ou pela sigla (`Tecnologia da Informação` → `TI`); nenhum = geral |
| `tags` → `tags.name` | `doc_tag` (`Tag::normalize`), menos `cfcsn docs` |
| `authorId` / `updatedBy` → `users` | `created_by` / `updated_by` / autor da versão: pelo e-mail; senão pelo nome, quando um só usuário do Lara tem todos os nomes dentro do nome de lá; senão sem autor |
| `createdAt` / `updatedAt` | `created_at` e `published_at` / `updated_at` e data da versão 1 (nota "Importada do site antigo") |
| `progresses` | **Não entra**: todo mundo começa do zero (decisão do usuário) |
| `icon`, `badgeIcon`, `badgeName` (gamificação) | Não entram |

O caso a caso (decidido com o usuário em 01/12/2026) mora nas constantes do serviço:

- **`SKIP`, ficam de fora**: `esta-plataforma`, `o-que-e-markdown` e `adicionando-imagem` (falam
  do site antigo), `glpi` e `sistema-de-identificacao-veicular` (vazias) e
  `eventos-final-de-semana` (programação que já passou).
- **`ARCHIVE`, entra arquivada**: `lara` (o Lara tem a documentação técnica do repositório).
- **`SECTORS`, setor trocado**: `grafana---integracao-com-zabbix` só TI (era geral) e `token-gpos`
  Comercial + TI.
- **`REDACT`, senhas mascaradas**: três senhas reais (Wi-Fi do `esp`, `suporte-do-leitor-facial`
  e a ONU de `migrando-ap-de-local---eventos`) viram `********` antes de gravar, e nunca entram no
  Lara nem no histórico. Se a regra não achar a senha, o ensaio avisa. Elas ficaram expostas no
  site antigo: a TI deve trocá-las. O `SecretScanner` roda depois e lista (tipo e linha, nunca o
  valor) o que sobrou. No export real sobram 4 falsos positivos: `!secret` do Home Assistant, um
  modelo `<usuario>:<senha>` e o texto de como trocar a senha.
- **Links para o site antigo** (`https://docs.clubedosfuncionarios.com.br/#/docs/<slug>`) viram
  `doc:<slug novo>`. O da documentação vazia do SIV aponta para o guia do SIV
  (`LINK_REPLACEMENTS`), e o da página inicial vira só o texto. O selo "Ver documentação" do
  site antigo sai; os outros selos do shields.io viram link de texto ou `código`.
- **Imagens**: as externas (imgur, etc.) são baixadas para o FTP (`DocFiles`, como o botão
  Imagem do editor; só abrem para quem está logado). Com o FTP fora, a imagem não baixada aparece
  no relatório como "o FTP não gravou". A que falhar fica com o endereço de
  fora e aparece no relatório. `--sem-imagens` não baixa. Imagem sem endereço (`![x](img)`,
  `caminho/para/x.png`) sai. O `src="[url](google…)"` colado de chat é consertado.

Testes: `tests/Feature/Docs/LegacyDocsImportTest` (export de mentira; `Http::fake`,
`Storage::fake`).
