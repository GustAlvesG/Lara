# Contratos (módulo Contratos)

Desde 27/10/2026. Branch `contratos`. **Módulo próprio no menu desde 04/11/2026** (antes: Assinaturas →
Contratos) — ver [Módulo próprio](#módulo-próprio-04112026).

O contrato é **redigido no Lara em cláusulas**, **validado pela Gerência no Lara** e, aprovado, vira um
**documento de assinatura em rascunho** do módulo Assinaturas. Antes, a compradora imprimia o contrato,
o gerente devolvia com observações à mão e ela redigitava, várias vezes. Os dois contratos reais usados
como referência (CT 175/26, prestação de serviços; CT 135.26, locação) tinham os erros que o auxiliar
evita: remissão para o item errado ("cláusula penal do item 7.1", que era o 6.1), termo digitado errado
("CONTRADATA", "CONTRATADO", "O LOCATÁRIA") e nome de outro fornecedor esquecido no texto.

Guia do usuário: [docs/guias/contratos.md](../guias/contratos.md) (a seção 13 do guia ilustrado de Assinaturas,
`resources/views/signature/guide/content.blade.php`, segue com o passo a passo).
Resumo para agentes: [docs/resumo-modulos/Contratos.md](../resumo-modulos/Contratos.md).

## Clube contratado (18/12/2026)

Pedido do usuário: até aqui o clube era sempre o CONTRATANTE (`ContractClub`, "representado sempre pelo
presidente"). Agora o contrato diz o **papel do clube**: `content.club_role` = `contratante` (padrão, o de sempre)
ou `contratada` (o clube presta o serviço, cede o espaço, vende o patrocínio).

- **Os códigos não mudam.** A parte `role: contratada` e o signatário `party: contratada` continuam sendo **a outra
  parte**, e `party: contratante` continua sendo o clube (presidente, diretores). Nada de migration: contrato sem o
  campo é `contratante`. `counterpartyName()`, a pasta do NAS (`Contratos/<outra parte>/`), o
  `ContractSigningDispatcher::EXTERNAL_PARTIES` (a outra parte e o fiador recebem o link depois do presidente) e a
  recusa (`refusalRole`) seguem iguais.
- **O que muda** (`ContractContent`):
  - `CLUB_ROLES`, `CLUB_TERMS` (CONTRATANTE / CONTRATADO), `PARTY_TERMS` (CONTRATADA / CONTRATANTE) — termos padrão
    por papel; `normalize()` usa o padrão do papel quando o termo vem em branco.
  - `clubIsContracted()`, `partyRoles($content)` e `signerParties($content)` (rótulos: "Contratante", "Pelo clube
    (Contratado)", "Pela contratante"), `otherPartyName()` (contratada/contratante, para as mensagens).
  - `withClubRole($content, $role)`: troca o papel e passa ao padrão novo **só** os termos que estão em
    CONTRATANTE/CONTRATADO/CONTRATADA (LOCADOR, PATROCINADA ficam). É idempotente — o editor troca na tela e o
    servidor pode trocar de novo sem estragar.
- **Renderer** (`ContractRenderer`): qualificação com quem contrata primeiro (outra parte → clube → fiadores);
  cabeçalho padrão `ContractQualification::headingDefault()` (`HEADING_CLUB_CONTRACTED`, "… ENTRE SI FAZEM:
  {contratante} E CLUBE DOS FUNCIONÁRIOS DA CSN."); campo novo **{contratante}** no cabeçalho ({contratante} e
  {contratada} são o nome de quem tem o papel; o clube sai como `CLUB_HEADING_NAME`). Marcadores
  **[[contratante]]/[[contratada]] seguem o papel** (com o clube contratado, [[contratada]] é o termo do clube); os
  `contratada_*` continuam da outra parte (rótulos em `builtinLabels()`). Mensagens da Conferência falam "da
  contratante" quando é o caso.
- **Gravação**: `ContractService::keepClubRole` no `save` e no `updateModel` — quem não manda o campo (tablet da
  Gerência, formulário antigo) mantém o gravado; trocado, aplica `withClubRole`. Criação: `create(..., $clubRole)`
  (campo `club_role` em `contracts.store`, validado em `CLUB_ROLES`; em branco = o do modelo). Aditivo
  (`inheritedContent`) e modelo (`modelOnly`) levam o `club_role`. `ContractDiff` mostra "Papel do clube".
- **Telas**: Novo contrato ganha "Neste contrato, o clube é" no passo Contrato (o modelo marca o dele, por
  `data-club-role`) e o passo 2 passou a se chamar **Outra parte**. Editor em tela cheia: cartão **O clube** na aba
  Partes com o seletor (`setClubRole` no `contract-editor.js`, mesma régua do `withClubRole`; rótulos por
  `partyRolesContracted`/`signerPartiesContracted` do `ContractEditorOptions`). Editor em passos e de modelo
  (`?classico=1`): select `club_role`. Lista: coluna **Outra parte** com "clube contratado"; tela do contrato idem
  na faixa.
- **Importação do Word** (`ImportBuilder`): clube chamado de CONTRATADO/CONTRATADA, ou a outra parte de
  CONTRATANTE, → `club_role = contratada`.
- **Revisão do Claude** (`ContractAiReviewer`): com o clube contratado, o prompt diz isso e a revisão jurídica
  olha "do ponto de vista do clube (aqui, o CONTRATADO)".
- Os modelos-base (`ContractBaseModels`) continuam com o clube contratante.
- Testes: `SignatureContractTest::test_clube_contratado_*` e `test_criar_com_o_clube_contratado_*`,
  `ContractWordImportTest::test_word_com_o_clube_contratado_*`.
- Nenhuma API externa: nenhum prompt para outro agente.

## Cor da célula, largura da coluna, quebra de página e formatação do Word (16/12/2026)

Pedido do usuário, depois da cor e do alinhamento (seção abaixo): as sugestões 3 (cor de fundo da célula e
largura das colunas), 6 (quebra de página manual) e 7 (trazer cor e alinhamento ao importar um Word).

- **Como fica guardado** (o editor grava, o importador produz e o servidor aceita o mesmo HTML):
  - cor de fundo da célula: `background-color` no `td`/`th` (já era do padrão do `HtmlSanitizer`);
  - largura da coluna: `width: N%` (inteiro, 1–100) **só nas células da 1ª linha** — `ContractContent::HTML_STYLES`
    aceita `width` em `td`/`th` e o `HtmlSanitizer` só deixa passar porcentagem (px, pt, auto saem);
  - quebra de página: **`<hr>`** (`ContractContent::HTML_TAGS`). No texto do contrato `<hr>` nunca é linha
    horizontal. Os atributos saem no saneamento.
- **Editor em tela cheia**: em **Inserir › Tabela**, **Cor da célula ▾** (`menuColor(btn, 'cell')` → `cellColor`,
  nas células que a seleção toca, `selectedCells`, ou na do cursor) e **Largura ▾** (`menuColWidth` →
  `setColWidth`: automática, 10–70%, igualar, todas automáticas; passando de 100% a coluna mudada é reduzida).
  Em **Inserir › Página**, **Quebra de página** (`insertPageBreak`): `<hr>` depois do bloco do cursor, só em item
  e fora de tabela; texto solto vira `<p>` antes. Serializador: `HR` entrou em `BLOCKS` (`blockHtml` devolve
  `<hr>`); a célula sai por `cellAttr` (alinhamento, fundo e, na 1ª linha, a largura). "Cabeçalho" copia o
  `style` da célula; tirar a 1ª linha passa as larguras para a nova 1ª. Tabela colada não traz `<hr>`. CSS: a
  tabela tem `width: 100%` no editor e no leitor (como no PDF e no Word); `hr` aparece como linha tracejada
  "Quebra de página".
- **Tela e PDF** (`ContractRenderer::pageBreaks`): `<hr>` vira `<div class="ct-pagebreak" style="page-break-before:
  always;">` no item e no considerando — não pode sair `<hr>`, porque no documento de assinatura (`body_html`)
  `<hr>` é linha. Item que começa por quebra: a quebra vem antes do número (`prefix`).
- **Word** (`ContractDocxExporter`/`DocxWriter`): `<hr>` → `DocxWriter::pageBreak()` (`<w:br w:type="page"/>`;
  o número do item vai para o primeiro parágrafo depois dela); `DocxWriter::table()` aceita célula
  `['xml' => …, 'fill' => 'RRGGBB']` (`w:shd` no `w:tcPr`) e `widths` (% por coluna; com alguma largura, a grade
  fica fixa, `w:tblLayout fixed`, e as colunas sem largura dividem o que sobra).
- **Importação do Word** (`DocxParagraphReader` + `ImportBuilder`): cor do texto (`w:color`, menos preto/auto)
  e realce (`w:highlight` pelo nome, ou `w:shd` menos branco) do run viram `<span style>` — o formato do
  caractere continua inteiro, com o índice da cor em `$colors` acima dos 3 bits de negrito/itálico/sublinhado;
  `w:jc` do parágrafo vira `align` (left/center/right; justificado é o padrão e não é marcado) e o
  `ImportBuilder` escreve `<p style="text-align: …">` (menos no resto da linha do título da cláusula); na tabela
  de dados, `w:shd` do `w:tcPr`, o `w:jc` do primeiro parágrafo da célula e a grade `w:tblGrid` em % (só se o
  número de colunas bate — com célula mesclada, sem largura). Quebra de página: `w:br type=page` antes do texto
  (ou parágrafo vazio), `w:pageBreakBefore` e `w:sectPr` não contínuo marcam `break` no parágrafo seguinte; o
  `ImportBuilder` põe `<hr>` no fim do último item escrito (antes da 1ª cláusula, a quebra se perde). As junções
  de linha (`joinBrokenLines`) não atravessam uma quebra. Estilos de caractere/parágrafo do Word não são lidos.
- **Editor em passos**: botão **Quebra de página** (`insertHorizontalRule`); sem cor da célula nem largura.
- O tablet da Gerência não ganhou os botões; `<hr>` aparece lá como linha e passa pelo mesmo `normalize`.
- Testes: `SignatureContractTest` (`test_cor_da_celula_largura_e_quebra_de_pagina_*`, e o do InfoClube agora
  confere que `<hr>` e `width` não passam lá); `ContractWordImportTest::test_cor_alinhamento_tabela_e_quebra_de_pagina_vem_do_word`
  (o `BuildsContractDocx` aceita `['xml' => …]`).

## Cor do texto, cor de fundo e alinhamento (16/12/2026)

Pedido do usuário: editar a cor do texto e do fundo e alinhar à esquerda, ao centro, à direita e justificado,
"para texto, tabelas etc.".

- **Editor em tela cheia** (`resources/js/contract-editor.js`): em **Página inicial › Fonte**, **A ▾** (cor do
  texto) e **ab ▾** (realce) abrem a paleta (`PALETTE`), **Automático/Sem fundo** e **Outra cor…** (`input
  type=color`; a seleção é guardada ao abrir o menu, `keepSelection`, porque o seletor tira o foco). Aplica com
  `execCommand('foreColor'|'hiliteColor')` com `styleWithCSS` ligado só durante o comando (ligado o tempo
  todo, o negrito viraria `font-weight` e não `<strong>`). "Sem cor" aplica a cor-sentinela `NO_COLOR`
  (#010203), que o serializador descarta. Em **Parágrafo**, quatro botões (`align-left|center|right|justify` →
  `setAlign`) põem `text-align` direto no bloco: nas células (`td`/`th`) que a seleção toca, nos `li` e nos
  parágrafos filhos do item; texto solto (item novo sem `<p>`) vira parágrafo antes. Sem atalho de teclado:
  Ctrl+L/E/R/J são do navegador.
- **Serializador**: `inlineHtml` grava a cor como `<span style="color: #rrggbb; background-color: #rrggbb">`
  (rgb do navegador → hex, `cssHex`); `blockHtml` grava `text-align` em `p`, `li`, `td` e `th` (`alignAttr`;
  na célula vale também o de um `div` dentro, `cellAlign`, que é onde o navegador às vezes põe).
- **Servidor**: `ContractContent::HTML_STYLES` diz o que o `HtmlSanitizer` aceita além do padrão — `color` no
  `span`, `text-align` (left/center/right/justify) em `p`, `div`, `li`, `td`, `th`. O realce
  (`background-color` em span/td/th) já era padrão. Valores conferidos (cor em hex/rgb/nome; nada de `url()`),
  o resto do `style` sai. O InfoClube não passa `$extraStyles` e continua só com o realce. Parágrafo vazio com
  `style` também é limpo.
- **Prévia, tela do contrato e PDF**: o HTML vai como está; o número do item (`ContractRenderer::prefix`) entra
  também no `<p style="…">` alinhado.
- **Word** (`ContractDocxExporter`): `text-align` → `w:jc` do parágrafo (justify = `both`) e da célula (sem
  alinhamento, a célula segue à esquerda e o item justificado); cor → `w:color`; realce → `w:shd` no run
  (`DocxWriter::run` ganhou `shd`; `DocxWriter::hexColor` converte a cor do CSS).
- **Editor em passos** (`partials/rich.blade.php` + `editor-js`): `input type=color` para cor e fundo e os
  `justifyLeft|Center|Right|Full`, com `styleWithCSS` ligado no comando.
- O tablet da Gerência não ganhou botões de cor/alinhamento; o que ele grava passa pelo mesmo `normalize`.
- Testes: `SignatureContractTest` (`test_cor_e_alinhamento_*`, `test_infoclube_continua_sem_cor_do_texto_nem_alinhamento`).

## Envio automático, visto em PNG, tablet sem PIN, NAS e tabelas (11/12/2026, fim do dia)

Decisões do usuário, na `main`:

- **Entrada do tablet da Gerência só pela matrícula** (sem PIN; o usuário está ciente da segurança menor).
  `ContractKioskService::login(matricula, ip)`: entra quem existe, está ativo (`status_id = 1`) e é do setor
  Gerência; qualquer outro caso tem a MESMA resposta ("Matrícula não encontrada entre os usuários ativos da
  Gerência.") e conta no limite de tentativas por matrícula. Sessão, cookie e ociosidade continuam iguais.
  Tela e JS sem o campo `#pin`. A Assinatura da Diretoria continua com PIN (não mudou).
- **Visto da Gerência em PNG, um por gerente** (escolha do usuário entre: PNG de cada gerente, PNG único do
  setor, PNG a cada aprovação). `ContractApprovalInitials`: o arquivo fica em caminho fixo do disco do módulo,
  `signature/contracts/vistos/usuario-{id}.png` (sem tabela, sem migration); `upload()` confere PNG (assinatura
  do arquivo), `max_signature_kb`, 20–2000 px de lado e recorta a margem transparente (`PngTrimmer`);
  `forApproval()` COPIA para `signature/contracts/{id}/visto-aprovacao-{uuid}.png` — é essa cópia que vai na
  versão aprovada e no documento (trocar o visto depois não muda o aprovado). Sem visto, `ContractException`
  ("Você ainda não enviou o seu visto…") nos dois `decide`. Tela **Meu visto**
  (`ContractInitialsController`, view `signature/contracts/initials`, rotas `contracts.initials.edit|update|
  destroy|image` em `contratos/meu-visto`): só `isManagementMember()` (403 para os demais), só no computador
  (o tablet entra só pela matrícula, então não troca visto). Botão **Meu visto** na lista de Contratos para a
  Gerência; o cartão de validação mostra o visto (ou o link para enviar, e **Aprovar** desligado). No tablet, o
  visto chega com o usuário (`user.initials`, data URL, no login e no batimento) e a folha "Aprovar" o mostra.
  O quadro de desenho (`partials/initials-pad`) saiu.
- **Aprovou → congela e envia** (`ContractSigningDispatcher`, chamado por `ContractService::approve` depois do
  commit e do `generateDocument`): `SignatureDocumentService::freeze($doc, $user, notifyDirectors: false)` e o
  link de assinatura remota (`RemoteSignatureService::send`, remetente "Lara (envio automático)", resposta para
  o e-mail de quem redigiu) a cada signatário pendente do CLUBE: presidente, outros diretores e testemunhas.
  **Contratada e fiador** (`EXTERNAL_PARTIES`) esperam: `ContractService::signatureSigned` (chamado pelo
  `SignatureCaptureService` depois do commit de cada assinatura que não fecha o documento) vê se quem assinou
  é o presidente (`documentSigners()[key].president`) e então manda o link a eles (só a quem não tem link
  válido). Sem presidente entre os signatários, todos recebem na aprovação (com aviso). Diretor que recebe o
  link ganha `director_notified_at` (o aviso do tablet não sai em dobro); diretor sem link recebe o
  `NotifySignatureDirector` de sempre. Quem fica sem link (sem e-mail, CPF inválido, remoto não configurado,
  erro de SMTP) vira pendência: no retorno do `approve` (`summary`, `dispatch`, `warnings`), no aviso a quem
  redigiu e no evento `signing_sent` do histórico (`para`, `aguardam`, `pendencias`). Congelar recusou (ex.:
  conferência por e-mail sem e-mail de alguém) → o documento fica em rascunho, o contrato continua aprovado e a
  mensagem diz o motivo. Evento `document_frozen`. Aviso no sino `sent` quando o presidente assina.
  O "Gerar documento de assinatura" manual (depois de cancelado/recusado) continua gerando em rascunho.
  Consequência: **Reabrir** só depois de cancelar o documento (ele já nasce congelado).
- **Sem prazo para assinar (30/12/2026, decisão do usuário)**: o documento de contrato aguarda assinatura sem
  expirar (`expires_at` nulo), no balcão, no link e no gov.br. Os 7 dias valem só para o módulo Assinaturas. A
  régua é `SignatureDocument::noDeadlineReason()`, usada pelo `SignatureDeadlineService`. O que já aguardava com
  prazo o perde na primeira passada do `signature:expire`. O **link** por e-mail continua valendo 7 dias
  (`SIGNATURE_REMOTE_TTL_DAYS`): vencido, envie outro; o contrato segue aguardando.
- **NAS: cópia parcial desde a aprovação** (`SignatureArchiver::archiveProgress`, job `ArchiveSignatureProgress`,
  só com `SIGNATURE_ARCHIVE_ENABLED=true`, o mesmo servidor de arquivos/FTP do arquivo de assinados). Depois do
  congelamento e de cada assinatura, grava o `readingPdf` (o original, ou o MODE_PROGRESS com quem já assinou)
  em `pathFor()` e guarda o caminho em `archive_path` com `archived_at` nulo (= parcial; a tela do documento
  mostra "Cópia parcial no servidor de arquivos"). A final (`archive`) reaproveita `archive_path` e substitui o
  arquivo. Trava `Cache::lock('signature-archive:{id}')` nas duas: a parcial nunca escreve por cima da final.
  Documento cancelado/recusado/expirado com cópia parcial: `SignatureStateMachine::documentTo` despacha o job,
  que apaga o arquivo e limpa `archive_path`. Eventos de auditoria `archived_progress` e `archive_removed`.
  Como o nome do arquivo leva a data, a cópia final fica com a data da aprovação (a da parcial).
- **Tabelas no editor em tela cheia**: **Inserir › Tabela ▾** (grade até 8 colunas; até 40 linhas) e o grupo
  **Tabela** da faixa (**+ Linha**, **+ Coluna**, **− Linha**, **− Coluna**, **Cabeçalho**, **Tirar tabela**),
  agindo na célula do cursor (`cellOfCaret`, `tableCommand`). Tab/Shift+Tab andam de célula (Tab na última cria
  linha), Enter quebra a linha na célula. Colar HTML com `<table>` (Word/Excel) num item insere a tabela limpa
  (`pasteTables` → `serialize`) depois do parágrafo do cursor. A serialização guarda `th` (a 1ª linha nasce
  cabeçalho) e tira o `<br>` final da célula; célula vazia ganha `<br>` ao editar (`toEditable`). Grade simples:
  o `HtmlSanitizer` tira `colspan`/`rowspan`/estilos. O Word (`ContractDocxExporter::table`) sai como `w:tbl`
  com borda, `th` em negrito, células completadas para a grade; item que começa por tabela põe o número num
  parágrafo antes. Folha e PDF já tinham o estilo; ganharam o fundo do `th`. O tablet preserva as tabelas ao
  editar (manda o HTML do item; o servidor saneia).

## Ajustes de 11/12/2026

Decisões do usuário, todas na `main`:

- **Número CT-e** (era CTL): ver "O número sai na aprovação" em [Fluxo](#fluxo) e a tabela de Configuração.
  O cabeçalho do aditivo põe o texto em maiúsculas, mas mantém o número como foi dado ("CT-e", não "CT-E";
  `ContractRenderer::headingText`).
- **Cancelados fora da aba Todos**: ver [Acesso](#acesso)/lista — `ContractController::index`.
- **Nome do contrato importado = nome do arquivo** (`ContractImporter::titleFromFileName`: sem `.docx`, `_`
  vira espaço, até 200). Vale no automático e no "eu marco"; o título que o Word tinha no alto não é mais usado
  como nome (continua fora do texto, como antes).
- **Excluir contrato cancelado** (`ContractService::delete`, policy `delete` = cancelado + `manage`, rota
  `DELETE contratos/{id}` `contracts.destroy`, cartão "Excluir ou arquivar" na tela do contrato). Apaga, um a um
  (não só pela cascata), comentários, revisões do Claude, anexos (e os arquivos), eventos, versões e a
  importação do Word (e o .docx); depois o contrato. Os avisos do sino do contrato saem
  (`ContractNotifier::forget`). **O documento de assinatura cancelado fica** em Assinaturas (trilha de
  auditoria); o vínculo some com o contrato. Fica uma linha no log (`Contrato cancelado excluído.`, com número,
  título e quem). Sem permissão nova.
- **Texto-base da qualificação editável** (`ContractQualification`): `content.qualification {intro, club}` e
  `parties[].text`, texto simples com campos `{nome}`, `{endereço}`, `{documento}`/`{cnpj}`/`{cpf}`,
  `{representante}`, `{cpf do representante}`, `{detalhes}`, `{inscrição estadual}`, `{presidente}` (acento e
  maiúscula não importam). `''` = o padrão (`INTRO`, `CLUB`, `PJ`, `PF_M`, `PF_F`, que reproduzem o texto de
  antes palavra por palavra); texto igual ao padrão é gravado como `''` (`ContractContent::qualificationText`).
  O termo ("CONTRATADA:") segue fixo na frente; `{nome}` sai em negrito; `{detalhes}`/`{inscrição estadual}`
  trazem a vírgula e somem vazios. Campo desconhecido sai escrito e vira aviso na Conferência
  (`partyProblems`). Entra no modelo do setor (`modelOnly`), no aditivo (`inheritedContent`) e na comparação de
  versões ("Texto da qualificação das partes alterado"). Editor: aba Partes, `qualBox()` com botões de campo e
  "Voltar ao texto padrão" (`C.qualification` = `ContractQualification::forEditor()`). O editor em passos
  (`?classico=1`) e o editor de modelos da Biblioteca não editam esses textos, mas os levam em campos ocultos
  (`partials/party` → `parties[k][text]`; `qualification[intro|club]` em `edit` e `model-edit`): salvar por eles
  mantém o texto (`test_editor_de_modelos_nao_apaga_o_texto_da_qualificacao`).
- **Considerandos na lateral**: "Considerandos" sempre na Navegação (mesmo sem nenhum) e aba própria nas
  ferramentas (`panelConsiderations`): caixa por considerando (`[data-cons-side]`, Enter não quebra, cola texto
  simples), ↑ ↓, Tirar, + Considerando; página e aba se acompanham.
- **Juntar itens**: clicar no número do item seleciona (`[data-num]`, `S.sel`; Shift = faixa; só uma cláusula);
  a barra `.ce-selbar` oferece "Juntar em 1.2" (`joinSelected`): o HTML de cada item vira parágrafos do
  primeiro (pulo de linha), itens vazios saem, o nível é o do primeiro, `[[ref:uid]]` dos que somem passa ao
  que ficou. Esc/Cancelar limpa; Ctrl+Z desfaz. Só no editor em tela cheia.
- **Salvar na biblioteca pelo editor** (`clauseToLibrary`, janela no lugar do `prompt()`): título, categoria
  (`datalist` com as categorias dos setores do usuário) e setor (os do usuário; marcado o do documento, se for
  dele) — `C.library` = `ContractEditorOptions::library()`. `POST contract-library.store` em JSON confere o
  título no setor (`ContractEditorOptions::titleKey`: sem acento, caixa e espaço sobrando) e, se já existe,
  devolve **409** `{duplicate: {id, title, category, by, at}}` sem gravar; a janela oferece "Substituir a da
  biblioteca" (`PUT contract-library.update`, que agora responde JSON) ou "Salvar como outra" (`as_new=1`). A
  tela da biblioteca (formulário) não confere. Remissão para fora da cláusula (`[[ref:uid]]` de item que não é
  dela, ou da própria cláusula) é avisada; marcado, vira o número de hoje em texto fixo. Erro 422/403/419 mostra
  a mensagem do servidor.
- **Modelo no editor em tela cheia** (`contract-library.models.edit` → `model-editor.blade.php`,
  `ContractLibraryController::modelEditorConfig`, `CT_EDITOR.mode = 'model'`; o editor em passos fica em
  `?classico=1`, e o formulário dele volta para lá). O JS (`MODEL`) esconde o que é só do contrato: dados de
  pessoa e busca nos Prestadores, preenchimento das variáveis, data fixa da vigência, nome/CPF/contato de quem
  assina, envio à Gerência, Word, Claude, observações e importação. **Sem salvar automático** (decisão de
  06/11): botão "Salvar modelo"/Ctrl+S faz `PUT models.update` em JSON (`{name, ...conteúdo}`; 422 mostra a
  mensagem), e o `beforeunload` avisa alteração não salva. A prévia é `models.preview`, que passou a devolver
  `frame` (`editorFrame`). As opções comuns aos dois editores (tipos de variável, CNPJs, diretores, papéis,
  texto-base) saíram do `ContractController::editorData` para `ContractEditorOptions::shared()`.
- **Substituir modelo** (`ContractController::saveModel` com `replace_id`, `ContractService::replaceModelFrom`):
  só modelo do setor do contrato (outro → 404); o conteúdo vem do contrato pela mesma régua do `modelOnly`, mas
  **quem assina e a vigência continuam os do modelo**; nome em branco mantém o do modelo. Modelo novo com nome
  igual (sem acento/caixa) a um do setor volta com aviso, sem criar. A tela do contrato recebe `sectorModels`.
- **Variável que não está no texto não trava nem avisa** (`ContractRenderer::variableProblems` só confere as
  que aparecem em considerandos e itens, pelo `variableUsage`). No editor: `missingVars()` conta só as usadas;
  cartão tracejado "Não usada no texto"; **Remover** em todo cartão (`removeVariable`: solta sai na hora; usada
  pergunta se fica o valor de hoje em texto fixo ou nada, e limpa o espaço só onde ela estava) e **Remover as
  não usadas** (`removeUnusedVariables`). Desfazer/refazer agora redesenha a aba aberta.
- **Calibri, espaçamento 1,5** no texto do contrato (`ContractRenderer::FONT`, `DOCX_LINE`): editor
  (`.ce-page`, 14,5 px ≈ 11 pt), prévia (`.ct-paper`), Word (`DocxWriter::package(font:, line: 360)`; os outros
  Word de Assinaturas continuam Arial) e PDF do documento de contrato (`signature/pdf/document.blade.php`,
  só quando `isContract()`, 12 px). O servidor não tem a Calibri: o PDF usa a **Carlito** (mesmas medidas, OFL,
  `resources/fonts/carlito` com o `OFL.txt`), registrada por `@font-face`; o dompdf guarda as medidas em
  `storage/fonts` (font_dir), que agora existe no repositório (`.gitignore` próprio). No navegador sem Calibri,
  a Carlito vem pelo `@font-face` do `app.css`. Os documentos de Assinaturas (que não são contrato) não mudam:
  os campos posicionados por coordenada dependem da diagramação deles.
- **Leitor na tela do contrato** (`contracts.show`, pedido do usuário: "melhore a visualização com base no
  editor"). `partials/reader.blade.php` troca a antiga `.ct-paper`: folha A4 (`.ct-sheet`, 794 px, margens e
  letra do `.ce-page`, faixa "papel timbrado") sobre a mesa cinza, com barra presa no alto da coluna (só na
  tela larga): **Sumário** (partes, considerandos, cláusulas com "nova"/"mudou", nº de observações abertas e o
  ponto da Conferência; fecho), **zoom** 60–200 % (CSS `zoom`, `localStorage lara.contrato.zoom`) e **Tela
  cheia** (Fullscreen API; recusada ou ausente, o leitor vai para o fim do `<body>` com `.is-full` e volta ao
  sair). Na folha, por cláusula (`partials/reader-clause`, encaixado no HTML da prévia por
  `preg_replace_callback` logo depois do `<h3>`; o texto do renderer não muda): observações em aberto
  (`partials/reader-note`, "Resolvida" só para quem tem `manage`), marca "nova/mudou desde a vN" (link para
  `#ct-diff`), itens mudados (`.ct-item.is-changed`), problemas da Conferência com `clause` (barra lateral
  `has-error`/`has-warning`) e, para quem `decide`, **+ Observação nesta cláusula**: `<details>` com
  `textarea form="ctDecide" name="comments[uid]"` — o campo pertence ao formulário da validação, que foi para o
  topo do painel da direita (com a recusa do presidente); o antigo "Observações por cláusula" do cartão virou
  um contador. Âncoras: `ContractRenderer::html` em modo prévia emite `<a id="ct-front|ct-cons|ct-end"
  class="ct-anchor">` (chave `anchor` dos blocos); o modo documento não. Todo link `#ct-…` da tela (sumário,
  observações, "ver" da Conferência — `partials/problems` com `links`) rola só a coluna do texto, não a janela.
  `<x-page wide>` para a folha caber ao lado do painel. Sem JavaScript, a folha e as observações continuam.

## Editor em tela cheia e novo contrato a partir de um Word (10/12/2026)

Pedido do usuário: um editor "como o Word, com as ferramentas do Lara" (protótipo avaliado num artefato) e criar
o contrato subindo **qualquer Word**, mesmo mal formatado, com um modo em que a própria pessoa aponta onde
começa e termina cada cláusula. Feito no `main`.

### Editor (`contracts.edit`)

- `ContractController::edit` abre `signature/contracts/editor.blade.php` (página própria, fora do `x-app-layout`,
  com `resources/css/contract-editor.css` e `resources/js/contract-editor.js` no Vite). O editor anterior, em
  passos (`edit.blade.php`), continua em **`?classico=1`**; o `update` devolve para ele quando o formulário
  manda `classico=1`. Remova o clássico só quando o usuário disser.
- O servidor manda tudo em `window.CT_EDITOR` (`ContractController::editorData`): conteúdo, revisão, a moldura
  (`ContractRenderer::editorFrame`: qualificação no alto, fecho e assinaturas, os textos fixos dos considerandos e
  o valor final de cada variável — `values[key] = {text, error}`, inclusive `original:key`), problemas, tokens,
  uso das variáveis, tipos e campos (`ContractVariables`), comuns, estabelecimentos, diretores, observações da
  Gerência, a importação (se houver) e as rotas.
- O navegador desenha a página a partir do estado — o MESMO formato do `ContractContent`. Cada item e cada
  considerando é um `contenteditable`; `[[chave]]` vira ficha `.vc` (nome + valor real) e `[[ref:uid]]` vira
  `.rc` (número atual); `serialize()` volta a HTML com os marcadores. A numeração (CLÁUSULA PRIMEIRA, 1.1,
  1.1.1) é recalculada no navegador pelas regras do renderer; a verdade continua no servidor.
- Salvar: o salvar automático de sempre (`contracts.autosave`, revisão + 409 de conflito, 2,5 s depois da
  última mudança). A prévia (`contracts.preview`, 1,5 s) devolve também `frame`; marcador `[[…]]` sem
  variável (`unknown`) vira variável sozinho. Enviar à Gerência e "Salvar e analisar" (Claude) usam o formulário
  normal (`contracts.update`) com o conteúdo inteiro em **`content_json`** (`contentInput` decodifica e corta
  nas chaves permitidas).
- Edição: Enter divide o item, Tab/Shift+Tab muda o nível, Backspace no começo recua/junta, Delete no fim junta,
  Ctrl+Z/Y com histórico próprio (fotos do estado; digitação contínua é um passo só), colar = texto puro (várias
  linhas viram itens). Sugestão de variável com 5 letras do nome (declaradas, prontas e comuns) ou `[[`.
  Arrastar na Navegação reordena. Classe CSS gerada pelo JS fica no `contract-editor.css` (o Tailwind não lê JS).

### Importação do Word

Peças em `app/Services/Signature/Contracts/Import/` (sem biblioteca nova: `ZipArchive` + DOM):

| Peça | O que faz |
|---|---|
| `DocxParagraphReader` | Lê `word/document.xml` + estilos + numeração: texto, HTML simples (negrito, itálico, sublinhado), o rótulo da numeração automática do Word, nível, estilo/título, centralizado, negrito/caixa-alta. Separa linhas com Shift+Enter que começam com marcador, junta número sozinho no parágrafo e frase quebrada com Enter. Tabela de layout vira parágrafos; tabela de dados fica uma tabela. Revisão: fica o texto aceito (`ins`), sai o `del`; texto oculto sai; avisa comentários, imagens e marcas de revisão. Até 3000 parágrafos. |
| `StructureDetector` | Acha o padrão das cláusulas (por prioridade: "CLÁUSULA …" escrito, estilo de título do Word, 1º nível da numeração automática, "1." digitado, romano, CAIXA-ALTA) e classifica cada parágrafo: título do contrato, abertura, considerando, título da cláusula, item, subitem, continuação, fecho, assinatura. Alínea, inciso, marcador, § e "Parágrafo único" são **continuação** do item de cima. Gera as dúvidas (número pulando, prefixo que não bate, parágrafo longo sem número). `fromSegments()` faz o mesmo a partir da marcação manual. |
| `ImportAiClassifier` | Só quando o detector não acha cláusula ou só acha CAIXA-ALTA: pede ao Claude (modelo da revisão de contratos) o papel de cada parágrafo — os primeiros 220 caracteres, com CPF, CNPJ e e-mail mascarados; até 500 parágrafos. O Claude **classifica, não reescreve**. Falhou ou respondeu pouco: segue sem ele. |
| `QualificationParser` | Da abertura: o CNPJ do clube → estabelecimento; a contratada (CNPJ válido ou CPF válido que não é do representante), nome, endereço, representante e CPF, e-mail, telefone e o termo ("doravante denominada …"). Do fecho: até 4 testemunhas (nome + CPF). |
| `ImportBuilder` | Monta o `content`: tira o número digitado (o Lara numera), junta continuações no item como `<p>`, converte "item 2.3"/"cláusula 4" em `[[ref:uid]]` (pelos números do Word), título em frase. O relatório: dúvidas (com o `uid` do item), notas, mapa parágrafo → item. |
| `ContractImporter` | Recebe o arquivo (só .docx; .doc antigo recebe a instrução de "Salvar como"), guarda o original no disco `signature.disk` em `contratos/importacoes/AAAA/MM/`, grava `signature_contract_imports` e cria o contrato por `ContractService::createFromImport` (mescla a contratada com o cadastro de Prestadores pelo documento). Uma importação vira um contrato só. |

Rotas (`ContractImportController`, prefixo `contratos/importar`): `contracts.import.store` (POST, envio),
`.show` (a marcação), `.preview` (POST JSON, sem gravar), `.build` (POST, cria pela marcação) e `.original`
(baixa o .docx). Só quem enviou mexe na importação; o original também abre para quem pode ver o contrato.
Nenhuma permissão nova: usa a de criar contrato (`assinatura.contratos`).

A marcação (`import.blade.php`): os parágrafos à esquerda; selecionar (clique, Shift+clique, arrastar) e
marcar Abertura / Considerandos / Cláusula / Fecho (atalhos A, K, C, F, Delete); "Nova cláusula começa aqui"
divide; "Usar a sugestão do Lara" parte do detector. A prévia à direita chama `.preview` a cada mudança.

No editor, a aba **Importação** mostra as dúvidas (com "Ir" e "conferido", guardado no `localStorage` do
navegador), as notas, o Word original parágrafo a parágrafo (clique → onde foi parar) e o download do original.

Decisões (10/12/2026): alínea/inciso/§/Parágrafo único ficam como texto dentro do item; o original fica
guardado; .doc antigo não entra (sem LibreOffice no servidor); variáveis não são criadas na importação; a
abertura e o fecho do Word não entram no texto (o Lara escreve os dele com os dados de Partes).

## Módulo próprio (04/11/2026)

Pedido do gerente: separar Contratos de Assinaturas, que seguem partilhando configuração. Decisões do usuário:

| Tema | Decisão |
|---|---|
| Menu | Grupo **Contratos** (ícone de documento, `glyph` `doc`) com três abas: **Contratos**, **Assinaturas** e **Biblioteca**. O item saiu de Assinaturas. |
| Assinatura | Os documentos produzidos pelos contratos têm aba própria de assinatura **dentro de Contratos**, com **o mesmo processo** de Assinaturas (mesmas telas e controllers, rotas novas). |
| Biblioteca | Permissão **separada** já (`contratos.biblioteca`) para cadastrar, editar e excluir. |
| Configuração | Papel timbrado, Diretoria (presidente), CNPJs e o tablet do balcão seguem os de Assinaturas. |

Como foi feito (o "motor" não mudou: classes `Signature\Contract*`, tabelas `signature_contract*`, config
`signature.contracts.*` e `SIGNATURE_CONTRACT_*` ficam onde estavam):

- **URLs e rotas:** `/contratos` (`contracts.*`), `/contratos/biblioteca` (`contract-library.*`),
  `/contratos/assinaturas` (`contract-signatures.*`). Os antigos `signature-contracts.*` e
  `signature-contract-library.*` foram renomeados. `/assinatura/contratos/{caminho?}` (GET) redireciona com 301
  para `/contratos/{caminho}`, com a query (rota `contracts.legacy`): há e-mails com o link antigo.
- **Aba Assinaturas:** as rotas de UM documento foram para uma closure (`$rotasDoDocumento` em `routes/web.php`)
  registrada duas vezes — em `signature-documents.*` e em `contract-signatures.*` (esta com o middleware
  `EnsureContractDocument`: documento que não veio de contrato dá 404). A lista é
  `DocumentController::contractIndex` (mesma view `signature.documents.index` com `$contractsTab`: só
  documentos de contrato do setor — `SignatureContract::visibleTo` —, sem "Novo documento" nem filtro de modelo).
  As views de documento e os redirecionamentos dos controllers (Document, Attachment, Govbr, RemoteLink, Review)
  pedem a rota por `App\Support\DocumentRoutes::route('show', …)`: dentro da aba de Contratos o prefixo é
  `contract-signatures.`, fora dela (Assinaturas, e-mail) é `signature-documents.`. Rotas que só existem em
  Assinaturas (novo documento, PDF pronto, busca de sócios) seguem fixas. A tela do contrato liga o documento
  pela aba de Contratos.
- **Permissões** (catálogo, grupo **Contratos** na tela Setores; o seed cria no deploy, sem setor):
  `assinatura.contratos` (a CHAVE ficou a mesma para não perder os setores configurados; rótulo "Redigir os
  contratos do próprio setor"), `contratos.biblioteca` (nova) e `contratos.assinatura` (nova). Habilidade
  composta `acessar-biblioteca-contratos` (= redigir OU biblioteca) para o menu. `contratos.assinatura`
  também abre o guia ilustrado de Assinaturas (`acessar-guia-assinatura`).
- **`SignatureDocumentPolicy`:** quem tem `contratos.assinatura` e é do setor do contrato (ou da Gerência)
  conduz a assinatura do documento do contrato como o atendente de Assinaturas (`view`, `update`, `release`,
  `checkGovbr`, `attach`, `checkAnswers`, `cancel`, `hide`, `download`), sem precisar de
  `assinatura.documentos`. Não é o `view` do contrato (aquele exige também `assinatura.contratos`).
  Evidências e revisão interna seguem nas permissões de Assinaturas. `viewContractSignatures` abre a lista
  (`contratos.assinatura` ou `assinatura.documentos`).
- **Biblioteca:** `SignatureContractPolicy::viewLibrary` (redigir, biblioteca ou Gerência) e `manageLibrary`
  (`contratos.biblioteca`): `ContractLibraryController::store/update/destroy/destroyModel` e
  `ContractController::saveModel`. "Salvar na biblioteca" (editor), "Salvar como modelo do setor" (tela do
  contrato) e o formulário/Remover da tela da biblioteca só aparecem com ela. Usar a biblioteca no editor
  (`contracts.library`) continua de quem redige.
- **Atenção no deploy:** quem hoje redige perde o cadastro na biblioteca até alguém dar
  `contratos.biblioteca` ao setor; e a aba Assinaturas só aparece para quem receber `contratos.assinatura`.
  Quem tem `assinatura.documentos` continua assinando os contratos por Assinaturas → Documentos.
- Testes: `SignatureContractTest::test_aba_assinaturas_*`, `test_endereco_antigo_de_contratos_redireciona`,
  `test_biblioteca_so_consulta_sem_a_permissao_da_biblioteca`.

## Decisões do usuário (27/10/2026)

| Tema | Decisão |
|---|---|
| Quem redige | Qualquer usuário com `assinatura.contratos`, no **próprio setor**. Cada setor só vê os seus contratos. |
| Quem valida | **Só a Gerência** (qualquer membro do setor Gerência), numa etapa só. Pode ajustar o texto direto ou só devolver. **Pode validar o que ela mesma redigiu.** |
| Aviso | E-mail "contrato para validar" só ao **coordenador** da Gerência; devolução e aprovação, a quem redigiu. |
| Número | Gerado pelo Lara, **uma sequência só para todos os setores**: `CT-e - X/AA`. |
| Contratante | Só os dois CNPJs do clube (sede 0001-16 e PET 0005-40); representante **sempre o presidente**. |
| Contratada | Digitada (**sem Questor**) e guardada no Lara para reaproveitar. |
| Signatários | Fornecedor, diretoria e testemunhas, declarados por quem redige ou pela Gerência. |
| Data | A do fecho é a **data automática da assinatura**. |
| Visto | Rubrica em **todas as páginas**. |
| Anexos | Fazem parte do documento: entram no PDF depois do texto, com ou sem visto de página (16/12/2026). |
| Aprovado | Gerava o documento **em rascunho, sem congelar**. Desde 11/12/2026: **congela e envia** — o Clube na aprovação, a contratada depois do presidente (ver o topo). |
| Biblioteca e modelos | Cláusulas e modelos completos, **por setor**; qualquer usuário do módulo cria (desde 04/11/2026, cadastrar pede `contratos.biblioteca`). |
| Aditivo | Nasce do contrato original, herdando partes e variáveis. |
| Word | Só a plataforma para redigir (sem importar Word), mas **exporta Word** (para o fornecedor revisar). |
| Tablet | A Gerência valida também no **tablet do balcão**, com matrícula + PIN (desde 11/12/2026, **só a matrícula**); lá lê, comenta e decide (e, desde 04/11/2026, pede a revisão do Claude e edita o texto). |

Decisões tomadas na implementação (não perguntadas — revisar se o usuário discordar):

- O número sai **na aprovação**, não na criação: a sequência não fica com buracos de contrato desistido.
  Ano com 2 dígitos (`CT-e - 12/26`), como os contratos atuais. O aditivo repete o número do contrato com
  `A1`, `A2`… (como o "CT-09-22 A1" do exemplo).
- Prefixo **CT-e** desde 11/12/2026 (antes **CTL**). Os números já dados não mudam — o PDF assinado traz o
  número antigo —; a sequência (`number_year`/`number_seq`) segue a mesma, sem recomeçar. A busca acha os
  dois (`legacy_number_prefixes` em `config/signature.php`). O servidor que tiver
  `SIGNATURE_CONTRACT_NUMBER_PREFIX=CTL` no `.env` precisa trocar para `CT-e` e rodar `php artisan config:cache`.
- O **presidente** é o titular vigente da área da diretoria chamada `SIGNATURE_CONTRACT_PRESIDENT_AREA`
  (padrão "Presidência") em Assinaturas → Diretoria. Sem titular, o contrato não vai à Gerência.
- O **cadastro de contratadas** é do Lara inteiro (não por setor): é o mesmo fornecedor para todos.
- A Gerência enxerga a biblioteca e os modelos de todos os setores, como enxerga os contratos.

## Fluxo

**Criação em passos (04/11/2026, pedido do usuário):** "Crio o contrato, digo o contratado, depois vou para as
cláusulas, variáveis e afins". `contracts.create` usa o mesmo `signature.documents.partials.steps` do documento
comum: **1. Contrato** (setor, modelo, título) e **2. Contratado** (`party[kind|name|document|address|details|
rep_name|rep_cpf|email|phone|gender]`, com a busca de `contracts.parties`). O `store` exige o contratado (CNPJ/CPF
conferidos por `SignatureFieldTypes`; representante e CPF dele só na empresa — `exclude_if` na pessoa física) e
`ContractService::create(..., $party)` o põe como a primeira contratada **mantendo o termo do modelo**
(`withMainParty`), preenche o signatário `contratada` vago (empresa: representante; pessoa física: a própria) e grava
no cadastro (`rememberParties`). Redireciona para `contracts.edit?passo=1`. O editor também é em passos **livres**
(`data-steps-free`): Contratado (dados gerais + partes), Variáveis, Cláusulas (considerandos + cláusulas) e Quem
assina. O partial de passos ganhou `data-step-start` (passo inicial) e `input[data-step-current]` (o `update`
redireciona com `passo`, e a tela volta no mesmo), e dispara `step:shown` no passo aberto (o editor remede as caixas
`data-autogrow`, que medem zero escondidas). Aditivo continua nascendo do original, sem o passo.

```
rascunho ─enviar→ em validação ─devolver→ devolvido ─enviar→ em validação …
                               └aprovar→ aprovado (número + documento CONGELADO e link ao Clube; desde 11/12/2026)
aprovado ─presidente assina→ link à contratada e ao fiador
aprovado ─presidente ou contratada recusa a assinatura→ devolvido (documento encerrado; aprovado de novo, documento novo)
aprovado ─reabrir→ rascunho   (só com o documento cancelado ou em rascunho — ele já nasce congelado desde 11/12/2026)
qualquer situação até a assinatura terminar ─cancelar (motivo)→ cancelado (em assinatura: o documento é cancelado junto)
qualquer contrato ─arquivar (motivo)→ só sai das abas (archived_at) ─desarquivar→ volta
assinado ─criar aditivo (ou Novo contrato → Aditivo)→ novo contrato (kind = addendum) em rascunho
rascunho/devolvido/em validação ─marcar como aditivo de um assinado→ aditivo (só completa) ─desmarcar→ contrato
```

- **Enviar** (`ContractService::submit`): trava se `ContractRenderer::problems()` tem `error`; congela a
  versão (`signature_contract_versions`, retrato de `content`) e avisa o coordenador.
- **Devolver** (`returnToAuthor`): pede ao menos uma observação (geral ou de cláusula, por `uid`).
  Observação de cláusula que não existe vira geral. Quem redige vê cada observação na cláusula do editor
  e marca "Resolvida".
- **Ajuste da Gerência**: em validação, a Gerência pode editar (`policy update`). Na decisão, se o
  conteúdo difere da versão enviada, nasce uma versão `by_reviewer` e a anterior fica `superseded`.
- **Aprovar** (`approve`): confere os problemas de novo, dá o número (com `lockForUpdate`), grava a versão
  aprovada e, **depois do commit**, gera o documento (`generateDocument`). Falha na geração não desfaz a
  aprovação: a tela oferece "Gerar documento de assinatura" de novo. O mesmo botão aparece se o
  documento for cancelado no módulo de assinatura.
- **Cancelar** (`cancel`, 05/11/2026, decisões do usuário): até a assinatura terminar —
  `SignatureContract::canBeCanceled()` (não cancelado; aprovado só com o documento em rascunho, colhendo
  assinaturas, recusado ou cancelado). Em rascunho/colhendo, cancela o documento junto
  (`SignatureDocumentService::cancel`, pendentes caem). Assinado/finalizado não cancela (aditivo). Motivo
  obrigatório: evento `canceled` (`motivo`, `documento_cancelado`) e e-mail a quem redigiu
  (`SignatureContractCanceledMail`). Policy `cancel` = `canBeCanceled` + `manage` (setor e Gerência).
- **Arquivar** (`archive`/`unarchive`, 05/11/2026): só tira das abas — `archived_at`/`archived_by_name`
  (migration `2026_11_05_110000`), qualquer situação, nada mais muda (aditivos, documento e situação seguem).
  Motivo obrigatório (evento `archived`; `unarchived` sem motivo). Lista: `scopeArchived(false)` em
  Todos/Para validar/Em assinatura e nos contadores; aba `?aba=arquivados` com `scopeArchived()`. Policy
  `archive` = `manage`. Rotas `contracts.archive`, `contracts.unarchive`. Cartão "Cancelar ou arquivar" na
  tela do contrato (substituiu o link "Cancelar o contrato").
- **Cancelados fora da aba Todos** (11/12/2026): sem `status` escolhido, `ContractController::index` tira
  `STATUS_CANCELED` da aba Todos (a opção vazia do filtro vira "Todas, menos cancelados"); escolher
  "Cancelado" na situação mostra só eles. Arquivados, Para validar, Em assinatura, Vencendo e os contadores
  não mudam. Teste: `test_aba_todos_esconde_cancelados_ate_escolher_a_situacao`.
- **Vigência** (05/11/2026, decisões do usuário): `content.validity` = `{months, until}`
  (`ContractContent::validity`; meses a partir da assinatura, ou data fixa que vale no lugar). Campo em
  Dados gerais do editor (`contentInput` aceita `validity`). Quando o documento vai para **assinado**,
  `SignatureStateMachine::documentTo` chama (depois do commit, `DB::afterCommit`)
  `ContractService::documentSigned`: grava `signed_at`, `expires_on` (`SignatureContract::expiryFrom`:
  `addMonthsNoOverflow`) e o evento `signed`. Contrato já assinado (os antigos, correção):
  `setValidity` (rota `contracts.validity`, policy `manage`, cartão Vigência) — só a vigência muda,
  término recalculado pela assinatura, avisos zerados (evento `validity_changed`). Migration
  `2026_11_05_120000` (`signed_at`, `expires_on`, `expiry_alerts`).
- **Aviso de término**: comando `contratos:avisar-vencimento` (diário, 08:00, `routes/console.php`) →
  `sendExpiryAlerts`: aprovados não arquivados com término entre hoje e +60 dias; marcos
  `SignatureContract::EXPIRY_ALERT_DAYS` = 60, 30, 15, cada um uma vez (`expiry_alerts`); passou de vários
  de uma vez = um aviso só. Para quem redigiu e o setor (`TO_AUTHOR`, `TO_SECTOR`). Sem e-mail. Lista:
  aba `?aba=vencendo` (`scopeExpiring`: término até +60 dias ou vencido, sem cancelados), "Vigente até"
  na coluna Situação; tela: cartão Vigência com "Vence em N dias"/"Vencido" (`expiryState`).
- **Notificações no navegador** (05/11/2026): `ContractNotifier` → `App\Notifications\ContractMovement`
  (canal `database`, `type` = `contract_<tipo>`, `url` = tela do contrato) — o mesmo caminho dos avisos: o
  sino e o poll do layout (`notifications.unread-json`) que mostra a notificação do navegador. Gerência =
  TODOS os membros do setor Gerência (o e-mail continua só para o coordenador). Tipos: `submitted`
  (Gerência), `returned`/`approved`/`adjusted` (quem redigiu; `adjusted` = salvar em validação, um só
  enquanto não lido), `refused`/`signed`/`canceled` (quem redigiu + Gerência), `expiring` (quem redigiu +
  setor). Quem fez não recebe. Falha só vai ao log. O notificador consulta `users` (mysql): os testes
  trocam por um espião (`CreatesSignatureSchema`).
- **O que mudou**: a tela compara a cópia atual com a última versão **devolvida** (`ContractDiff`):
  cláusulas e itens casados por `uid` (mover não é apagar+criar), diferença palavra a palavra, mais
  partes, variáveis, considerandos e signatários.

## Cabeçalho fixo e aditivos (05/11/2026)

Decisões do usuário entre parênteses.

### Cabeçalho
- `ContractRenderer::headingText`: **"CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: CLUBE DOS FUNCIONÁRIOS
  DA CSN E <PRESTADOR>."** — texto fixo para todo contrato (o título digitado virou só o nome interno: listas,
  busca, título do documento de assinatura). Várias contratadas: "A E B"; fiador fora.
- Aditivo: **"1º TERMO ADITIVO AO CONTRATO CT-e - 12/26 DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: …"**. A ordem
  é a prevista (próximo `addendum_seq`) até a aprovação, quando fica a definitiva.
- O número continua logo abaixo do cabeçalho.
- **Sem o título "CT-e — título — contratada" no documento final**: `signature/pdf/document.blade.php` não imprime
  o `<h1>` nem o título do cabeçalho de texto quando o documento é de contrato (`isContract()`); no Word, o
  cabeçalho de texto (sem papel timbrado) fica só com o nome do Clube (`SignatureLayoutDocx::pages` com título
  vazio). Listas, tablet e e-mails seguem com o título do documento.

### Bloco de assinaturas
- Nome em **maiúsculas** e, embaixo, só o **cargo** — sem o papel (CONTRATANTE, CONTRATADA, Testemunha). Decisão
  do usuário (05/11/2026).
- Cargo: diretor = a área da relação em Assinaturas → Diretoria (no PDF, `SignatureSigner::directorLabel(false)`;
  na prévia e no Word, o nome da área) — **sem "titular"/"substituto"/"suplente"** em lugar nenhum do documento
  (05/11/2026); demais = o "Cargo / qualidade" digitado (`caption`). O editor gravava o nome do diretor como
  "Fulano (Titular)" (o texto da opção tinha quebra de linha e o regex não limpava): corrigido no JS, e
  `ContractContent::directorName` limpa no `normalize` e no `documentSigners` (contratos já gravados).
  `ContractRenderer::documentSigners` devolve `cargo`; o PDF usa `SignatureDocumentRenderer::contractCaptions`
  (só documento de contrato; o documento comum segue com a parte do modelo) na área de assinatura
  (`pdf/signature-area`, `$contractCaptions`) e na caixa do visto ("Visto — NOME").
- **Duas colunas** (05/11/2026): partes e, depois de "Testemunhas:", as testemunhas, de duas em duas. No PDF,
  os marcadores vizinhos já viram `table.sig-grid` (`SignatureDocumentRenderer::placeSignatures`); na prévia,
  `.ct-sigs` com `repeat(2, …)`; no Word, `ContractDocxExporter::signatureGrid` → `DocxWriter::table($linhas,
  layout: true)` (sem borda, `w:cantSplit` em cada linha).
- **Linha, nome e cargo na mesma folha** (05/11/2026): no Word, a linha da tabela não se parte (`cantSplit`) e a
  linha "____" e o nome saem com "manter com o próximo" (`DocxWriter::paragraph` opção `keepNext` →
  `<w:keepNext/><w:keepLines/>`), e "Testemunhas:" também; no PDF a linha é a borda do próprio bloco do nome
  (`.sig-block`/`sig-grid`, `page-break-inside: avoid`); na prévia impressa, `.ct-sig` com `break-inside: avoid`.
- O `party_label` do signatário continua "CONTRATADA — Empresa…" nas telas de Assinaturas (é o que o atendente
  lê); só o papel impresso no documento mudou.

### Aditivos
- **Só de contrato já assinado** (`SignatureContract::isSigned()`: aprovado com documento assinado ou
  finalizado; `scopeSignedMain`). Policy `addendum` exige isso.
- **Dois caminhos** (decisão do usuário): o botão **Criar aditivo** na tela do contrato (vincula sozinho) e a
  opção **Aditivo de contrato assinado** no Novo contrato (`store` com `kind=addendum` + `parent_id`,
  `storeAddendum`; lista `addendumTargets`: principais assinados que o usuário vê). Nasce no setor do original e
  abre no passo Cláusulas.
- **Base** = o último aditivo assinado do contrato principal ou, sem ele, o principal
  (`ContractService::addendumBase`). Aditivo de aditivo é aditivo do principal (número "CT-e - 12/26 A2").
- **Herda** (`inheritedContent`): partes (contratada e fiadores), CNPJ do clube, termo do clube e variáveis;
  dos signatários, **só quem assina pela contratada** — o presidente entra sozinho; fiador que assina e
  testemunhas, quem redige escolhe de novo.
- **`[[original:chave]]`**: a variável da base no texto (ex.: "o valor de [[original:valor_global]] passa a
  [[valor_global]]"). Aparece em "Inserir variável" como "Do contrato CT-e - …: Valor global". Fora de aditivo,
  variável que a base não tem ou sem preenchimento = erro na Conferência.
- **Retrato do original no conteúdo**: `content.addendum` = `{parent_id, parent_number, ordinal, base_number,
  variables}` (`ContractContent::addendum`), refeito a cada gravação por `ContractService::withAddendumContext`
  (no `save`, na prévia, na criação, ao vincular e no número da aprovação). O formulário não manda; `null` = não
  é aditivo. `kind`/`parent_id` do model seguem sendo a fonte.
- **Marcar/desmarcar como aditivo** (decisão do usuário: "desde que ainda não assinado"; ficou: antes da
  aprovação — aprovado, o contrato já tem número próprio): `SignatureContract::canChangeKind()` (sem número e em
  rascunho/devolvido/em validação) + policy `changeKind` (= `update`). Rotas `contracts.link-addendum` e
  `contracts.unlink-addendum`, na tela do contrato (cartão "Contrato e aditivos"). **Marcar só completa**
  (`completeFrom`, decisão do usuário): entram as partes que faltam (pelo documento; parte em branco sai), as
  variáveis que faltam (pela chave) e quem assina pela contratada se ninguém foi indicado; o que já estava fica.
  Desmarcar mantém o que veio; `[[original:…]]` vira problema. Eventos `linked_addendum`/`unlinked_addendum`.
- Número: o do original + A1, A2… (na aprovação, como antes).
- O modelo-base "aditivo de contrato feito fora do Lara" continua sendo um contrato comum (cabeçalho fixo de
  contrato): aditivo vinculado só existe para contrato assinado no Lara.

## Revisões da apresentação (05/11/2026)

Pedidos do usuário depois de apresentar o módulo. Decisões dele entre parênteses.

### Variáveis
- "Valor" virou **Preenchimento** no editor (os usuários liam "valor" como dinheiro). O tipo "Valor em reais"
  continua (é dinheiro mesmo). Mensagens da Conferência: "não foi preenchida" / "sem preenchimento".
- **Variável comum**: `ContractVariables::COMMON` (rótulo + tipo), escolhida no select do passo Variáveis.
- **Tipo pelo nome**: `ContractVariables::GUESS` (regex por tipo, sobre o nome sem acento e em minúsculas;
  a primeira que casa vale) e `guessType()`. As mesmas expressões vão para o editor (`CT.guess`), que só palpita
  enquanto o select não foi mexido (`data-touched`; variável já salva nasce "mexida").
- **Marcador vira variável**: `ContractRenderer::variableUsage()` devolve `usage` (chave → "Cláusula 3",
  "Considerando II") e `unknown` (`[[marcador]]` que não é variável nem dado pronto, com chave, rótulo e tipo
  do palpite). A rota `preview` manda os dois e as `variables` (chaves na ordem); o editor cria a linha
  (`data-auto`) e, se ninguém preencheu e o texto deixou de usar, tira de novo.
- **Chave estável**: a linha nova recebe a chave do servidor (prévia ou salvar automático) quando o nome para de
  mudar (`guardaChaves`, pula a linha com foco) — renomear depois não quebra o `[[marcador]]`.
- "Usada em …" / "Ainda não usada no texto" em cada variável e o quadro **Falta preencher**.
- **Um campo só à vista (decisão do usuário, 09/11/2026)**: as pessoas escreviam o preenchimento no nome. A linha
  (`partials/variable.blade.php`, fora do modelo) mostra o nome como rótulo (`data-var-title`) e o campo do
  preenchimento; nome, tipo e Remover ficam num `<details data-var-settings>` ("Nome e tipo da variável"),
  aberto só na variável nova sem nome. O botão "+ Variável" põe o foco no nome; "Variável comum" e o
  `[[marcador]]` criam a linha já recolhida.
- **Campo pelo tipo**: `ContractVariables::INPUTS` (type do `<input>`, `inputmode`, exemplo, prefixo `R$`, sufixo `%`,
  dica de como sai) vai para a tela e para o editor (`CT.inputs`); `aplicaTipo()` troca o campo quando o tipo muda
  (à mão ou pelo palpite do nome). Data usa `<input type="date">`: a tela recebe `inputValue()` (28/09/2026 →
  2026-09-28) e `ContractContent::normalize` guarda com `storedValue()` (2026-09-28 → 28/09/2026), o formato de
  sempre (histórico e "o que mudou"). Quem confere o preenchimento continua sendo `ContractVariables::format()`.
  Na edição do modelo nada disso aparece: o modelo não tem preenchimento, e o nome segue à vista.

### Salvar automático (formulário inteiro; também no tablet da Gerência)
- `signature_contracts.content_revision` (sobe a cada gravação do texto), `content_saved_by_name`,
  `content_saved_at` — migration `2026_11_05_100000`.
- `ContractService::save(..., ?int $expectedRevision, bool $force)`: lê a linha com `lockForUpdate`; revisão
  diferente → `ContractConflictException` (quem e quando). Situação mudou (ex.: enviado) → `ContractException`.
- Rota `PUT contracts.autosave` (`/contratos/{id}/automatico`, JSON): 200 com `revision`, `saved_at`,
  `variables`; 409 com `conflict` (alguém salvou antes) ou `reload` (não dá mais para editar). O formulário
  normal leva `revision` (input `data-revision`) e confere também.
- Editor: 3 s depois da última alteração; "Salvando…", "Salvo automaticamente às HH:MM". No conflito para de
  salvar e mostra o aviso com **Recarregar** e **Gravar o meu texto por cima** (`force`) — decisão do usuário:
  avisar "alguém salvou antes de você". Um envio do formulário com salvar em andamento espera ele terminar
  (senão a própria pessoa causaria o conflito).
- Tablet (`quiosque.gerencia.update`): aceita `revision`/`force`/`auto`; `editable()` manda `revision`; a folha
  salva sozinha 3 s depois e ao fechar; conflito mostra **Gravar o meu texto por cima**.

### Telas
- **Duas colunas rolando cada uma por si** (todas as telas de duas colunas, decisão do usuário):
  classes `split-lg`/`split-xl` (na grade) e `split-pane` (em cada coluna), em `resources/css/app.css`
  (`--split-top` = altura do cabeçalho). Aplicadas no editor, na tela do contrato, na biblioteca, na tela do
  documento de assinatura e na do modelo de Assinaturas.
- **Editor (em passos, hoje em `?classico=1`): abas ao lado** — Prévia (primeira), Conferência (contador de problemas) e Claude. Volta na
  Conferência quando o envio é recusado e no Claude quando a URL tem `#revisao-ia`.
- **Prévia acompanha a cláusula**: focar ou digitar numa cláusula rola a coluna até `[data-clause=uid]` e marca
  (`.ct-active`, destaque `.ct-flash` ao trocar de cláusula); depois de cada prévia, rola de novo.
- **Revisão do Claude colapsável** (`partials/ai-review`, `<details data-ai-result>`): fechada mostra quantos
  apontamentos, o risco jurídico e se o texto mudou. `$aberto` abre de saída (editor); `#revisao-ia` abre.

### Prestadores (Contratos → Prestadores)
- `ContractProviderController`, rotas `contract-providers.*` (`/contratos/prestadores`), views em
  `signature/contracts/providers/`. Mesma tabela `signature_contract_parties`, com `active` e `created_by_name`.
- Quem cuida: quem acessa Contratos (`SignatureContractPolicy::manageProviders` = `assinatura.contratos` ou
  Gerência) — sem permissão nova (decisão do usuário). No menu: `P::ASSINATURA_CONTRATOS`.
- Não se exclui, só se inativa (decisão do usuário). Inativo some de `contracts.parties`; salvar contrato não
  reativa (`rememberParties` usa `firstOrNew` e não toca `active`). Documento único (só caracteres).
- A edição lista os contratos que o usam (`parties_search` LIKE documento), filtrados por `can('view')`.

### Recusa na assinatura → volta para revisão
- Só **presidente** e **contratada** devolvem (decisão do usuário): `ContractService::refusalRole()` casa o
  `party` do signatário com `ContractRenderer::documentSigners()` (presidente = `president`; ou diretor da área
  `SIGNATURE_CONTRACT_PRESIDENT_AREA`).
- Tablet e link remoto: `SignatureCaptureService::refuse` chama `ContractService::signatureRefused()` depois do
  commit (falha só vai ao log). Presidente/contratada: o contrato vira **devolvido**, `signature_document_id`
  e a aprovação são limpos, o motivo vira observação geral ("Recusado na assinatura por …"), evento
  `signature_refused`, e-mail `SignatureContractRefusedMail` a quem redigiu. Número fica. Aprovado de novo, gera
  documento **novo** (assinaturas do zero — decisão do usuário). Testemunha/fiador: só o evento; o contrato
  segue aprovado e "Gerar documento de assinatura" e "Reabrir" passam a aceitar documento **recusado**.
- Pela tela do Lara (decisão do usuário: "nos dois"): `contracts.refuse-signature` (motivo obrigatório),
  `SignatureContractPolicy::refuseSignature` = presidente (titular da Presidência) com assinatura pendente
  (`presidentSignerFor`). Documento congelado: signatário e documento → recusado pelo `SignatureStateMachine`
  (ator usuário). Rascunho: o documento é cancelado.
- O presidente **vê** a lista e o contrato que aguardam a assinatura dele (`viewAny`/`view`), sem gerir
  (`manage` deixou de ser igual a `view`). O menu continua só com a permissão do catálogo; sem ela, ele entra
  por `/contratos`. O e-mail do diretor (`signature-director-pending`) explica como recusar quando o documento é
  de contrato (sem link, de propósito).

### Andamento da assinatura dentro de Contratos
- Aba **Em assinatura** (`SignatureContract::scopeInSigning`: aprovado com documento em rascunho, aguardando ou
  assinado) para todos, e coluna **Assinatura** na lista; cartão **Assinatura** na tela do contrato.
  `SignatureContract::signingProgress()` (assinaram/total, quem falta, quem recusou) e o partial
  `partials/signing-progress` (`compact` na lista).

## Visto da Gerência na aprovação (04/11/2026)

> Desde 11/12/2026 o visto **não se desenha**: é o PNG que cada gerente envia em **Meu visto** (ver o topo).
> O que segue sobre o quadro de desenho e `store()` é histórico; o caminho no documento e no PDF é o mesmo.

Pedido do usuário: o gerente põe um visto por página do documento ao aprovar o contrato.

- **Obrigatório para aprovar**, no computador (quadro "Seu visto" no formulário da validação, com o mouse) e no
  tablet (folha "Aprovar", com o dedo). Devolver não pede. Quadro: `partials/initials-pad.blade.php`
  (`window.laraInitialsPad`, estilos próprios porque o tablet não usa Tailwind), que manda `initials` (PNG em data
  URL) e `initials_strokes` (traços; JSON no formulário, array no tablet).
- **Validação e gravação:** `ContractApprovalInitials::store` — a régua do visto do tablet de assinatura
  (`signature.evidence.min_initials_points`, PNG, `max_signature_kb`, recorte `PngTrimmer`); arquivo em
  `signature/contracts/{id}/visto-aprovacao-{uuid}.png` no disco do módulo. Falhou a aprovação, `discard()`.
  A recusa é `ContractException` ("Faça o seu visto no quadro antes de aprovar…"). A obrigação está nos dois
  controllers (`ContractController::decide`, `ContractKioskController::decide`); `ContractService::approve`
  aceita o caminho como opcional (`$initialsPath`) para servir a testes e comandos.
- **Onde fica:** `signature_contract_versions.approval_initials_path` (a versão aprovada) e, copiado pelo
  `ContractDocumentGenerator` (também no "Gerar documento de assinatura" depois), `signature_documents.
  approval_initials_path` + `approval_initials_label` (o nome de quem aprovou). Migration
  `2026_11_04_110000_add_approval_initials_to_contracts_and_documents` (idempotente). O evento `approved` leva
  `visto: true|false`.
- **No PDF:** `SignatureDocumentRenderer::stampInitials` desenha a caixa da Gerência PRIMEIRO (à esquerda) na
  faixa do visto, em todas as páginas do documento (não no manifesto), JÁ PREENCHIDA no original e no final
  — a aprovação vem antes do documento. Rótulo em duas linhas: "Visto — Gerência" e o nome. A faixa existe se
  `requiresInitials()` OU houver o visto da Gerência (`geometry()`): com o visto dos signatários dispensado pelo
  gov.br, a faixa fica só com a caixa da Gerência (o original refeito na preparação já sai assim, e a assinatura
  do gov.br cobre o arquivo com ela). O manifesto ganha o quadro "Visto da validação do contrato".
- Contratos aprovados antes de 04/11/2026 não têm visto: o documento sai como antes.
- Ajuste junto (o visto da Gerência deixava a faixa mais cheia): o rótulo da caixa de cada signatário passou de
  22 para 18 caracteres, porque invadia o da caixa ao lado.
- Testes: `SignatureContractTest::test_aprovar_exige_o_visto_da_gerencia`,
  `test_visto_da_gerencia_vai_para_o_documento_em_todas_as_paginas`;
  `SignatureContractKioskTest::test_aprovar_pelo_tablet_exige_o_visto`. Visto de teste:
  `CreatesContractSchema::vistoDeTeste()`.

## Validação no tablet do balcão (Gerência)

> Desde 11/12/2026 a entrada é **só a matrícula** e o visto é o PNG de **Meu visto** (ver o topo).

Decisão do usuário (27/10/2026): a Gerência também valida pelo **tablet de assinatura do balcão**, numa
versão mobile, entrando com **matrícula + PIN** (como a Assinatura da Diretoria). No tablet se **lê,
comenta e decide**. Desde 04/11/2026 (pedido do usuário), também se **pede a revisão pelo Claude** e se
**edita o texto** (abaixo).

- **Entrada:** botão "Validação de contratos (Gerência)" na tela de espera do quiosque (só no balcão, não no
  Termo de Menores) → página própria `/assinatura/kiosk/gerencia` (`resources/views/quiosque/gerencia.blade.php`; desde 11/11/2026 CSS em `resources/css/quiosque-gerencia.css` e JS em `resources/js/quiosque-gerencia.js`, pelo Vite, com os dados do servidor em `window.GERENCIA`),
  fora da tela de assinatura.
- **Sessão:** `ContractKioskService` — cookie `lara_management` (httpOnly, SameSite=Strict, caminho do
  quiosque), só o hash no cache, `SIGNATURE_CONTRACT_KIOSK_SESSION_MINUTES` (padrão 20) renovados a cada uso;
  limite de tentativas por MATRÍCULA (`signature.directors.max_login_attempts`, 15 min). A cada chamada o
  servidor confere de novo: usuário ativo e do setor Gerência (`isManagementMember`). Parada sem toque por
  2× `SIGNATURE_DIRECTOR_IDLE_SECONDS`, a página encerra a entrada.
- **Telas:** lista dos contratos em validação (mais antigo primeiro; reenvio e aditivo marcados) → contrato:
  recado de quem enviou, o que impede aprovar, "o que mudou desde a versão N", anexos (rota própria pelo
  cookie) e o texto. **Tocar numa cláusula** abre a observação dela; as observações ficam só na memória da
  página até "Devolver". "Aprovar" fica desligado enquanto houver problema que trava.
- **Decisão:** `ContractService::returnToAuthor` / `approve`, os mesmos da tela web, com o usuário que entrou
  como quem decidiu. Contrato que outro gerente já decidiu responde 409 ("atualize a lista").
- **Revisão do Claude no tablet (04/11/2026):** botão "Revisão do Claude" (some sem `ANTHROPIC_API_KEY`) abre a
  folha com a última revisão (veredito, aviso de texto mudado, resumo, não enviados, trechos anexados) e os
  apontamentos; "Levar para a observação" põe o apontamento na observação da cláusula (pelo `uid` que o
  `ContractKioskService::aiPayload` devolve) ou na observação geral da devolução. Para pedir: os trechos
  sensíveis a incluir (desmarcados), os trechos anexados e "Analisar com o Claude" →
  `POST quiosque.gerencia.ai-review` (`include[]`, `extras[]`; 6/min na rota e o mesmo limite por pessoa do
  computador, `contract-ai-review:{id}`), com o gerente que entrou como quem pediu.
- **Editar no tablet (04/11/2026):** botão "Editar texto" abre a folha com o título do contrato e, por
  cláusula, título e itens (`contenteditable`, barra com negrito/itálico/sublinhado, Item/Subitem, Tirar,
  + Item; colar entra como texto puro). "Salvar texto" → `POST quiosque.gerencia.update` →
  `ContractKioskService::applyEdits`: só o título e título/itens das cláusulas que JÁ existem (pelo uid);
  cláusula nova ou desconhecida é ignorada, o resto do conteúdo fica. Grava pelo `ContractService::save` (que
  aceita contrato em validação) e o HTML passa pelo `ContractContent::normalize` (saneado). Na decisão, o
  ajuste vira a versão "Ajustado pela Gerência na validação" (`reviewerVersion`), como no computador. As
  observações abertas na página continuam (são por uid de cláusula). Partes, variáveis, considerandos e
  signatários seguem só no computador.
- Rotas `quiosque.gerencia.*` (públicas, throttle por rota): `index`, `login`, `pending` (batimento),
  `show` (com `edit` e `ai`), `decide`, `update`, `ai-review`, `attachment`, `logout`. Controller
  `Signature\ContractKioskController`.
- Testes: `tests/Feature/SignatureContractKioskTest.php` (usuários reais com `SharesSqliteWithUserConnection`).

## Revisão automática pelo Claude

Pedido do usuário (27/10/2026; para quem redige, 30/10/2026): o contrato vai para o Claude (modelo **Claude
Haiku 5.5**), que confere o básico e escreve um breve resumo das inconsistências com sugestões de alteração. A
integração com a API está em [claude-api.md](claude-api.md).

- **Quem pede:** quem pode mexer no texto agora (`SignatureContractPolicy::aiReview`, igual a `update`): o setor
  com o contrato em rascunho ou devolvido, e a Gerência também em validação. Quem vê o contrato vê a última
  revisão, em qualquer situação. Sem `ANTHROPIC_API_KEY`, o cartão nem aparece.
- **Onde:** cartão "Revisão automática (Claude)" na tela do contrato, logo abaixo da validação. Botão
  "Analisar com o Claude" → `POST contracts.ai-review` (6 por minuto) → volta para `#revisao-ia`.
- **No editor:** o mesmo cartão fica ao lado da prévia, com o botão **Salvar e analisar**. Ele é do formulário do
  contrato (`form="ctForm"`, `next=ai-review`): salva primeiro, analisa o texto salvo e volta ao editor, sem
  perder o que foi digitado. Trecho novo só aparece para marcar depois de salvo; até lá, se for sensível, fica de
  fora. Limite de 6 análises por minuto por pessoa no `ContractController::runAiReview`, porque esse caminho passa
  pela rota de salvar.
- **O que vai:** `ContractAiReviewer::plainText()`, o contrato como na prévia (qualificação, considerandos,
  cláusulas numeradas, fecho e signatários, com as variáveis e o extenso resolvidos), **menos os trechos
  sensíveis** (abaixo). Junto vão o tipo, o título, o setor, os nomes dos anexos, a lista do que ficou de
  fora e a conferência do Lara (`problems()`), para o Claude não repetir o que já está apontado.
- **Trechos sensíveis ficam de fora por padrão** (pedido de 28/10/2026): o contrato é dividido em trechos
  (cada parágrafo da qualificação, cada considerando, cada cláusula com seus itens, as assinaturas). O trecho
  com **valores** (R$, "reais", 1.234,56), **CPF**, **documentos** (CNPJ, RG, CNH, inscrição estadual…) ou
  **endereço** (rua, avenida, CEP, "residente", "com sede"…) não vai: no lugar segue `[não enviado: contém …]`,
  e a cláusula mantém o título, para a numeração continuar certa. Título, número e fecho vão sempre. A tela lista
  esses trechos com caixas **desmarcadas**; quem pede marca um a um o que quer incluir (`include[]`, as chaves
  de `sensitiveSections()`). O Claude é instruído a não apontar a falta do que foi retirado. A revisão guarda
  em `withheld` o que ficou de fora, e o cartão mostra "Não enviados ao Claude: …". Percentual sozinho
  (ex.: multa de 10%) não conta como valor.
- **O que volta** (JSON por esquema): `veredito` (`sem_ressalvas` | `ajustes_recomendados` |
  `revisar_antes_de_aprovar`), `resumo` (2 a 5 frases) e `apontamentos[]` com `clausula` (número; 0 = geral),
  `trecho`, `gravidade` (alta/media/baixa), `problema` e `sugestao`. O Lara limpa o resultado antes de gravar:
  no máximo 30 apontamentos, cláusula inexistente vira geral, gravidade desconhecida vira média e
  apontamento sem problema é descartado.
- **Na validação:** cada apontamento tem "Levar para a observação da cláusula" (ou "geral"). O botão copia
  o problema e a sugestão para o campo de observação daquela cláusula no formulário de devolução. Nada é
  gravado sem o gerente devolver.
- **Mesmo texto, mesma revisão:** a revisão guarda o `sha256` do texto inteiro do contrato e os trechos
  retidos. Pedir de novo sem mudança e com a mesma escolha de trechos devolve a existente, sem nova chamada.
  Se o texto mudou, o cartão avisa "O texto mudou depois desta revisão" e oferece "Analisar o texto atual".
  Com a revisão em dia, "Analisar de novo escolhendo outros trechos" permite repetir com outra escolha.
- **Revisão jurídica (04/11/2026, pedido do usuário):** quando quem pede é da Gerência
  (`ContractController::runAiReview` passa `isManagementMember()`; o tablet passa sempre `true`), a MESMA chamada
  leva o bloco `LEGAL_SYSTEM` no system prompt e o objeto `juridico` no esquema: `risco` (baixo | medio | alto),
  `resumo` (1 a 3 frases simples), `fraquezas[]` (`clausula`, `ponto`, `sugestao`; até 10) e `procurar_juridico`.
  O Lara limpa (`ContractAiReviewer::legal`): risco desconhecido vira médio, fraqueza sem ponto cai, cláusula
  inexistente vira geral e **risco alto sempre orienta procurar o jurídico** (`seek_lawyer`), diga o modelo o que
  disser. Grava em `signature_contract_ai_reviews.legal` (`{risk, summary, weaknesses, seek_lawyer}`, migration
  `2026_11_04_120000`); o evento `ai_reviewed` leva `juridico`. Tela: bloco "Revisão jurídica" no cartão (pílula do
  risco; vermelho com "Procure um jurídico especializado antes de aprovar este contrato." quando `seeksLawyer()`;
  "Levar para a observação" com o prefixo "Jurídico:"); no tablet, o mesmo na folha e "· risco jurídico alto" no
  botão. **Só orienta:** não trava a aprovação. Reaproveitamento: pedido com a parte jurídica só reaproveita
  revisão que a tenha; quem redige pode reaproveitar a da Gerência (e vê a parte jurídica dela).
- **Trechos anexados (04/11/2026, pedido do usuário):** em todo pedido — tela do contrato, "Salvar e analisar"
  do editor e tablet — quem pede pode anexar até `ContractAiReviewer::MAX_EXTRAS` (5) trechos de texto, com
  título opcional (até 120) e texto até 12.000 caracteres (`extras[N][title]`, `extras[N][text]`; partial
  `partials/ai-extras.blade.php`). `normalizeExtras()` tira os vazios e dá "Trecho N" ao sem título. Vão
  DEPOIS da minuta, como `<material titulo="…">…</material>` sob "Material de referência anexado por quem
  pediu a revisão (não é parte do contrato)"; o system prompt manda usá-los para conferir a minuta e apontar
  divergências. Ficam guardados na revisão (`extras`, migration `2026_11_04_100000`, idempotente) e o cartão
  mostra "Trechos anexados ao pedido". Outros trechos = outro pedido: a revisão só é reaproveitada com o mesmo
  texto, os mesmos retidos E os mesmos anexados. O formulário da tela do contrato aparece sempre (antes sumia
  com a revisão em dia e sem trecho sensível), dentro de "Analisar de novo escolhendo outros trechos ou
  anexando material". Os trechos colados não passam pelo filtro de dado sensível: a tela avisa que vão à
  Anthropic.
- **Só orienta:** não aprova, não devolve, não altera o texto. Fica no histórico como "Revisão automática
  pelo Claude". Desde 04/11/2026 também é pedida no tablet do balcão (acima).
- Erro da API: volta como mensagem na tela (ver a tabela em [claude-api.md](claude-api.md#erros)), e nada é gravado.

## O texto (ContractRenderer)

Fonte única do contrato escrito — prévia, documento de assinatura e Word saem de `blocks()`.

- Cabeçalho à direita: "TÍTULO, QUE ENTRE SI CELEBRAM CLUBE DOS FUNCIONÁRIOS DA CSN E {CONTRATADA}." e o número.
- Qualificação: o clube pelo estabelecimento escolhido (nome, endereço, CNPJ, IE), "representado por seu
  Presidente, {nome}"; cada contratada/fiador (PJ: sede, CNPJ, representante e CPF; PF: qualificação,
  residência, CPF, "inscrito/inscrita" pela concordância escolhida).
- Considerandos opcionais, numerados (i), (ii)…
- Cláusulas: "CLÁUSULA PRIMEIRA – TÍTULO" (ordinal feminino por extenso, `NumeroPorExtenso`), itens `1.1`
  e subitens `1.1.1` (nível 2). Numeração calculada, nunca guardada.
- Fecho: "{cidade}, [[data_da_assinatura]]." e as assinaturas. No documento, cada signatário é uma parte
  `p1`, `p2`… com `[[assinatura:pN]]` vizinhos (saem lado a lado); testemunhas depois de "Testemunhas:".

### Marcadores no texto

| Marcador | Vira |
|---|---|
| `[[contratante]]`, `[[contratada]]` | O termo da parte em negrito (CONTRATANTE, LOCATÁRIA…) |
| `[[contratada_nome]]`, `[[contratada_documento]]`, `[[contratada_endereco]]`, `[[contratada_representante]]` | Dados da primeira contratada |
| `[[clube_nome]]`, `[[clube_cnpj]]`, `[[clube_endereco]]`, `[[presidente]]`, `[[numero]]` | Dados do clube e do contrato |
| `[[chave]]` de variável declarada | O valor formatado (`ContractVariables`): valor `R$ 8.900,00 (oito mil e novecentos reais)`, número `15 (quinze)`, percentual `10% (dez por cento)`, data, data por extenso, CPF, CNPJ, texto |
| `[[ref:uid]]` | O número atual da cláusula (`3`) ou do item (`6.1`) |

O marcador aceita o nome com espaço e acento (`[[Valor global]]` = `[[valor_global]]`). Colchete que sobra
sai escapado: nenhum texto do contrato vira marcador do módulo de assinatura.

### Problemas (`problems()`)

`error` trava o envio e a aprovação: título, estabelecimento, presidente sem titular, contratada sem
nome/documento válido/endereço, PJ sem representante ou CPF dele, variável sem valor ou inválida,
marcador inexistente, remissão quebrada, cláusula sem título ou sem texto, item vazio, ninguém assinando
pela contratada, signatário sem nome/CPF válido/e-mail válido, diretor não escolhido.

`warning` só avisa: palavra em maiúsculas a até 2 letras de um termo de parte (`CONTRADATA`,
`CONTRATADO`, `LOCADORA`), remissão digitada à mão ("item 7.1"), contrato sem testemunhas, signatário
de fora sem e-mail (não recebe o link remoto).

## O documento gerado (ContractDocumentGenerator)

- Modelo **de uso único** (`single_use`, inativo), como o PDF enviado pronto: `body_html` = o contrato em
  modo documento, variável `data_da_assinatura` (`DATE_SIGNING_LONG`), uma parte por signatário (rótulo:
  termo + nome da contratada ou o cargo informado), `requires_initials` (visto), `requires_photo`,
  `identity_check` = `SIGNATURE_CONTRACT_IDENTITY_CHECK` (padrão CPF completo).
- `SignatureDocumentService::create` em **rascunho**, com quem redigiu como `created_by` (é quem conduz a
  assinatura). Título: "CT-e - 12/26 — Título — Contratada".
- Signatários: o **presidente** primeiro (diretor, área da Presidência), depois os do clube, contratada,
  fiadores e testemunhas. Diretor passa por `DirectorAreaService::signerData`; mandato encerrado vira
  aviso e fica de fora — o `freeze` recusa até alguém ser escolhido para a parte.
- Anexos do contrato são copiados com `SignatureAttachmentService::store` (sem chave, com o rótulo) e, desde
  16/12/2026, entram nas páginas do PDF (`appendix`; ver "Cabeçalho livre e anexos dentro do documento").
- Daí em diante é o circuito de sempre (balcão, link remoto, gov.br, Assinatura Diretoria). **Sem ordem**
  (decisão do usuário, 09/11/2026): no contrato o presidente e os diretores **não** esperam quem é de fora da
  diretoria; a regra da ordem é só do módulo Assinaturas (`SignatureDocument::pendingNonDirectors()` volta vazio
  para documento com `contract`). O diretor também assina pelo link remoto, e todo signatário vê quem já assinou
  e a assinatura dessas pessoas no PDF que lê (ver "Ciência de quem já assinou" em `assinatura-eletronica.md`).

## Reaproveitamento

- **Contratadas** (`signature_contract_parties`): todo `save` grava/atualiza por documento (CNPJ 14 / CPF 11
  caracteres). O editor busca por nome ou documento (`contracts.parties`).
- **Biblioteca** (`signature_contract_clauses`, por setor): "Salvar na biblioteca" no editor (JSON) ou a tela
  da biblioteca. Inserir copia com **uid novo**. Desde 29/10/2026, "+ Cláusula" e "Da biblioteca…" existem no
  topo e no fim da lista (entra no fim) e no pé de cada cláusula (entra logo abaixo dela). O painel da biblioteca é
  um só (`[data-library-panel]`), movido para junto do botão clicado (`[data-library-wrap]`); os botões do painel e
  da busca de contratadas levam só o índice da lista carregada. Antes levavam o JSON num atributo, e as aspas não
  escapadas cortavam o atributo: o clique não inseria nada.
- **Editor (29/10/2026):** `<x-page wide>` (até 1680px) com o formulário em 7/12 e a prévia em 5/12; "Ocultar
  prévia" (`[data-preview-toggle]`, classe `ct-solo`, lembrado no `localStorage`) dá a largura toda ao formulário.
  Caixa de texto (`.ct-rich`) com 9,5rem de altura mínima, fonte 15px, cresce até 70vh e tem `resize: vertical`;
  barra com Limpar (`removeFormat`), desfazer e refazer. Colar passa por `limpaColado()` (só b/strong/i/em/u/p/br/
  ul/ol/li, sem atributos); o servidor saneia de novo. Título do contrato, endereço e qualificação da parte são
  `textarea[data-autogrow]` (crescem, Enter não quebra linha). Todo select leva `pr-8`/`pr-10`: o
  `@tailwindcss/forms` desenha a seta à direita e o `px-*` tirava o espaço dela, cobrindo o fim do texto. Variável em
  duas linhas (nome e valor; tipo embaixo, porque os rótulos dos tipos são longos). O título da cláusula ocupa
  a linha inteira, com as ações acima.
- **Modelos** (`signature_contract_models`, por setor): "Salvar como modelo do setor" na tela do contrato —
  sem dados das partes, sem signatários, variáveis sem valor. Contrato novo a partir do modelo ganha uid
  novo em tudo (`ContractContent::freshUids`, que também troca as remissões internas).
- **Editar modelo (06/11/2026, pedido do usuário):** na Biblioteca, **Editar** ao lado de cada modelo abre o
  editor do contrato no modo modelo (`contract-library.models.edit`, view `model-edit`): nome do modelo, título,
  vigência padrão em meses, CNPJ e termo do clube, partes (papel, tipo e termo), variáveis (nome e tipo, sem
  preenchimento), considerandos, cláusulas (com "Da biblioteca…" e remissões) e quem assina (papel, cargo e
  diretor). Prévia e Conferência ao lado (`models.preview`; `ContractRenderer::problems($conteudo, true)` não
  cobra o que só o contrato preenche). **Sem salvar automático:** grava no botão Salvar (`models.update`), por
  `ContractService::updateModel`, que passa pela mesma régua do "Salvar como modelo" (`modelOnly`: descarta nome,
  documento, CPF, e-mail, preenchimento e data fixa da vigência). Quem: `contratos.biblioteca`, nos setores que
  vê (a Gerência, em todos). Contratos já feitos com o modelo não mudam; os próximos saem do modelo editado,
  inclusive com os signatários que ele tiver. Quem editou por último: `updated_by_name`.
- **Aditivo**: copia o conteúdo do original (partes, variáveis, signatários, estabelecimento), título
  "Termo aditivo ao contrato {número}" e uma cláusula em branco. Aditivo de aditivo vira aditivo do original.
- **Modelos-base (04/11/2026, pedido do usuário):** os contratos reais do clube (PDFs) viraram 10 modelos e
  9 cláusulas avulsas em `App\Services\Signature\Contracts\ContractBaseModels`: obra de engenharia (CT 106/26),
  reforma com medições (CT 145/26), serviço pontual (CT 188/26), mão de obra por diárias (CT 189/26), uniformes
  (CT 194/26), locação de loja/sala com fiador (CT 088/26 e CT 09-22 A1), telões de LED (CT 131, 139 e 184/26),
  permuta (CT 148/26), escolinha esportiva (CT 109/26) e aditivo de contrato feito fora do Lara (CT 145/26 A1 e
  CT 106/26 A2). Cláusulas avulsas: carência para reforma, aluguel escalonado, comissão de agência, amortização de
  investimento, ratificação do contrato-mãe, LGPD, inexistência de vínculo, responsabilidade tributária e
  assinatura eletrônica. O que muda por contrato virou variável (sem valor); preâmbulo, data e assinaturas saíram do
  texto porque o `ContractRenderer` os monta. Remissões no catálogo são `{ref:chave.N}` → `[[ref:uid]]`.
  Ajustes em relação aos PDFs: numeração e remissões erradas; fiança com os artigos do Código Civil de 2002
  (827/828 e 835, outorga do cônjuge), não os de 1916; IVA retirado; nos telões o clube vende o espaço, então os
  termos são CLUBE e ANUNCIANTE (os PDFs tinham CONTRATANTE/CONTRATADA invertidos e CNPJ 35.500… em vez de 32.500…,
  corrigido sozinho pelo estabelecimento); teto das multas (art. 412 do Código Civil); assinatura eletrônica no lugar
  das "duas vias"; LGPD na escolinha (dados de crianças). Gravação: `php artisan contratos:modelos-base
  --setor=Comercial --setor=Manutenção` (setor por id ou nome, repetível; idempotente por nome no setor;
  `--atualizar` regrava, `--sem-clausulas`, `--listar`). Não roda no deploy: o setor é escolha de quem usa.
- **Atração musical (06/11/2026, 11º modelo-base):** do contrato 283/26 (DJ em evento). Contratado pessoa física
  (termo CONTRATADO, PET), variáveis nome artístico, evento, data (por extenso), horários, valor global, data do
  pagamento e multa; nota fiscal com IE/IM do PET e o `[[numero]]` do contrato. Ajustes em relação ao PDF: a multa
  só na rescisão (o título "Obrigações da contratada e multa" não tinha multa), "Aplicação" (repetia o objeto)
  retirada, nome artístico da assinatura pela variável (o PDF dizia "DJ Raí" na assinatura e "Flavinho" no
  objeto) e duas testemunhas como nos demais (o PDF tinha uma; com duas o contrato vale como título executivo,
  art. 784, III, do CPC). Rodar de novo o comando no setor só acrescenta este (os outros já existem pelo nome).

## Word

`ContractDocxExporter`: WordprocessingML mínimo com `ZipArchive` (sem dependência nova), dos mesmos
`blocks()`. Parágrafos, negrito/itálico/sublinhado, listas, recuo de subitem, linhas de assinatura em
branco. É cópia de trabalho: o que vale é o documento assinado no Lara.

### Papel timbrado no Word (04/11/2026)

Pedido do usuário: o contrato produzido sai com o cabeçalho e o rodapé do papel timbrado do Clube.

- `App\Services\Signature\SignatureLayoutDocx::pages($layout, $titulo)` monta o cabeçalho e o rodapé do Word a
  partir do papel timbrado **vigente** (`SignatureLayout::current()`, o de **Assinaturas › Modelos › Cabeçalho e
  rodapé**) e devolve o `$pages` de `DocxWriter::package()`.
- Medidas: as de `SignaturePageGeometry` (as mesmas do PDF de assinatura: altura em mm, alinhamento). Fora do modo
  "de borda a borda", a largura é limitada à área de texto do Word (A4 com margens 2,5 cm / 2 cm). De borda a
  borda, a imagem fica ancorada na borda de cima/de baixo do papel, atrás do texto, e a linha do rodapé sobe para
  cima da imagem. As margens da página crescem para o texto não encostar na arte.
- Rodapé: a linha de texto do papel timbrado (8 pt) e, embaixo, a imagem. Sem imagem e sem texto, sem rodapé.
- Sem imagem de cabeçalho: o cabeçalho de texto padrão do PDF (nome do Clube em grená e "CT-e - X/AA — Título",
  com linha embaixo).
- O documento de assinatura (PDF) já saía no papel timbrado — o que estava vigente no congelamento
  (`signature_layout_id`). Nada mudou nele.

## Acesso

| Quem | O quê |
|---|---|
| `assinatura.contratos` + membro do setor do contrato | Vê, redige (rascunho/devolvido), pede a revisão automática pelo Claude (`aiReview`) enquanto redige, envia, anexos, reabre, cancela, aditivo; consulta e usa a biblioteca |
| `contratos.biblioteca` (04/11/2026) | Cadastra, edita e exclui cláusulas e modelos da biblioteca dos setores dele (`manageLibrary`) |
| `contratos.assinatura` (04/11/2026) + membro do setor do contrato | Aba Assinaturas: conduz a assinatura do documento do contrato (o processo de Assinaturas) |
| Membro do setor **Gerência** (`User::isManagementMember()`) | Vê todos; ajusta em validação; aprova/devolve (`decide`); pede a revisão automática pelo Claude (`aiReview`) também em validação |
| `assinatura.contratos` ou Gerência (05/11/2026) | Prestadores: cadastra, edita, inativa (`manageProviders`) |
| Presidente (titular da Presidência) com assinatura pendente (05/11/2026) | Vê o contrato e o lista; recusa e devolve para revisão (`refuseSignature`). Não gere (`manage`) |

- Permissões só no catálogo (`Permissions::ASSINATURA_CONTRATOS`, `CONTRATOS_BIBLIOTECA`,
  `CONTRATOS_ASSINATURA`, grupo "Contratos"); o `PermissionCatalogSeeder` cria no deploy, **sem setor** —
  configure em Setores.
- Validar é **cargo** (setor Gerência), não permissão. O menu usa só a permissão do catálogo (a Gerência
  tem acesso total e a alcança): Gate de cargo no menu consultaria o banco em toda tela.
- `User::sectorIds()` e `isManagementMember()` são memorizados por requisição; nos testes, mocke os dois.

## Cada documento num módulo só (14/12/2026)

Pedido do usuário: "os contratos de um módulo devem aparecer apenas nele", na web e no tablet da diretoria.

- **Origem gravada no documento:** `signature_documents.signature_contract_id` (migration
  `2026_12_14_100000_add_contract_origin_to_signature_documents`, sem FK, índice `sig_docs_contract_idx`). O
  `ContractDocumentGenerator` grava ao criar, e ninguém apaga. Antes, a única ligação era
  `signature_contracts.signature_document_id`, que aponta só para o documento **atual**: reaberto ou recusado,
  o contrato solta o documento, que caía em Assinaturas. A migration preenche os que já existem pelo documento
  atual, pelo evento `document_generated` da trilha e pela descrição do modelo de uso único
  ("… (contrato #N).").
- **Model:** `SignatureDocument::originContract()` (belongsTo), `isContract()` (origem **ou** vínculo atual),
  escopos `fromContracts()`, `outsideContracts()` e `contractsVisibleTo($setores, $gerencia)` (o setor do
  contrato de origem; documento de contrato excluído só a Gerência vê). Revisão interna, busca por número e
  contratada, `signature:reactivate-expired --contracts-only` e a policy (`conductsContract`) passam pela origem.
- **Web:** `signature-documents.index` usa `outsideContracts()`: saiu a opção **Contratos** do filtro Modelo e
  a busca por número de contrato. `contract-signatures.index` usa `contractsVisibleTo`. As rotas de um documento
  em `signature-documents.*` têm o middleware `RedirectContractDocument`: documento de contrato vai para a
  mesma rota em `contract-signatures.*` com **307** (mantém método e corpo; e-mail, notificação e link antigo
  continuam funcionando). O `EnsureContractDocument` (o inverso, 404) também passou a olhar a origem.
- **Tablet da diretoria:** `pendentes` traz `module` (`assinaturas` | `contratos`,
  `DirectorKioskService::module`) em `documents` e em `signed`. A tela tem as abas **Documentos** e
  **Contratos** acima de Pendentes/Já assinados, com o número de pendentes. Abre na que tem pendência (as duas
  com pendência: Documentos). Trocar de aba desmarca o lote, e o servidor recusa lote misturado (422,
  `openBatch`).
- Testes: `SignatureContractTest` — `test_documento_de_contrato_so_aparece_no_modulo_contratos`,
  `test_documento_que_o_contrato_soltou_continua_em_contratos`,
  `test_migration_preenche_a_origem_dos_documentos_que_ja_existem`,
  `test_tablet_da_diretoria_separa_contratos_dos_documentos`; `SignatureDocumentSearchTest` —
  `test_documento_de_contrato_so_aparece_no_modulo_contratos` (a busca de contrato agora é testada na aba de
  Contratos).

## Cabeçalho livre e anexos dentro do documento (16/12/2026)

Pedidos do usuário: o cabeçalho "CONTRATO DE PRESTAÇÃO DE SERVIÇO QUE ENTRE SI FAZEM: …" passa a ser editável, e
os anexos aparecem na validação da Gerência como parte do documento, com a opção de receberem o visto de página.

**Cabeçalho**
- `content.qualification.heading` ('' = padrão), no mesmo esquema do texto-base da qualificação
  (`ContractQualification::HEADING` e `HEADING_ADDENDUM`, campos `{contratada}` e `{aditivo}`, `fillPlain`).
  Igual a um dos padrões é gravado em branco. Sai como digitado (sem `mb_strtoupper`); só a contratada vai em
  maiúsculas. O padrão gera o mesmo texto de antes.
- Editor: cartão **Cabeçalho do contrato** na aba Partes (`qualBox('qualification.heading', …)`). Campo
  desconhecido vira aviso na Conferência; mudança aparece no "o que mudou" (`ContractDiff`). O aditivo nasce com
  o cabeçalho padrão (`inheritedContent` zera `heading`).

**Anexos dentro do documento**
- `signature_contract_attachments.with_initials` (padrão `true`): marcado no envio, trocado por
  `PATCH contracts/{c}/anexos/{a}` (`contracts.attachments.update`, policy `manage`, só até a aprovação,
  evento `attachment_initials`).
- No envio, `SignatureAppendixComposer::inspect` confere que o arquivo pode ser costurado (PDF que o FPDI lê,
  imagem que o GD abre); senão `ContractException` com o motivo.
- Na geração do documento (`ContractDocumentGenerator::copyAttachments`) a cópia ganha
  `signature_attachments.appendix = true` e `appendix_initials` = `with_initials`. Anexo antigo ilegível fica
  como arquivo à parte, com aviso.
- `SignatureDocumentRenderer::pdf`: com apêndices, o texto sai do dompdf sem manifesto (`bodyPdf`) e o
  `SignatureAppendixComposer` (FPDI) monta texto → páginas de cada anexo → manifesto (só no final). Com visto, a
  página do anexo é encolhida para caber acima de uma faixa de 26 mm, com "Visto — Gerência" e uma caixa por
  signatário (rubrica no final e no andamento), como nas folhas do contrato. Imagem vira folha A4 (deitada se
  larga) com o nome no alto. Toda página leva a linha de validação. O `original_sha256` cobre o PDF todo.
- Servidor de arquivos: o anexo que está dentro do PDF não é copiado de novo ao lado (`archiveAttachments`).
- Leitura e validação: `partials/annexes` depois da folha do leitor (e no Sumário, `#ct-annex-N`); no tablet,
  `quiosque-gerencia.js` acrescenta os anexos depois do texto (`detail()` devolve `initials`). PDF é desenhado
  pelo pdf.js 3.11 do CDN (`partials/annexes-script`, `window.ctRenderAnnexes`), o mesmo do tablet de
  assinatura; sem ele, fica o link.
- Testes: `SignatureContractTest` (`test_anexo_entra_nas_paginas_do_documento_com_ou_sem_visto`,
  `test_anexo_que_o_sistema_nao_le_e_recusado_no_envio`,
  `test_visto_do_anexo_liga_e_desliga_e_a_validacao_mostra_os_anexos`, `test_cabecalho_do_contrato_e_editavel`).

## Pasta Contratos no servidor de arquivos (14/12/2026)

Pedido: o contrato não vai mais para "Documentos avulsos", e a pasta leva o nome do contratado que está no
documento, não o de quem assina (o primeiro signatário é o presidente do clube).

```
Lara/Contratos/
  A.C.S TRADING LTDA/
    2026-12-14 - CT-e - 12-26 - Manutencao do SPDA - 6W5YTTTJGRCU.pdf
```

- **Raiz**: `Lara/Contratos`, fora de `DocumentosAssinados` (`signature.archive.contracts_root`, que o `.env` pode
  trocar em `SIGNATURE_ARCHIVE_CONTRACTS_ROOT`).
- `SignatureArchiver::pathFor` desvia para `contractPathFor` quando `SignatureDocument::isContract()`. Vale para
  a cópia parcial e para a final, e para os aditivos.
- **Pasta**: `SignatureContract::counterpartyName()` (a primeira contratada), em maiúsculas e sem acento, para a
  mesma empresa digitada de dois jeitos não virar duas pastas. Com várias contratadas, vale a primeira. Contrato
  excluído: o nome sai do título do documento ("número — título — contratada").
- **Arquivo**: data, número (a barra vira hífen), título do contrato e código de validação. Sem signatários.
- **Cópias antigas**: continuam onde estão (`archive_path`), inclusive a parcial de contrato em assinatura, que
  segue sendo trocada no mesmo lugar, até alguém rodar `php artisan signature:archive --organizar-contratos`
  (`relocateContract`): move o PDF, o relatório gov.br e os anexos, mantém a data do nome, atualiza `archive_path`
  e registra `archive_moved` na trilha. Pode ser repetido. Nunca sobrescreve arquivo existente. As pastas antigas
  que ficarem vazias não são apagadas.
- **Deploy**: normal, sem migration, rota, permissão ou `npm run build`; depois, uma vez, o comando acima.
- Testes: `SignatureContractTest` (`test_nas_guarda_o_contrato_na_pasta_contratos_da_contratada`,
  `test_comando_leva_as_copias_antigas_de_contrato_para_a_pasta_contratos`).

## PDF atual: o documento em cada etapa (15/12/2026)

Pedido do usuário: abrir pela web o documento aprovado pela Gerência e cada versão com as assinaturas. Até aqui
a web só tinha o PDF original e a via final; a versão intermediária existia só no NAS e para quem ia assinar.

- `signature-documents.pdf` / `contract-signatures.pdf` aceitam `?versao=atual`: o PDF montado na hora com as
  assinaturas até agora (`SignatureDocumentRenderer::currentPdf`), sem gravar nada. Sem assinatura, é o original
  (que já traz o visto da Gerência); concluído, é a via final. Mesma autorização do PDF (`download` da policy).
- Links: tela do documento ("PDF atual (n de m)"), cartão Assinatura da tela do contrato e coluna do andamento
  na lista (`partials/signing-progress`).
- É a versão **de agora**: as etapas anteriores não ficam guardadas.
- `currentPdf` **lança** se a montagem falhar. `readingPdf` (quem vai assinar) segue caindo no original: a
  pessoa precisa ler. O NAS usava `readingPdf` e, na falha, regravava o original como se tivesse atualizado.
- `SignatureArchiver::staleProgress`: documentos de contrato em assinatura sem cópia parcial, com cópia de menos
  assinaturas do que já há, ou com o original gravado no lugar. O `signature:archive` regrava estes.
- Testes: `SignatureContractTest` — `test_pdf_atual_abre_pela_web_em_cada_etapa`,
  `test_nas_nao_grava_o_original_no_lugar_do_parcial_e_a_rotina_recupera`.

## Depois da assinatura e busca (30/10/2026)

- **Fora da revisão interna:** documento que veio de contrato (`SignatureDocument::isContract()`, pelo
  `signature_contracts.signature_document_id`) não entra na fila e, assinado, mostra "Finalizado" direto. A
  Gerência já validou o texto. Regra em `SignatureDocument::skipsReview()`, junto com o termo de menores.
- **Busca, nas listas de Contratos e de Documentos:** número em qualquer grafia (`cte3/26`, `CT-e-3/26`, `ct-e 3`, e os antigos `ctl 3`,
  com os aditivos; `SignatureContract::splitNumberSearch`), nome da contratada e do representante, CNPJ com ou
  sem pontuação. Na lista de Documentos, o filtro **Modelo** ganhou **Contratos**, e a opção **Documento enviado
  pronto (PDF)** deixou de trazer contratos, que também usam modelo de uso único. **Desde 14/12/2026** a
  lista de Documentos não traz contrato nenhum (seção "Cada documento num módulo só"): a busca por contrato
  vale na aba Assinaturas de Contratos.

## Modelagem

Migration `2026_10_29_100000_create_signature_contracts` (idempotente, nomes curtos). Sem FK para
`users` nem `sectors` (id solto + nome em retrato).

| Tabela | Conteúdo |
|---|---|
| `signature_contracts` | setor, `kind`, `parent_id`, `addendum_seq`, `number_seq`/`number_year`/`number` (únicos), `title`, `status`, `content` (JSON), `parties_search` (migration `2026_10_30_130000`: nome e documento das partes em texto puro, porque o JSON escapa o acento e a busca não acharia), `current_version`, `approved_version_id`, `signature_document_id`, retratos; `content_revision`, `content_saved_by_name`, `content_saved_at` (salvar automático, migration `2026_11_05_100000`) |
| `signature_contract_versions` | `version`, `content`, envio (`note`, `by_reviewer`), decisão (`decision`, `decision_note`) |
| `signature_contract_comments` | `clause_uid` (nulo = geral), `body`, `resolved_at` |
| `signature_contract_events` | histórico (só inserção) |
| `signature_contract_attachments` | arquivo no disco `signature.disk` em `signature/contracts/{id}/anexos/`, `sha256` |
| `signature_contract_clauses` | biblioteca por setor (`items` JSON), SoftDeletes |
| `signature_contract_models` | modelos por setor (`content` JSON), SoftDeletes; `updated_by_name` (quem editou por último, migration `2026_11_06_100000`) |
| `signature_contract_parties` | prestadores (contratadas/fiadores) por `document`; `active` e `created_by_name` (migration `2026_11_05_100000`) |
| `signature_contract_ai_reviews` | revisão do Claude (migration `2026_10_29_110000`): `content_hash`, `model`, `verdict`, `summary`, `findings` (JSON), `input_tokens`/`output_tokens`, quem pediu; `withheld` (JSON, migration `2026_10_29_130000`: trechos não enviados, `{key, label, reasons}`; nulo = tudo foi) |

Forma do `content`: ver o docblock de `ContractContent`.

## Configuração (`config/signature.php` → `contracts`)

| Variável | Padrão | Uso |
|---|---|---|
| `SIGNATURE_CONTRACT_NUMBER_PREFIX` | `CT-e` | Prefixo do número (era `CTL` até 11/12/2026) |
| `SIGNATURE_CONTRACT_PRESIDENT_AREA` | `Presidência` | Área da diretoria cujo titular representa o clube |
| `SIGNATURE_CONTRACT_IDENTITY_CHECK` | `full` | Conferência de identidade do documento gerado |
| `SIGNATURE_CONTRACT_CITY` | `Volta Redonda` | Cidade do fecho |
| `SIGNATURE_CONTRACT_ATTACHMENTS_MAX_KB` | `10240` | Tamanho máximo de anexo |
| `SIGNATURE_CONTRACT_KIOSK_SESSION_MINUTES` | `20` | Minutos sem uso até a entrada da Gerência no tablet cair |

Os dois CNPJs do clube (nome, endereço, IE) ficam em `contracts.establishments`, no próprio arquivo.

A revisão automática usa `config/claude.php` (`ANTHROPIC_API_KEY`, `CLAUDE_CONTRACT_REVIEW_*`): ver
[claude-api.md](claude-api.md#configuração-env).

## Deploy

- Deploy de 16/12/2026 (cabeçalho livre e anexos dentro do documento): migration `2026_12_16_100000`
  (idempotente), `route:cache` (rota `contracts.attachments.update`) e `npm run build` (editor e tablet da
  Gerência). Sem permissão nova. Documentos já congelados não mudam; os anexos dos contratos em andamento passam a
  entrar no PDF quando o contrato for aprovado.
- Deploy de 15/12/2026 (PDF atual na web e cópia parcial que se recupera): nada além do deploy normal. Sem
  migration, sem rota nova, sem permissão nova, sem `npm run build`. A rotina `signature:archive` (de hora em
  hora) regrava sozinha as cópias parciais atrasadas; para não esperar: `php artisan signature:archive`.
- Deploy de 14/12/2026 (cada documento num módulo só): migration `2026_12_14_100000` (coluna
  `signature_documents.signature_contract_id` e o preenchimento dos que já existem; idempotente) e
  `route:cache` (middleware novo nas rotas `signature-documents.*`). Sem permissão nova, sem `npm run build`
  (o JS do tablet é inline).
- Deploy de 11/12/2026, fim do dia (envio automático, visto em PNG, tablet sem PIN, NAS, tabelas):
  `route:cache` (rotas novas `contracts.initials.*`) e `npm run build` (editor e tablet). Sem migration, sem
  permissão nova, sem variável nova. **Antes de liberar**: cada gerente envia o PNG do visto em Contratos ›
  Meu visto — sem ele, ninguém aprova. O envio automático usa a assinatura remota
  (`SIGNATURE_REMOTE_SITE_URL`); sem ela, o diretor recebe o aviso do tablet e os demais ficam como pendência.
  A cópia parcial no NAS só roda com `SIGNATURE_ARCHIVE_ENABLED=true` (e a fila trabalhando, como a da via).
  Contratos aprovados antes do deploy com o documento em rascunho não mudam: congele e envie pela tela do
  documento.
- Deploy de 11/12/2026 (leitor da tela do contrato): nada além do deploy normal (só Blade; o CSS do leitor é
  inline em `partials/styles`). Sem migration, rota ou permissão.
- Deploy de 11/12/2026 (biblioteca, modelos no editor, variáveis, Calibri): `npm run build` (editor e a
  Carlito no `app.css`). Sem migration, sem rota nova, sem permissão nova. A pasta `storage/fonts` vem no
  repositório e precisa ser gravável pelo PHP (o `chmod -R 775 storage` do deploy já cobre); sem ela, o PDF do
  contrato cai na DejaVu Sans.
- Deploy de 11/12/2026 (CT-e, excluir cancelado, qualificação, considerandos, juntar itens): `route:cache`
  (`contracts.destroy`) e `npm run build` (editor). Sem migration, sem permissão nova. **No `.env` do servidor**,
  se houver `SIGNATURE_CONTRACT_NUMBER_PREFIX=CTL`, troque para `CT-e` (ou apague a linha) e rode
  `php artisan config:cache` — senão os números novos continuam saindo CTL.
- Deploy de 10/12/2026 (editor em tela cheia e Word): migration `2026_12_10_100000`
  (`signature_contract_imports`), `route:cache` (`contracts.import.*`) e `npm run build` (entradas novas no
  `vite.config.js`: `contract-editor.css` e `contract-editor.js`). Nenhuma permissão nova, nenhuma variável de
  ambiente nova (o apoio do Claude usa `CLAUDE_CONTRACT_REVIEW_MODEL` e `ANTHROPIC_API_KEY`; sem eles, só o
  detector).
- `php artisan migrate` (a migration nova) e o `PermissionCatalogSeeder` (cria `assinatura.contratos`) —
  os dois já estão em `deploy_prod.sh`/`deploy_hml.sh`.
- `npm run build` (já no deploy): as telas usam classes Tailwind novas. **Em máquina de desenvolvimento,
  rode `npm run build`** depois de puxar a branch — com o CSS antigo, o editor e a prévia saem
  espremidos em colunas de 1/5 (aconteceu em 27/10/2026).
- `composer install` (já no deploy) instala o SDK `anthropic-ai/sdk`. Para ligar a revisão automática,
  ponha `ANTHROPIC_API_KEY` no `.env` do servidor e rode `php artisan config:cache`.
- Depois do deploy: cadastrar a área "Presidência" com o titular em Assinaturas → Diretoria (se ainda não
  houver) e dar `assinatura.contratos` aos setores que redigem (Setores).
- Deploy de 05/11/2026: migration `2026_11_05_100000` (prestador ativo, revisão do texto), `route:cache`
  (rotas novas: `contracts.autosave`, `contracts.refuse-signature`, `contract-providers.*`,
  `contracts.link-addendum`, `contracts.unlink-addendum`) e `npm run build`
  (`split-*` e classes novas). Nenhuma permissão nova.
- Também 05/11/2026 (cancelar e arquivar): migration `2026_11_05_110000` (`archived_at`, `archived_by_name`)
  e `route:cache` (`contracts.archive`, `contracts.unarchive`). Nenhuma permissão nova.
- Também 05/11/2026 (vigência e notificações): migration `2026_11_05_120000`, `route:cache`
  (`contracts.validity`) e o comando agendado `contratos:avisar-vencimento` (precisa do `schedule:run` no cron do
  servidor, o mesmo dos avisos). Nenhuma permissão nova.
- Deploy de 06/11/2026 (editar modelo): migration `2026_11_06_100000` (`updated_by_name` em
  `signature_contract_models`) e `route:cache` (`contract-library.models.edit`, `.update`, `.preview`,
  `.clauses`). Nenhuma permissão nova (usa `contratos.biblioteca`).
- Modelos-base (04/11/2026): depois do deploy, `php artisan contratos:modelos-base --setor=<setor>` para cada
  setor que vai usá-los (modelo e cláusula são por setor). Rodar de novo não duplica.
- Deploy de 04/11/2026 (módulo próprio): a migration `2026_11_04_100000` (trechos anexados), o seed cria
  `contratos.biblioteca` e `contratos.assinatura` e atualiza a descrição de `assinatura.contratos` (grupo
  Contratos), `route:cache` (rotas renomeadas). Depois, em **Setores**, dar as duas permissões novas aos setores
  que redigem: sem `contratos.biblioteca` eles só consultam a biblioteca; sem `contratos.assinatura` não veem a
  aba Assinaturas.

## Testes

11/12/2026 (biblioteca e modelos): `SignatureContractTest` — `test_salvar_na_biblioteca_pelo_editor_pergunta_antes_de_repetir_o_titulo`,
`test_editor_do_contrato_leva_os_setores_e_as_categorias_da_biblioteca`,
`test_modelo_no_editor_em_tela_cheia_grava_pelo_botao_salvar`,
`test_salvar_como_modelo_substitui_um_que_ja_existe_e_nao_repete_o_nome`,
`test_variavel_que_nao_esta_no_texto_nao_trava_nem_avisa`, `test_contrato_sai_em_calibri_com_espacamento_um_e_meio`
e `test_editar_modelo_pede_a_permissao_da_biblioteca_e_o_setor` (abre o editor novo; o clássico em `?classico=1`).
A janela da biblioteca, o modo modelo e a remoção de variáveis foram conferidos no navegador (sem teste de JS).
11/12/2026: `SignatureContractCancelArchiveTest` (excluir cancelado e o documento fica; aba Todos sem
cancelados), `SignatureContractTest::test_texto_base_da_qualificacao_e_editavel_e_o_padrao_nao_muda`,
`SignatureContractImportTest` (nome do arquivo), `SignatureDocumentSearchTest` (busca por CT-e e pelos antigos
CTL). Juntar itens e a aba Considerandos foram conferidos no navegador (sem teste automático de JS).
`tests/Unit/ContractWordImportTest.php` (10/12/2026): Word bagunçado (número digitado e automático, título na
linha de baixo, alíneas, parágrafo único, frase quebrada, Shift+Enter, numeração pulando, remissões, contratada,
testemunha), numeração automática com tabela, só CAIXA-ALTA, marcação manual, considerandos e .docx inválido.
Os Word de teste saem de `Tests\Concerns\BuildsContractDocx`.
`tests/Feature/SignatureContractImportTest.php` (10/12/2026): envio automático cria o contrato e abre a aba
Importação, modo manual (marcação, prévia sem gravar, cria uma vez só), marcação sem cláusula, .doc e arquivo
falso recusados, só quem enviou. O editor em tela cheia e o `content_json` estão em `SignatureContractTest`;
os testes do editor em passos usam `?classico=1`.
`tests/Feature/SignatureContractValidityNotificationsTest.php` (05/11/2026): vigência (normalizar, término pela
assinatura, data fixa, informar depois de assinado, campo no editor), avisos 60/30/15 uma vez cada, aba Vencendo,
quem recebe cada notificação, formato da notificação e o notificador que não avisa quem fez nem derruba o fluxo.
`tests/Feature/SignatureContractCancelArchiveTest.php` (05/11/2026): cancelar com motivo e e-mail, sem motivo não
cancela, em assinatura cancela o documento junto, assinado não cancela, arquivar/desarquivar e a aba Arquivados,
acesso do setor e o cartão na tela.
`tests/Feature/SignatureContractAddendumTest.php` (05/11/2026): cabeçalho fixo, PDF sem o título, aditivo só de
assinado, herança (só a contratada assina), base no último aditivo assinado, `[[original:…]]`, Novo contrato como
aditivo, marcar (só completa) e desmarcar, e não mudar depois de aprovado.
`tests/Feature/SignatureContractRevisionsTest.php` (05/11/2026): tipo pelo nome, uso das variáveis e marcador
sem variável, editor com "Preenchimento" e abas, salvar automático e conflito, Prestadores (cadastro, documento
único, inativo fora da busca, acesso), recusa do presidente/contratada/testemunha (tablet) e do presidente pela
tela, aba "Em assinatura" com o andamento.

`tests/Feature/SignatureContractTest.php` (numeração, remissão que acompanha, extenso, problemas, ciclo
completo com e-mails, número único entre setores, ajuste da Gerência, aditivo, reabrir, anexos, cadastro
de contratadas, Word, modelos, edição do modelo — acesso, gravar sem dados de pessoa sem mexer no contrato feito,
conferência do modelo —, acesso por setor, telas e biblioteca), `tests/Unit/NumeroPorExtensoTest.php` e
`tests/Feature/SignatureContractAiReviewTest.php` (pedido à API por HTTP falso, erros traduzidos, revisão guardada
e reaproveitada, só a Gerência, trechos anexados). `tests/Feature/SignatureContractBaseModelsTest.php` preenche cada modelo-base e exige zero problemas no
`problems()` (variável inexistente, remissão quebrada ou digitada, termo parecido) e testa o comando.
`tests/Feature/SignatureContractKioskTest.php` cobre o tablet
(entrada, decisão, edição do texto e revisão pelo Claude com trechos anexados). Nenhum teste chama a API de verdade.
Esquema por `Tests\Concerns\CreatesContractSchema` (inclui `sectors` e o presidente de teste).
`ContractRecipients` e `DirectorAreaService` são trocados no container (consultam `users`, conexão mysql).

```
php -d memory_limit=1G vendor/bin/phpunit --filter "SignatureContractTest|SignatureContractAiReviewTest|NumeroPorExtensoTest"
```
