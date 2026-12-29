# Docs — resumo para quem vai mexer

Documentação completa: [docs/funcionalidades/docs.md](../funcionalidades/docs.md). Guia do
usuário: [docs/guias/docs.md](../guias/docs.md).

## Em uma frase

Documentação dos processos do clube (`/documentacoes`, rotas `club-docs.*`, desde 01/12/2026):
editor visual/Markdown/HTML com código, tabela, quadros e links entre documentações; setores
(restringem a leitura), tags, conjuntos, histórico de versões e progresso de leitura. O HAL (IA)
busca nelas por `GET /api/docs/search`, com a mesma régua da tela.

## Regras que costumam pegar

- **Rotas `club-docs.*`, não `docs.*`**: `docs.*` é o leitor dos `.md` deste repositório (menu da
  conta). Tabelas e models são `docs`/`Doc`.
- **A régua mora no `Doc`** (`isReadableBy`, `isEditableBy`, `scopeReadableBy`). Toda consulta
  nova de documentação passa por ela — lista, busca, conjunto, link, API. Quem não lê recebe 404.
- **Ler não tem permissão**; escrever é `escrever-documentacoes` (ANY_OF de
  `documentacoes.editar` e `documentacoes.gerenciar`). Quem só edita mexe nos próprios setores e
  não tira a documentação de setor alheio (`DocWriter::resolveSectors`).
- **Gravar só pelo `DocWriter`**: cria a versão, copia título/resumo/`search_text` para `docs`,
  sincroniza setores, tags e `doc_links` e move `major_version_id`. Nunca atualize
  `doc_versions` — versão é imutável.
- **HTML só pelo `DocContent::compile`** (Markdown → links `data-doc-id` → quadros →
  `DocHtmlSanitizer` → âncoras). Tag ou atributo novo no editor tem que entrar na allow-list do
  `DocHtmlSanitizer`, senão some ao salvar.
- **Link guarda o id**; o `DocLinkResolver::forViewer` resolve na leitura para cada pessoa. Não
  grave `href` de documentação no HTML.
- **Imagens e anexos ficam no FTP** (disco `docs_ftp`, por `App\Services\Docs\DocFiles`), nunca no
  servidor do Lara. As imagens são servidas só para logado (`club-docs.images.show`). Não use
  `public/images`, `Storage::disk('public')` nem `local`. As de antes de 03/12/2026 saem de
  `storage/app/docs/images` pelo `docs:images-to-ftp` no deploy. Nos testes,
  `Storage::fake(DocFiles::DISK)`.
- **Tags** iguais às dos Avisos: chips com Enter, `tags[]`, tabela `tags` compartilhada.
- **JS e CSS**: `resources/js/docs.js` (highlight.js com as linguagens registradas à mão;
  linguagem nova = import + `registerLanguage`) e `.doc-prose`/`.doc-callout`/`.hljs-*` no fim de
  `app.css`. O Alpine do editor fica no Blade (como no Disparo), porque módulo do Vite roda depois
  do `Alpine.start()`. Mexeu → `npm run build`.
- **Importar pacote** (`App\Services\Docs\Package`, desde 29/12/2026): vários `.md` ou um `.zip` →
  documentações, links e conjunto. `check` não grava; `store` refaz o plano e compara a
  `fingerprint`. Identidade do reenvio em `docs.package_key` (nunca `source_path`: trava a edição e o
  deploy arquivaria). Três regras que não se afrouxam: edição feita pela tela é mantida por padrão,
  "quem lê" que falta nunca vira Geral, e o reenvio não muda quem lê a documentação que já existe.
  Mudou o formato da ficha → atualize os prompts citados em `docs/funcionalidades/docs.md`.
- **Rascunho pode estar num conjunto** (guarda o lugar); toda tela de leitura do conjunto o filtra.
- **Senha no texto só avisa**, e o aviso nunca repete o trecho (`SecretScanner`).
- **IA**: mudou `/api/docs/search` ou a régua → atualize
  `docs/funcionalidades/lara-ia-consultas.md` e gere prompt em `docs/prompts/IA/`.
- **Os `.md` de `docs/` também são documentações** (`docs:sync-repo` no deploy): guias gerais, o
  resto só para a TI, marcados por `docs.source_path` e **somente leitura** na tela — muda-se o
  arquivo. Os três conjuntos dessas pastas, não: editam-se pela tela, e o sync só acrescenta
  arquivos novos no fim (`source_seen`). A antiga tela Documentação (`docs.*`) só redireciona. Ao criar ou renomear um `.md`
  nessas pastas, nada a fazer além do deploy.
- **Anexos**: baixar segue `isReadableBy`; pôr e tirar, `isEditableBy`. Tirar é soft delete, e o arquivo fica
  para o histórico. Tipo novo entra em `DocAttachment::EXTENSIONS`; cofre, chave, `.env`,
  executável e HTML/SVG ficam de fora de propósito.
- **Site antigo**: `php artisan docs:import-legacy` (`LegacyDocsImport`), uma vez e à mão, primeiro
  com `--dry-run`. É idempotente por `docs.legacy_id`. O caso a caso (o que fica de fora, o que
  entra arquivado, os setores trocados e as senhas mascaradas) está nas constantes do serviço.
  Progresso não vem. Documentação importada é comum: edita-se pela tela. Detalhes no fim de
  `docs/funcionalidades/docs.md`.

## Testes

`tests/Feature/Docs/*` + `tests/Unit/Docs/*`, com `tests/Concerns/CreatesDocsSchema`
(`personIn`, `editorIn`, `sectorWith`: TI/Gerência/Diretoria têm acesso total, então para testar
a régua crie setores novos). Rode por arquivo/pasta, nunca a suíte inteira.
