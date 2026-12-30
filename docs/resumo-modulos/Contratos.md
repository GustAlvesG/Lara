# Contratos — resumo para quem vai mexer

Módulo próprio no menu desde 04/11/2026 (antes era Assinaturas → Contratos). Doc completa:
[docs/funcionalidades/contratos.md](../funcionalidades/contratos.md). Guia do usuário:
[docs/guias/contratos.md](../guias/contratos.md) (é dele que o HAL (IA) tira as respostas).


## Identidade visual (11/11/2026)

Pedido do usuário: Externos, Freelancers, Assinaturas e Contratos na mesma pegada do SIV e de
Reservas. Peças compartilhadas:

- `x-mod-hero` (`resources/views/components/mod-hero.blade.php`): faixa escura (`mod-band`, tokens
  `--ext-deep`/`--ext-badge`, `--freela-deep`/`--freela-glow`, `--pen-ink`/`--pen-glow` em
  `app.css`) com título, texto e números (`stats`: label, value, href, tone, current; `value` nulo
  vira um atalho com seta). À direita, no lg+, o objeto do módulo: o crachá (`ext`), o cartão de
  ponto (`freela`) ou a folha com a assinatura que se desenha uma vez (`pen`, `pen-stroke`).
  Os números são os que a tela já tem — o componente não consulta nada.
- Formulário em passos (`signature/documents/partials/steps`, usado por documento, contrato,
  modelo de contrato e editor): trilha `lara-stepper` (Passo N de M, ✓ feito, ! erro do servidor
  — some ao mexer no passo —, barra), selo `lara-step-tag` em cada cartão, botões presos no pé
  (`lara-step-actions`, acima da doca no celular) com "Continuar: <próximo>", foco no 1º campo do
  passo. Mesmas regras de antes (não avança com campo inválido, Enter avança, abre no passo com
  erro, `data-step-start`, `data-steps-free`, `data-step-current`).
- `lara-form` no <form>: asterisco em rótulo de campo `required` (rótulo seguido do campo, ou de
  um div com o campo) e borda vermelha em `:user-invalid`.

Em Contratos: a lista abre com a faixa (Para validar — só Gerência —, Em assinatura, Vencendo em
60 dias, total da aba; cada número leva à aba). Novo contrato: "O que você vai redigir?" em cartões,
tipo do contratado em controle segmentado, busca nos Prestadores com resultados em cartão
("Usar"). A tela do contrato abre com a faixa de andamento: fase (Rascunho → Validação da
Gerência → Aprovado → Em assinatura → Assinado; cancelado marca ✕), N/M assinaturas
(`signingProgress`), quem falta ou quem recusou.

## Em uma frase

O setor redige o contrato em cláusulas, a Gerência valida (no computador ou no tablet do balcão) e, aprovado,
o contrato vira um documento de assinatura **em rascunho** do motor de Assinaturas, assinado na aba
**Contratos › Assinaturas** com o mesmo processo (tablet, link remoto, gov.br, diretoria). Diferença (09/11/2026): no
contrato a diretoria **não** espera quem é de fora dela — o diretor assina antes ou depois (`SignatureDocument::pendingNonDirectors()`
volta vazio para documento com `contract`).

## Clube contratado (18/12/2026)

- `content.club_role` = `contratante` (padrão) | `contratada`. **Códigos internos iguais**: parte/signatário
  `contratada` = a outra parte; `contratante` = o clube. Mudam termos padrão, rótulos, cabeçalho, ordem da
  qualificação e os marcadores [[contratante]]/[[contratada]] (seguem o papel).
- Use `ContractContent::clubIsContracted()`, `partyRoles($c)`, `signerParties($c)`, `otherPartyName($c)` e
  `withClubRole()` (idempotente) — **nunca** `PARTY_ROLES`/`SIGNER_PARTIES` direto numa tela nova.
- Gravação passa por `ContractService::keepClubRole` (save/updateModel); aditivo e modelo copiam o papel.
- Rótulo novo de parte ou mensagem nova que diga "contratada" para a outra parte: use `otherPartyName()`.
- Detalhes em `docs/funcionalidades/contratos.md`, seção "Clube contratado".

## Cor e alinhamento (16/12/2026)

- Faixa › Fonte: cor do texto e realce (paleta + "Outra cor…"); Parágrafo: esquerda/centro/direita/justificado
  (parágrafo, item de lista, célula). O serializador do `contract-editor.js` grava `span style="color/background-color"`
  e `text-align` em p/li/td/th; o servidor só aceita isso por `ContractContent::HTML_STYLES` (terceiro argumento
  do `HtmlSanitizer::clean` — o InfoClube não passa). Estilo novo no editor = entrada nova em `HTML_STYLES`,
  no serializador (`inlineHtml`/`blockHtml`) e no `ContractDocxExporter`, senão some ao salvar ou no Word.
- Detalhes em `docs/funcionalidades/contratos.md`, seção "Cor do texto, cor de fundo e alinhamento".

## Cor da célula, largura da coluna, quebra de página e Word (16/12/2026)

- **No texto do contrato, `<hr>` é QUEBRA DE PÁGINA**, não linha (`ContractContent::HTML_TAGS`). Na tela e no
  PDF vira `div.ct-pagebreak` com `page-break-before` (`ContractRenderer::pageBreaks`; nunca deixe sair `<hr>`
  no `body_html`, lá é linha); no Word, `DocxWriter::pageBreak()`.
- Célula: `background-color` (fundo) e, só na 1ª linha, `width: N%` (largura da coluna; o saneador só aceita %).
  Word: `DocxWriter::table(..., widths:)` e célula `['xml', 'fill']`.
- Faixa › Inserir › Tabela: **Cor da célula ▾** e **Largura ▾**; Inserir › Página: **Quebra de página**.
- Importação do Word traz cor/realce do run, alinhamento do parágrafo, fundo/alinhamento/largura das células e
  quebras de página (`DocxParagraphReader` → `align`/`break`; `ImportBuilder` põe o `<hr>` no fim do item anterior).
- Detalhes em `docs/funcionalidades/contratos.md`, seção "Cor da célula, largura da coluna, quebra de página…".

## Editor em tela cheia e Word (10/12/2026)

- **Editor**: `contracts.edit` abre `signature/contracts/editor.blade.php` (página própria) com
  `resources/js/contract-editor.js` + `resources/css/contract-editor.css` (entradas do Vite). O estado no navegador é o
  mesmo `ContractContent`; `[[chave]]` vira ficha com o valor real e `[[ref:uid]]` o número atual. O servidor manda
  tudo em `window.CT_EDITOR` (`ContractController::editorData`) e a moldura em `ContractRenderer::editorFrame`
  (também na resposta da prévia, chave `frame`). Salvar = `contracts.autosave` de sempre; enviar/Claude = form com
  `content_json`. O editor em passos segue em `?classico=1` — teste de tela antiga usa esse parâmetro.
- **Word → contrato**: `App\Services\Signature\Contracts\Import\*` (leitor do .docx, detector da estrutura,
  classificador pelo Claude só de reserva, leitor da qualificação, montador e `ContractImporter`), tabela
  `signature_contract_imports` (original guardado no disco `signature.disk`), rotas `contracts.import.*`
  (`ContractImportController`). Dois modos: automático e "eu marco" (`import.blade.php`). Alínea/§/Parágrafo
  único = texto dentro do item; abertura e fecho do Word não entram no texto; variáveis não são criadas.
  Mexeu no detector: rode `tests/Unit/ContractWordImportTest.php` (Word bagunçado de `BuildsContractDocx`).
- Detalhes em `docs/funcionalidades/contratos.md`, seção "Editor em tela cheia e novo contrato a partir de um Word".

## Ajustes de 11/12/2026

- Número **CT-e** (prefixo em `config/signature.php`, `legacy_number_prefixes` = `['CTL']` para a busca; números
  antigos não mudam; o cabeçalho do aditivo não põe o número em maiúsculas).
- Contrato importado leva o **nome do arquivo** (`ContractImporter::titleFromFileName`).
- **Excluir** só contrato cancelado: `ContractService::delete` (apaga filhos um a um e arquivos; o documento de
  assinatura cancelado fica), policy `delete`, rota `contracts.destroy`.
- **Texto-base da qualificação** editável: `ContractQualification` (campos `{nome}`…), `content.qualification`
  e `parties[].text`, `''` = padrão. Toda cópia de conteúdo (modelo, aditivo) leva esses campos.
- Editor: aba **Considerandos** (e item fixo na Navegação) e **Juntar itens** (seleção pelo número + barra).
- **Modelo no editor em tela cheia**: o mesmo `contract-editor.js` com `CT_EDITOR.mode = 'model'`
  (`ContractLibraryController::modelEditorConfig`, view `model-editor`), sem salvar automático (botão Salvar →
  `PUT models.update` em JSON). Opções comuns aos dois modos em `ContractEditorOptions`. Editor em passos do
  modelo em `?classico=1`. Mudou algo no editor? Confira os dois modos (`MODEL` no JS).
- **Salvar na biblioteca**: janela (título, categoria, setor); título repetido no setor → 409 com a existente
  (substituir = PUT, ou `as_new`); remissão para fora da cláusula vira texto fixo se marcado.
- **Substituir modelo** pelo cartão "Salvar como modelo" (`replace_id`, `ContractService::replaceModelFrom`:
  mantém quem assina e a vigência do modelo); nome repetido não cria outro.
- **Variável fora do texto não trava nem avisa** (`variableProblems` olha o `variableUsage`); editor com
  Remover (valor fixo ou nada) e Remover as não usadas.
- **Calibri, espaçamento 1,5** no texto do contrato (editor, prévia, Word, PDF do contrato). PDF com a Carlito
  (`resources/fonts/carlito`, OFL) e medidas em `storage/fonts`. Documentos de Assinaturas não mudam.
- **Leitor na tela do contrato** (`partials/reader`, `reader-clause`, `reader-note`): folha A4 como a do editor,
  Sumário, zoom, Tela cheia; observações, "nova/mudou" e Conferência dentro da cláusula. O que entra na cláusula
  é encaixado depois do `<h3>` da prévia (o renderer não muda; a prévia ganhou só as âncoras `ct-front`,
  `ct-cons`, `ct-end`). A validação da Gerência fica no painel da direita (`#ctDecide`) e a observação por
  cláusula é um `textarea form="ctDecide"` na folha. Mudou o HTML da prévia (`<section class="ct-clause"…><h3>`
  ou `class="ct-item" data-item`)? Confira o leitor.

## Envio automático, visto PNG, tablet sem PIN, NAS e tabelas (11/12/2026, fim do dia)

Detalhes em [contratos.md](../funcionalidades/contratos.md), primeira seção.

- **Tablet da Gerência só com matrícula** (`ContractKioskService::login`): usuário ativo do setor Gerência,
  sem PIN (decisão consciente do usuário). Throttle e log de tentativa continuam.
- **Aprovar congela e envia** (`ContractSigningDispatcher::afterApproval`, chamado por `ContractService::approve`):
  `SignatureDocumentService::freeze(..., notifyDirectors: false)`, link remoto para todos do Clube (diretores,
  presidente, testemunhas); `EXTERNAL_PARTIES` (contratada, fiador) esperam o presidente. Falhou o congelamento
  (ex.: CPF faltando, identidade por e-mail) → o documento fica em rascunho e o aviso sai na mensagem da aprovação.
  Sem assinatura remota configurada, o diretor recebe o aviso do tablet (`NotifySignatureDirector`).
- **Depois de cada assinatura** (`SignatureCaptureService` → `ContractService::signatureSigned`): presidente
  assinou → `afterSignature` manda o link para contratada/fiador. Eventos `document_frozen` e `signing_sent`.
- **Sem prazo para assinar** (30/12/2026): documento de contrato não expira (`SignatureDocument::noDeadlineReason`);
  os 7 dias são só de Assinaturas. O link por e-mail continua valendo 7 dias, e o reenvio gera outro.
- **"Reabrir"** depois da aprovação pede cancelar o documento antes (ele já nasce congelado).
- **NAS gradual** (`SignatureArchiver::archiveProgress`, job `ArchiveSignatureProgress`, afterCommit, lock por
  documento): na aprovação e a cada assinatura grava o PDF parcial (`currentPdf`, que lança se a montagem falhar) em `archive_path` sem
  `archived_at`; a via final substitui no mesmo caminho; cancelado/recusado/expirado apaga a cópia parcial.
  Só com `SIGNATURE_ARCHIVE_ENABLED`. Vale para qualquer documento de Assinaturas que já tenha cópia parcial.
- **Tabelas no editor** (`contract-editor.js`, bloco "Tabelas"): Inserir › Tabela (grade 8×8, máx. 40×8),
  +/− linha/coluna, cabeçalho, colar tabela do Word/Excel; Tab anda entre células. Sem mesclar (o
  `HtmlSanitizer` tira colspan/rowspan). No Word sai como tabela (`ContractDocxExporter::table`).

## Cabeçalho livre e anexos no documento (16/12/2026)

- Cabeçalho: `content.qualification.heading` ('' = padrão `ContractQualification::HEADING`/`HEADING_ADDENDUM`,
  campos `{contratada}` e `{aditivo}`); `headingText` no `ContractRenderer`.
- Anexos: `with_initials` no anexo do contrato; a cópia no documento tem `appendix`/`appendix_initials` e o
  `SignatureAppendixComposer` (FPDI) costura texto → anexos → manifesto, com a faixa de visto nas páginas do anexo.
  Leitor e tablet mostram os anexos depois do texto (`partials/annexes`, pdf.js).

## Pasta no servidor de arquivos (14/12/2026)

- `Lara/Contratos/<CONTRATADA>/<data> - <número> - <título> - <código>.pdf` (`SignatureArchiver::contractPathFor`): a
  contratada do conteúdo do contrato (`counterpartyName`), não o primeiro signatário.
- `signature:archive --organizar-contratos` move as cópias antigas de "Documentos avulsos" (`relocateContract`).

## PDF atual (15/12/2026)

- `contract-signatures.pdf?versao=atual` (`SignatureDocumentRenderer::currentPdf`): o documento na etapa de agora
  (visto da Gerência + assinaturas), nada gravado. Links na tela do documento, na do contrato e na lista.
- `signature:archive` regrava a cópia parcial atrasada do NAS (`SignatureArchiver::staleProgress`).

## Cada documento num módulo só (14/12/2026)

- Origem gravada em `signature_documents.signature_contract_id` (pelo `ContractDocumentGenerator`; nunca apague).
  Use `SignatureDocument::fromContracts()` / `outsideContracts()` / `contractsVisibleTo()` e `isContract()`.
  **Não** use `has('contract')` para dizer "é de contrato": `contract` é só o documento atual, e o contrato
  reaberto ou recusado o solta.
- Web: Assinaturas › Documentos não lista contrato (`outsideContracts`); documento de contrato aberto por
  `signature-documents.*` vai com 307 para `contract-signatures.*` (`RedirectContractDocument`).
- Tablet da diretoria: abas Documentos × Contratos (`module` no payload de `pendentes`); lote de uma aba só
  (422 no `openBatch` se misturar).
- Detalhes em `docs/funcionalidades/contratos.md`, seção "Cada documento num módulo só".

## Separação de Assinaturas (04/11/2026)

- **Separou o produto, não o motor.** Menu, permissões, URLs, guia e resumo são de Contratos; classes
  (`App\Services\Signature\Contracts\*`, `Signature\Contract*Controller`, `SignatureContract*`), tabelas
  `signature_contract*`, config `signature.contracts.*`/`SIGNATURE_CONTRACT_*` e views
  `resources/views/signature/contracts/` continuam com o prefixo de Assinaturas. Não renomeie: não há ganho e
  cria migration em produção.
- **Compartilhado com Assinaturas:** papel timbrado (`SignatureLayout`, tela em Assinaturas → Modelos),
  Diretoria (o presidente = titular de `SIGNATURE_CONTRACT_PRESIDENT_AREA`), o documento de assinatura (o
  contrato gera um `SignatureDocument` de modelo `single_use`) e o tablet do balcão (`/assinatura/kiosk`, onde
  fica o botão da Gerência).
- **Menu** (`app/View/Navigation.php`, grupo "Contratos", `glyph` `doc`): Contratos (`contracts.index`,
  `assinatura.contratos`), Assinaturas (`contract-signatures.index`, `contratos.assinatura`), Biblioteca
  (`contract-library.index`, `acessar-biblioteca-contratos`), Prestadores (`contract-providers.index`,
  `assinatura.contratos`, desde 05/11/2026). Só permissão de catálogo no menu (a Gerência tem
  acesso total): Gate de cargo consultaria o banco em toda tela.
- **Permissões** (grupo "Contratos" no catálogo): `assinatura.contratos` (chave mantida de propósito: os setores
  já configurados não se perdem), `contratos.biblioteca` (cadastrar/editar/excluir na biblioteca e salvar
  modelo — `SignatureContractPolicy::manageLibrary`), `contratos.assinatura` (aba Assinaturas —
  `SignatureDocumentPolicy::conductsContract`: setor do contrato ou Gerência).
- **Rotas:** `/contratos` (`contracts.*`), `/contratos/biblioteca` (`contract-library.*`),
  `/contratos/assinaturas` (`contract-signatures.*`); `/assinatura/contratos/*` redireciona (301,
  `contracts.legacy`). As rotas de UM documento são a closure `$rotasDoDocumento` registrada em
  `signature-documents.*` e em `contract-signatures.*` (+ `EnsureContractDocument`).
- **`App\Support\DocumentRoutes`:** toda view de documento (`resources/views/signature/documents/**`) e os
  redirecionamentos dos controllers de documento pedem a rota por ele. **Rota nova de documento: registre na
  closure e use `DocumentRoutes::route()`**, senão a aba de Contratos leva o usuário para Assinaturas (onde ele
  pode não ter permissão).
- **Tablet da Gerência:** lê, comenta, decide, pede a revisão do Claude e edita o título e o texto das
  cláusulas (`ContractKioskService::applyEdits`, só cláusulas existentes, pelo uid).
- **Visto da Gerência na aprovação (04/11/2026; PNG desde 11/12/2026):** obrigatório para aprovar. Não se
  desenha mais: cada gerente envia um PNG em `contracts.initials.edit` ("Meu visto", `ContractInitialsController`),
  guardado em `signature/contracts/vistos/usuario-{id}.png`; na aprovação `ContractApprovalInitials::forApproval`
  copia esse PNG para o contrato, guardado na versão aprovada e
  copiado para o documento (`signature_documents.approval_initials_path`/`_label`). O renderer desenha a caixa
  "Visto — Gerência" primeiro na faixa do visto de todas as páginas, já preenchida no original; a faixa existe
  também com o visto dos signatários dispensado (gov.br).
- **Revisão jurídica (04/11/2026):** pedida pela Gerência (computador ou tablet), a revisão do Claude traz
  `legal` = risco baixo/médio/alto, resumo e fraquezas; risco alto força `seek_lawyer` e a tela orienta procurar
  um jurídico especializado. Só orienta (não trava aprovar). `ContractAiReviewer::LEGAL_SYSTEM`/`legal()`,
  `SignatureContractAiReview::legalReview()/seeksLawyer()`.
- **Revisão pelo Claude:** em todo pedido dá para anexar trechos de texto (`extras`, até 5 × 12.000
  caracteres) que vão como material de referência depois da minuta e ficam na revisão.
- Nenhuma API externa: nenhum prompt para outro agente.

## Cabeçalho fixo e aditivos (05/11/2026)

Detalhes em [contratos.md › Cabeçalho fixo e aditivos](../funcionalidades/contratos.md#cabeçalho-fixo-e-aditivos-05112026).

- Cabeçalho (padrão; editável desde 16/12/2026) "CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: CLUBE DOS FUNCIONÁRIOS DA CSN E <PRESTADOR>"
  (`headingText`; o título é só nome interno); aditivo "1º TERMO ADITIVO AO CONTRATO CT-e - … DE PRESTAÇÃO…". O PDF
  de contrato não imprime o título do documento; o Word não leva título no cabeçalho de texto.
- Aditivo só de contrato **assinado** (`isSigned`), pelo botão ou pelo Novo contrato (`kind=addendum`). Base =
  último aditivo assinado ou o principal (`addendumBase`). Herda partes, CNPJ, variáveis e só o signatário da
  contratada. `[[original:chave]]` no texto. `content.addendum` é refeito por `withAddendumContext` a cada
  gravação — quem grava `content` por fora tem de passar por ele.
- Bloco de assinaturas: nome em MAIÚSCULAS e só o cargo (diretor = área da Diretoria; demais = `caption`), sem
  o papel. `documentSigners()['cargo']` (prévia/Word) e `SignatureDocumentRenderer::contractCaptions` (PDF e visto).
  Duas colunas em todo lugar (PDF `sig-grid`, prévia `.ct-sigs`, Word `signatureGrid` = tabela sem borda com
  `cantSplit`); no Word, linha + nome + cargo também com `keepNext` para não se separarem entre folhas.
- Marcar/desmarcar como aditivo antes da aprovação (`canChangeKind`, policy `changeKind`, rotas
  `contracts.link-addendum`/`unlink-addendum`); marcar só completa (`completeFrom`).
- Cancelar até a assinatura terminar (`canBeCanceled`; cancela o documento junto) e arquivar qualquer um
  (`archived_at`, só tira das abas; aba `arquivados`), motivo obrigatório nos dois; policies `cancel`/`archive`
  (setor e Gerência); rotas `contracts.cancel`/`archive`/`unarchive`; e-mail `SignatureContractCanceledMail`.
  Toda consulta nova da lista precisa de `archived(false)`. Desde 11/12/2026 a aba Todos esconde os
  cancelados quando não há `status` no filtro (escolher "Cancelado" os mostra).
- Vigência: `content.validity` {months, until}; ao ir para assinado (`SignatureStateMachine::documentTo` →
  `ContractService::documentSigned`) grava `signed_at`/`expires_on`; `setValidity` para os já assinados
  (`contracts.validity`). Aviso a 60/30/15 dias (`contratos:avisar-vencimento`, diário 08:00, `expiry_alerts`),
  aba `vencendo`.
- Notificações (sino + navegador, como os avisos): `ContractNotifier` → `ContractMovement` (database). Consulta
  `users` (mysql): nos testes é um espião (`CreatesSignatureSchema`). Movimentação nova = chame
  `$this->notifier->notify(...)` no ContractService.

## Revisões da apresentação (05/11/2026)

Detalhes em [contratos.md › Revisões da apresentação](../funcionalidades/contratos.md#revisões-da-apresentação-05112026).

- **Variáveis:** desde 09/11/2026 só o campo do preenchimento à vista, com o nome como rótulo; nome/tipo/Remover em
  `<details data-var-settings>`; o campo segue o tipo (`ContractVariables::INPUTS`, `aplicaTipo()` no editor; data no
  calendário, guardada como dd/mm/aaaa por `storedValue()`). Antes: campo "Preenchimento" (não "Valor"); `ContractVariables::GUESS`/`guessType()` (tipo pelo nome,
  mesmas regex no editor) e `COMMON` (variáveis comuns); `ContractRenderer::variableUsage()` (onde é usada +
  `[[marcador]]` sem variável, que o editor cria sozinho).
- **Salvar automático:** `content_revision` + `ContractService::save(..., $expectedRevision, $force)` →
  `ContractConflictException`; rota `contracts.autosave` (JSON, 409 `conflict`/`reload`); tablet idem pelo
  `quiosque.gerencia.update`. Mexeu no que grava `content`? Suba a revisão (passe pelo `save`).
- **Telas de duas colunas:** `split-lg`/`split-xl` + `split-pane` (app.css). Editor com abas Prévia | Conferência |
  Claude; a prévia rola até a cláusula em edição (`rolaPrevia`). Revisão do Claude em `<details data-ai-result>`.
- **Prestadores** (`/contratos/prestadores`, `ContractProviderController`, `manageProviders` = quem acessa
  Contratos): mesma tabela de contratadas, `active` (inativa, não exclui), documento único.
- **Recusa na assinatura:** presidente ou contratada recusa (tablet, link, ou o presidente na tela —
  `contracts.refuse-signature`) → contrato devolvido com o motivo, documento encerrado, aprovado de novo gera
  documento novo. Testemunha/fiador só encerram o documento (gera-se outro). `ContractService::signatureRefused`
  (chamado pelo `SignatureCaptureService::refuse`), `refuseByPresident`, `refusalRole`, `presidentSignerFor`.
  O presidente vê o que aguarda a assinatura dele (`view`), mas `manage` não.
- **Andamento:** aba "Em assinatura" (`scopeInSigning`), coluna Assinatura e cartão na tela
  (`signingProgress()`, `partials/signing-progress`).
- **Editar modelo (06/11/2026):** Biblioteca › Modelos › **Editar** (`contract-library.models.edit|update|preview|
  clauses`, `ContractLibraryController`, `manageLibrary` + setor visível). View `signature/contracts/model-edit`,
  que reaproveita as partials do editor com `'modelo' => true` (party: só papel/tipo/termo; signer: só papel,
  cargo e diretor; variable: sem "Preenchimento") e o `editor-js` com `urls.autosave = null` (sem salvar
  automático). Grava por `ContractService::updateModel` → `modelOnly()` (a mesma régua do `saveAsModel`, que
  descarta dados de pessoa, valores e a data fixa da vigência). Conferência: `ContractRenderer::problems($c, true)`
  (não cobra contratada, preenchimento, signatários nem presidente). Contrato já feito não muda (tem cópia).
  Coluna `updated_by_name` (migration `2026_11_06_100000`).

## Detalhes (desde 27/10/2026)

Contrato redigido no Lara em cláusulas, validado pela Gerência e, aprovado, transformado em documento de
assinatura **em rascunho** (sem congelar). Doc completa: [docs/funcionalidades/contratos.md](../funcionalidades/contratos.md).
Guia do usuário: [docs/guias/contratos.md](../guias/contratos.md) (e a seção 13 do guia ilustrado de Assinaturas).

- **Decisões do usuário:** qualquer usuário com `assinatura.contratos` redige, no próprio setor (cada setor só
  vê os seus); **só a Gerência valida** (setor Gerência, qualquer papel; pode validar o próprio; pode ajustar
  direto); e-mail de "para validar" só ao **coordenador** da Gerência; número `CT-e - X/AA` único para todos os
  setores; o clube = um dos 2 CNPJs, representado **sempre pelo presidente** (contratante, ou contratado desde 18/12/2026); contratada digitada
  (sem Questor) e guardada; data = data automática da assinatura; visto em todas as páginas; anexos seguem;
  biblioteca e modelos por setor; aditivos; exporta Word.
- **Peças:** `app/Services/Signature/Contracts/` — `ContractContent` (forma e normalização do `content`; única
  entrada), `ContractRenderer` (FONTE ÚNICA do texto: `blocks()` → prévia, documento e Word; numeração,
  `[[variável]]`, `[[ref:uid]]`, `problems()`), `ContractVariables` (extenso), `ContractClub` (CNPJs e
  presidente = titular da área `SIGNATURE_CONTRACT_PRESIDENT_AREA`), `ContractService` (ciclo), 
  `ContractDocumentGenerator` (modelo `single_use` + `SignatureDocumentService::create`), `ContractDiff`,
  `ContractDocxExporter` (ZipArchive, sem dependência), `ContractRecipients`. `App\Support\NumeroPorExtenso`.
  Controllers `Signature\ContractController` e `ContractLibraryController`; `SignatureContractPolicy`; 8 models
  `SignatureContract*`; views em `resources/views/signature/contracts/`.
- **Criação em passos (04/11/2026):** Novo contrato = 1. Contrato, 2. Contratado (obrigatório; vira a primeira
  contratada com o termo do modelo e o signatário da contratada — `ContractService::withMainParty`); o editor é em
  passos livres (Contratado, Variáveis, Cláusulas, Quem assina) com o partial `signature.documents.partials.steps`
  (`data-step-start`, `data-step-current`, evento `step:shown`).
- **Modelos-base (04/11/2026):** `ContractBaseModels` (11 modelos — o 11º, atração musical, em 06/11/2026 —
  e 9 cláusulas avulsas tirados dos PDFs do clube) gravados por `php artisan contratos:modelos-base --setor=…` (`ImportContractBaseModels`, idempotente,
  não roda no deploy). Remissão no catálogo: `{ref:chave.N}`. Teste: `SignatureContractBaseModelsTest`.
- **Numeração não se guarda:** é calculada da posição. Remissão é `[[ref:uid]]` (uid de cláusula/item). Ao copiar
  cláusula (biblioteca, modelo, aditivo), `ContractContent::freshUids` dá uid novo e troca as remissões internas.
- **Documento gerado:** uma parte por signatário (`p1…`, marcadores `[[assinatura:pN]]` vizinhos), presidente
  primeiro (diretor), `requires_initials`, data `[[data_da_assinatura]]` (`DATE_SIGNING_LONG`), `created_by` = quem
  redigiu. Diretor sem mandato vira aviso e fica de fora (o `freeze` cobra a parte). Gerado DEPOIS do commit da
  aprovação; falhou ou foi cancelado → botão "Gerar documento de assinatura".
- **Reabrir** só enquanto o documento não foi congelado (cancela o rascunho dele; o número fica).
- **Menu** usa só permissões do catálogo (`P::ASSINATURA_CONTRATOS`, `P::CONTRATOS_ASSINATURA`, `acessar-biblioteca-contratos`; a Gerência tem acesso total). Nada de Gate de cargo no menu.
- `User::isManagementMember()` e `User::sectorIds()` (memorizados) — mocke nos testes.
- **CSS:** as telas usam classes Tailwind novas; em dev, `npm run build` depois de puxar (sem isso o editor sai em
  colunas de 1/5). O deploy já roda o build.
- Migration `2026_10_29_100000`. Config `signature.contracts.*` / `SIGNATURE_CONTRACT_*`. Testes:
  `SignatureContractTest`, `Unit\NumeroPorExtensoTest`, esquema `CreatesContractSchema`.
- **Validação no tablet do balcão** (decisão do usuário): botão "Validação de contratos (Gerência)" na espera do
  quiosque (`CFG.gerencia`, só no balcão) → página própria `/assinatura/kiosk/gerencia` (`quiosque/gerencia.blade.php`). Desde 11/11/2026: CSS
  `resources/css/quiosque-gerencia.css` e JS `resources/js/quiosque-gerencia.js` (Vite; URLs, ociosidade e
  mínimo de pontos do visto chegam por `window.GERENCIA`), faixa da caneta (`.q-band`), em pé e deitado
  (deitado: entrada com a faixa ao lado, lista em duas colunas, folhas como diálogos no centro).
  `tests/Feature/SignatureKioskPageTest.php` confere que todo `$('#id')` do JS existe na página.
  Matrícula + PIN, cookie `lara_management`, `ContractKioskService` (desenho do `DirectorKioskService`: hash no cache,
  limite por matrícula, setor Gerência reconferido a cada chamada). Lê, comenta tocando na cláusula, aprova/devolve
  pelo `ContractService`; desde 04/11/2026 também edita o texto (`update`) e pede a revisão do Claude (`ai-review`). Rotas `quiosque.gerencia.*`. Testes: `SignatureContractKioskTest`.
- **Fora da revisão interna (30/10/2026):** `SignatureDocument::isContract()` (relação `contract`, por
  `signature_document_id`) em `skipsReview()`. Por isso `signature_contracts` entrou no `CreatesSignatureSchema`.
- **Busca (30/10/2026):** `SignatureContract::scopeSearch` e `SignatureDocument::scopeSearch` acham número em
  qualquer grafia (`splitNumberSearch`), parte e CNPJ (`parties_search`, mantido pelo `saving`). Filtro de
  documentos `?modelo=contratos`.
- **Revisão automática pelo Claude** (Gerência, 27/10/2026; quem redige, 30/10/2026, policy `aiReview` = `update`;
  no editor, "Salvar e analisar" = `next=ai-review`): cartão na tela do contrato manda o texto ao
  Claude Haiku 5.5 (`ContractAiReviewer` → `App\Services\Claude\ClaudeClient`, SDK `anthropic-ai/sdk`) e guarda
  veredito, resumo e apontamentos por cláusula em `signature_contract_ai_reviews` (mesmo texto e mesma escolha de
  trechos = mesma revisão, pelo `sha256` + `withheld`). Desde 28/10, trecho (parágrafo da qualificação, considerando,
  cláusula, assinaturas) com valores, CPF, documentos ou endereço (`SENSITIVE`) fica de fora, a menos que o gerente
  marque (`include[]`); a revisão grava em `withheld` o que não foi. "Levar para a observação" preenche o formulário
  de devolução. Só orienta. Sem `ANTHROPIC_API_KEY`, some. Rota `contracts.ai-review`, policy `aiReview`.
  Migrations `2026_10_29_110000` e `_130000`. Testes: `SignatureContractAiReviewTest`.
  Ver [claude-api.md](../funcionalidades/claude-api.md).
- Não mexe em API externa nossa: nenhum prompt para outro agente (a Anthropic é serviço de terceiro).
- **Word no papel timbrado (04/11/2026):** `ContractDocxExporter` passa `pages:` ao `DocxWriter::package()`, montado
  por `App\Services\Signature\SignatureLayoutDocx` a partir do `SignatureLayout::current()` (o VIGENTE no download;
  o Word é cópia de trabalho). Tamanhos de `SignaturePageGeometry` (os mesmos do PDF), largura limitada à área de
  texto do Word; "de borda a borda" vira imagem ancorada na borda do papel (`DocxWriter::picture(..., 'top'|'bottom')`).
  Sem imagem de cabeçalho, sai o cabeçalho de texto padrão (nome do Clube + número/título). `DocxWriter` ganhou
  `picture()`, `run()` com `color`/`sz` e cabeçalho/rodapé no pacote (`header1.xml`, `footer1.xml`, `word/media/`).
  O `DocxTemplateExporter` (modelos) segue sem papel timbrado. O PDF de assinatura já usava o papel timbrado (preso no
  congelamento). Testes: `SignatureContractTest::test_word_sai_no_papel_timbrado` e `..._sem_papel_timbrado_...`.
