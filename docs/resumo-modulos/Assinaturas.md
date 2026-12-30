# Assinaturas — resumo para quem vai mexer

Documentação completa (regras, garantias, configuração, modo sem HTTPS): [docs/funcionalidades/assinatura-eletronica.md](../funcionalidades/assinatura-eletronica.md).
Guia do usuário: dentro do sistema, em **Assinaturas → Guia** (`resources/views/signature/guide/content.blade.php`
gera a página e o PDF — mudou o fluxo, mude o guia).



## Tablet separado em arquivos, em pé e deitado (11/11/2026)

`resources/views/quiosque/index.blade.php` (era 2.450 linhas) virou o esqueleto:

- `quiosque/telas/` — `balcao` (espera com o leitor, código, formulário, documento, identidade,
  aceite, traço, foto, conclusão), `menores` e `diretoria` (um ou outro, pelo modo) e `avisos` (os
  diálogos).
- `quiosque/js/` — `nucleo` + (`menores` ou `diretoria`) + `inicio` formam UMA IIFE, como antes,
  em partes. Fica no Blade (e não no Vite, como o `/kiosk` dos freelancers) porque os
  complementos usam as variáveis do núcleo. Não escreva a diretiva verbatim com arroba dentro de
  um comentário Blade: ela é lida antes dos comentários e despeja a página como texto.
- `resources/css/quiosque.css` (Vite) — paleta do rebrand e a faixa da caneta (`.q-band`,
  `--deep`/`--glow` = `--pen-ink`/`--pen-glow`) na barra de cima e na espera; leitor de QR num
  visor; área de assinatura pautada.
- **Em pé e deitado:** o desenho base é em pé; deitado (paisagem ≥ 880px) a espera põe a faixa à
  esquerda e o leitor à direita, CPF/código ao lado do teclado, câmera entre texto e botão, listas
  e perguntas em duas colunas. Altura baixa compacta teclas e botões.
- **Girar com a tela de desenho aberta** refaz o canvas no tamanho novo e pede o desenho de novo
  (antes o traço saía deformado e fora do dedo); no visto, a assinatura já confirmada fica.
- `tests/Feature/SignatureKioskPageTest.php` confere, nos dois modos, que todo `$('#id')` do JS
  existe na página.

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

Em Assinaturas: a lista abre com a faixa (total da lista e atalhos para Aguardando assinatura,
Aguardando revisão e Aguardando diretoria — sem contagem, a tela não conta por situação). Novo
documento: modelos em cartões (busca com mais de 6), PDF pronto em cartão tracejado, modelo
escolhido em cartão com "Trocar modelo". A tela do documento abre com a faixa de andamento (fase
Rascunho → Liberado → Assinado → Finalizado, "Assinado*" em revisão fica em Assinado; recusado,
cancelado e vencido marcam ✕ na fase em que pararam; N/M assinaturas) e "Quem assina" virou linha
do tempo (`sign-flow`: ordem, ✓ assinou, ✕ recusou/cancelou/venceu). `data-signer-card`,
`data-signer-status` e `data-signer-live` continuam no `<li>` (o acompanhamento ao vivo usa).

## Em uma frase

Assinatura eletrônica **avançada** (Lei 14.063/2020, sem ICP-Brasil) num **tablet do balcão**: o atendente
prepara e **congela** um documento no computador, gera um **QR de uso único** por signatário, o tablet
(`/assinatura/kiosk`, público) lê o QR, mostra o PDF, confere a identidade, colhe aceite, traço, visto e
foto; a fila monta o PDF final com **manifesto** e QR de validação pública (`/validar/{codigo}`).
Quem não vem ao balcão assina por um **link enviado por e-mail**, numa tela do site externo (Next.js,
o mesmo das reservas), sem login — ver "Assinatura remota" abaixo — ou pelo gov.br.

> **Não é o `/kiosk` dos freelancers.** Aquele tem login de operador (matrícula + PIN) e mora no módulo
> Freelancers (`app/Http/Controllers/Freelancer/KioskController.php`). O item "Assinatura (Tablet)" do menu
> de Freelancers é ele, não este módulo.

## Menu e permissões

Menu **Assinaturas** (`app/View/Navigation.php`): Documentos, Revisão, Modelos, Termo de Menores, Diretoria, Guia. (Contratos tem menu próprio desde 04/11/2026 — [Contratos.md](Contratos.md).)

**Cada documento num módulo só (14/12/2026):** documento gerado de contrato (`signature_documents.signature_contract_id`, `SignatureDocument::fromContracts()`) **não** aparece em Assinaturas › Documentos (`outsideContracts()`), e `signature-documents.*` de um documento de contrato redireciona (307, `RedirectContractDocument`) para `contract-signatures.*`. No tablet da diretoria, abas Documentos × Contratos (`module` no payload) e lote de uma aba só. Lista nova de documentos de Assinaturas: aplique `outsideContracts()`.

**Setor (29/12/2026):** o setor se soma à permissão. Régua em `App\Services\Signature\SignatureSectors`; toda consulta nova de documentos usa `SignatureDocument::visibleTo($user)` e de modelos `SignatureTemplate::usableBy($user)`; ato por documento passa pela `SignatureDocumentPolicy`. Modelo = um ou mais setores, pela raiz (`signature_template_sectors`); documento = um (`sector_id`), o de quem gerou; acesso total vê tudo; documento de contrato segue o contrato (`sector_id` nulo). Quem criar documento por código passa `sector_id`/`sector_name` ao `SignatureDocumentService::create` (sem formulário, `SignatureSectors::automatic`). Fora do recorte: lado de quem assina, diretoria, papel timbrado e telas do Termo de Menores.

| Permissão (`App\Authorization\Permissions`) | Uso |
|---|---|
| `assinatura.modelos` (`ASSINATURA_MODELOS`) | Modelos e papel timbrado |
| `assinatura.documentos` (`ASSINATURA_DOCUMENTOS`) | Criar, congelar, liberar, cancelar |
| `assinatura.consultar` (`ASSINATURA_CONSULTAR`) | Ver assinados e baixar PDF |
| `assinatura.evidencias` (`ASSINATURA_EVIDENCIAS`) | Ver foto e traço do signatário |
| `assinatura.revisar` (`ASSINATURA_REVISAR`) | Revisão interna: do dia seguinte em diante, só o que não acompanhou |
| `assinatura.revisar-coordenacao` (`ASSINATURA_REVISAR_COORDENACAO`) | Revisa antes do prazo e os próprios (dar só a coordenadores, em Setores) |
| `assinatura.termo-menores.gerenciar` (`ASSINATURA_TERMO_MENORES_GERENCIAR`) | Termo de Menores: cadastrar o termo de cada evento |
| `assinatura.termo-menores.parear` (`ASSINATURA_TERMO_MENORES_PAREAR`) | Termo de Menores: parear o tablet de autoatendimento |
| `assinatura.termo-menores.historico` (`ASSINATURA_TERMO_MENORES_HISTORICO`) | Termo de Menores: histórico (quem põe a pulseira) |
| `assinatura.termo-menores.emitir` (`ASSINATURA_TERMO_MENORES_EMITIR`) | Termo de Menores: emitir no balcão (documentos originais conferidos) |
| `assinatura.termo-menores.entrada` (`ASSINATURA_TERMO_MENORES_ENTRADA`) | Termo de Menores: parear o aparelho da entrada do evento (site) |
| `assinatura.diretoria` (`ASSINATURA_DIRETORIA`) | Diretoria: áreas, titulares e substitutos (escolher o diretor no documento é de `assinatura.documentos`) |
| `assinatura.contratos` (`ASSINATURA_CONTRATOS`) | Grupo **Contratos** desde 04/11/2026 (com `contratos.biblioteca` e `contratos.assinatura`) — ver [Contratos.md](Contratos.md) |

- Gates compostos em `AppServiceProvider`: `acessar-documentos-assinatura` (documentos **ou** consultar) e
  `acessar-guia-assinatura` (qualquer das três, mais o Termo de Menores), `acessar-termo-menores`
  (qualquer das cinco do Termo de Menores, desde 18/12/2026). O menu usa Gate, nunca método de model.
- O recorte fino por documento (editar só rascunho, ver evidência, baixar) é da `SignatureDocumentPolicy`.
- Permissão nova: só no catálogo (`CATALOG`); o `PermissionCatalogSeeder` cria no deploy, sem setor.
  (A migration `2026_09_22_120600` é histórica — não repita o padrão.)

## Rotas (`routes/web.php`)

| Prefixo / nome | Lado | Observação |
|---|---|---|
| `assinatura/documentos` → `signature-documents.*` | atendente (`auth`) | `novo`, `enviar` (PDF pronto), `associados` (busca) declaradas **antes** de `/{signatureDocument}` |
| `.../{doc}/congelar`, `cancelar`, `posicoes`, `pdf`, `arquivar` (POST arquiva, DELETE desarquiva) | atendente | `DocumentController` |
| `.../{doc}/status`, `signatarios/{s}/liberar`, `signatarios/{s}/via`, `liberacoes/{r}` (DELETE) | atendente | `ReleaseController`; `status` é polling (não há broadcasting) |
| `.../{doc}/govbr/preparar`, `.../{doc}/govbr` (POST), `.../{doc}/govbr/signatarios/{s}/convite`, `.../{doc}/govbr/{conferencia}/pdf` → `signature-documents.govbr.*` | atendente | `GovbrController`: aba **Assinatura gov.br** (`?aba=govbr`); preparar, enviar e convidar pedem `checkGovbr` (`assinatura.documentos`) |
| `assinatura/modelos` → `signature-templates.*` | `assinatura.modelos` | `PUT` cria **nova versão**; `importar-docx` converte e não grava; `{modelo}/word` (`docx`) baixa a base em Word gerada do texto; `{modelo}/vinculo` (`link-info`) devolve campos e partes do composto para o vínculo |
| `.../{doc}/conferencia/aprovar`, `devolver`, `corrigir` → `signature-documents.answers.*` (`approve`, `return`, `correct`) | atendente (`checkAnswers` = `assinatura.documentos`) | Conferência das respostas do tablet. `AnswerCheckController`, JSON |
| `assinatura/papel-timbrado` → `signature-layout.*` | `assinatura.modelos` | Cabeçalho/rodapé versionados |
| `assinatura/guia` → `signature-guide.*` | `acessar-guia-assinatura` | Página e PDF |
| `assinatura/kiosk` → `quiosque.*` | **público** | `consumir` (throttle 10/min) dá o cookie `lara_sign`; o resto passa pelo middleware `signature_kiosk` |
| `assinatura/kiosk/menores` → `quiosque.menores.*` | **público**, só tablet pareado | Termo de Menores no tablet: `parear` dá o cookie `lara_minor_device`; o resto passa por `signature_minor_device`; `documento` dá o `lara_sign` |
| `assinatura/termo-menores` → `minor-terms.*` | atendente | Termos (`gerenciar`), tablets (`parear`), histórico e foto (`historico`), balcão (`emitir`), aparelhos da entrada (`entrada`) |
| `api/termo-menores` → `api.termo-menores.*` | `api_token:termo-menores` (+ `login_token` no sócio, `minor_entry_device` na entrada) | Site Next.js: link fixo do evento e conferência na entrada |
| `/validar/{codigo}` → `signature.validate(.verify)` | **público** | Mostra pouco; PDF enviado só é hasheado e descartado |
| `assinatura/kiosk/diretoria` → `quiosque.diretoria.*` | **público** | `entrar` (matrícula + PIN → cookie `lara_director`), `pendentes` (pendentes + `signed`, cada item com `module` assinaturas/contratos desde 14/12/2026), `abrir/{signer}` (devolve o `lara_sign`), `lote/*` → `batch.*` (assinatura em lote), `sair`. `DirectorKioskController` |
| `assinatura/diretoria` → `signature-directors.*` | `assinatura.diretoria` | Áreas e mandatos. `DirectorAreaController` |
| `.../{doc}/signatarios/{s}/link-remoto` (POST), `.../{doc}/links-remotos/{link}` (DELETE) → `signature-documents.remote-link.*` | atendente (`release`) | Enviar e revogar o link de assinatura remota. `RemoteLinkController` |
| `/api/assinatura/remota/*` → `api.assinatura-remota.*` | **servidor do site** (token próprio) | `link`, `abrir` (token no corpo); `sessao`, `pdf`, `respostas`, `visualizado`, `identidade`, `assinar`, `recusar`, `encerrar` (header `X-Signature-Session`). `Api\RemoteSignatureApiController` |

`/quiosque` redireciona para `/assinatura/kiosk`; os **nomes** `quiosque.*` ficaram. Mudou rota → refaça o
`route:cache` (um nome que não resolve no menu derruba todas as telas).

## Listas do painel (21/10/2026)

- **Modelos:** abas **Ativos** / **Inativos** pelo endereço (`?aba=inativos`, `TemplateController::index`); a busca de
  cada aba é na página (`x-search-bar mode="client"`).
- **Documentos:** busca no servidor por `SignatureDocument::scopeSearch` — cada palavra (até 8) precisa casar em
  algum campo: título, nome do modelo, código de validação (pedaço), `created_by_name`, nome/e-mail do signatário;
  palavra só de dígitos e pontuação (≥ 3 dígitos) procura pedaço do CPF. Filtros: `status` (inclui `diretoria`),
  `modelo` (= `root_id`, todas as versões; `avulso` = `single_use`), `de`/`ate` (`created_at`, data inválida é
  ignorada) e `meus` (`created_by`). Teste: `SignatureDocumentSearchTest`.
- **Arquivar (28/10/2026):** botão na tela do documento (policy `hide` = `assinatura.documentos`) grava
  `hidden_at`/`hidden_by`/`hidden_by_name` e tira da lista padrão; filtro `arquivados=1` mostra só eles; "Desarquivar"
  limpa. **Só exibição**: sem status, sem trilha, documento aberto continua assinável. **Não é o `archived_at`** (cópia
  no FTP). `SignatureDocument::isHidden()`/`scopeHidden()`, rotas `signature-documents.hide`/`unhide`
  (`POST`/`DELETE .../{doc}/arquivar`), migration `2026_10_29_120000` (no `CreatesSignatureSchema`). Teste:
  `SignatureDocumentHideTest`.

## Ciclo de vida

```
documento:   draft → awaiting_signature → signed → finalized
                  ↘ canceled     ↘ refused     ↘ expired
solicitação: pending → consumed → completed
                    ↘ expired ↘ canceled ↘ superseded
signatário:  pending → signed | refused | canceled | expired
```

1. **Rascunho** (`SignatureDocumentService`): modelo + signatários (busca local em `members` e, por título,
   no MultiClubes via `SignatureMemberDirectory`; diretor; ou usuário do Lara — ver a seção dele) + dados dos campos. Ou **PDF pronto** (upload), cujas regras
   moram num modelo `single_use` criado junto.
2. **Congelar**: `body_snapshot` + PDF original + `original_sha256` + código de validação +
   `signature_layout_id`. Depois disso **nada se edita**; corrige-se cancelando e emitindo outro.
3. **Liberar** (`SignatureRequestService`): token de 64 chars, banco guarda só `sha256`, QR `LARA-SIGN:v1:<token>`,
   5 min para ler, 15 min de sessão. Regerar torna o anterior `superseded`. Um QR por signatário, **em qualquer ordem** (o painel tem "Quem vai assinar agora"; `releaseBlockReason` não olha a posição).
4. **Tablet** (`QuiosqueController` + `resources/views/quiosque/index.blade.php`, separado em `quiosque/telas` e `quiosque/js` desde 11/11/2026): formulário de perguntas
   (se houver) → leitura do PDF → identidade (`Cpf::matches`, 5 tentativas) → aceite (+ autorização de imagem
   se pede foto) → traço (≥ 30 pontos) → visto (se exigido) → foto (botão "Tirar foto" inicia a contagem de 3 s; não é
   automática; depois vem a **prévia**, com "Tirar nova foto" e "Usar esta foto" — só o "Usar" envia). Gravação numa
   transação só (`SignatureCaptureService`).
   **Toda etapa tem "Voltar" (26/10/2026):** identidade e aceite voltam ao documento (a identidade já conferida não é
   pedida de novo, `S.identidadeOk`), traço volta ao aceite, visto volta ao traço, foto volta ao visto (ou ao traço).
   No primeiro passo (formulário, ou documento sem formulário) voltar é **sair do documento**: confirmação
   (`#sheetSair`) e `quiosque.leave` — a liberação cai, o documento segue pendente (não é recusa). No balcão o
   atendente gera outro QR; na diretoria volta à lista.
5. **Finalizar** (job `FinalizeSignatureDocument`, idempotente): PDF final re-renderizado do mesmo snapshot,
   traços no lugar, manifesto, `final_sha256`. Depois `SendSignatureCopy` (e-mail) e `ArchiveSignatureDocument` (FTP).

**Sem `queue:work` o documento para em "Assinado"** — evidência gravada, mas sem PDF final.

## Conferência de identidade por código no e-mail

Opção `email` do modelo (`SignatureTemplate::IDENTITY_EMAIL`; enum migrado em `2026_10_11_100100`). O tablet chama
`quiosque.identity-code` ao abrir a etapa; `SignatureCaptureService::sendIdentityCode` gera 6 dígitos, grava **HMAC**
(app key + id da liberação) em `signature_requests.identity_code_*`, manda `SignatureIdentityCodeMail` **síncrono, na
transação** (falha → 503, nada contado). `confirmIdentity` aceita `codigo` nesse modo. 3 envios/liberação, 60 s entre
eles, validade `signature.identity_code_ttl_minutes`; mesmas 5 tentativas do CPF. Sem e-mail, o `freeze` trava. Endereço
nunca vai ao tablet; trilha `identity_code_sent` com e-mail mascarado (`App\Support\EmailMask`). Testes:
`SignatureIdentityEmailCodeTest`.

**"Não recebi o código" (13/11/2026):** `quiosque.identity-code-not-received` → `reportCodeNotReceived` (1º toque
reenvia; 2º, ou reenvio que falha + 1 toque, libera; conta em `identity_code_not_received`, evento
`identity_code_not_received`). Liberado (`SignatureRequest::identityFallbackAllowed`, `rules.identity_fallback` na
sessão do balcão), `quiosque.identity-document` (multipart `documento`) → `confirmIdentityByDocument`: anexo avulso
via `SignatureAttachmentService::storeIdentityFallback`, `identity_fallback_attachment_id` na liberação, evento
`identity_confirmed` com `modo = email_documento`; o manifesto descreve. Sem aprovação do atendente. Migration
`2026_11_13_100000`. O `api()` do tablet (`quiosque/js/nucleo`) aceita `FormData`.

## Anexos do documento

Identidade, comprovante: itens pedidos (rótulo + obrigatório) no **modelo** (`signature_templates.attachments`,
chave `mod_…`, versionado) e no **documento** (`signature_documents.attachment_requirements`, chave `doc_…`, passo
"Anexos" do formulário). Chave sai do rótulo em `SignatureAttachmentService::normalize`. O atendente envia na tela do
documento (`AttachmentController`, policy `attach` = `assinatura.documentos`); arquivos em `signature_attachments` +
disco privado `documents/{id}/anexos/`, com SHA-256.
- Rascunho: envia e remove. Aguardando assinatura e Assinado: só envia. Finalizado/encerrado: nada.
- **Vários arquivos de uma vez** (26/10/2026): o formulário manda `arquivos[]` (`multiple`, até
  `AttachmentController::MAX_FILES_PER_UPLOAD` = 10); cada arquivo vira um anexo próprio (hash e evento próprios) e um
  recusado não segura os outros (flash `warning` com o nome do arquivo). `arquivo` (um só) continua aceito.
- **Na tela do documento**, congelado, o cartão de anexos fica ACIMA do texto do documento; no rascunho, abaixo
  (26/10/2026).
- Assinatura remota: a própria pessoa envia pela tela do link e troca o que ela enviou; lá o obrigatório
  trava a assinatura — ver "Assinatura remota".
- Obrigatório trava a **conclusão** (não o `freeze`): `FinalizeSignatureDocument` sai cedo se
  `missingAttachments()` não está vazio, e o documento fica `signed`; o envio que completa a lista despacha o job.
- Tipo pelo conteúdo (`finfo`): PDF, JPG, PNG; `signature.attachments.max_kb`.
- Trilha `attachment_added`/`attachment_removed` **sem o nome do arquivo**. Manifesto e relatório gov.br imprimem o
  hash; FTP leva os arquivos ao lado do PDF; a via por e-mail **não** leva anexo.
- Índice composto com nome curto (`sig_attachments_doc_key_idx`): o automático passa de 64 caracteres no MySQL — o
  SQLite dos testes não pega isso.
- Testes: `SignatureAttachmentTest`.

## Assinatura pelo gov.br

Caminho para quem não vem ao balcão: o atendente **prepara** o documento para o gov.br, a pessoa assina o PDF
do Lara em `assinador.iti.br` e o devolve, e o atendente envia na aba **Assinatura gov.br**. Aprovado, o
envio **registra a assinatura** (signatário → `signed`, pela máquina de estados) e, com todos assinados, fecha
o documento: o PDF final é **o arquivo que voltou, byte a byte** — sem re-render (quebraria as assinaturas). O
manifesto vira um **relatório de validação em PDF à parte** (`report_path`/`report_sha256`,
`SignatureDocumentRenderer::govbrReport`, view `signature/pdf/govbr-report`), que segue o final na via (2º anexo),
no FTP (`… - relatorio gov.br.pdf`) e na tela (`?versao=relatorio`).

- **Um caminho por documento.** Preparado para o gov.br (`govbr_sent_at`), o tablet não libera mais
  (`SignatureSigner::releaseBlockReason`); com assinatura no tablet, o gov.br não é aceito
  (`SignatureDocument::govbrBlockReason`, que também barra documento com campo marcado para perguntar a quem assina
  — `signerFields()` do documento). **Modelo com visto NÃO barra** (desde 20/10/2026): ver o próximo item.
- **Preparar** (`GovbrCheckService::prepare`): aplica a data automática (refaz original + hash), prazo de
  `signature.govbr.ttl_days`, cancela QR vivo. Baixar o PDF **depois** de preparar.
- **Visto dispensado no gov.br:** modelo com visto, ao preparar, ganha `signature_documents.initials_waived_at`
  (`SignatureSigningDataService::waiveInitials`, evento `initials_waived`, original e hash refeitos sem a faixa).
  O modelo não muda. **Toda leitura do visto passa por `SignatureDocument::requiresInitials()`** (renderer/geometria,
  stamper, captura, payload do tablet) — nunca `template->requires_initials` direto (o `MinorTermFields` valida o
  modelo, e esse fica). Relatório gov.br e `/validar` mostram "Visto dispensado". Migration `2026_10_20_120000`.
- **Concluir** (`GovbrCheckService::conclude`), tudo ou nada: documento preparado; assinado sobre o original;
  quem já assinou pelo gov.br continua no arquivo (o próximo assina o arquivo do anterior). **Ordem livre**, mas um de
  cada vez: dois assinando o mesmo arquivo em paralelo → o segundo é recusado pela regra anterior. O motivo de não
  concluir fica em `signature_govbr_checks.conclusion` e aparece na aba.
- **Convite por e-mail** (`GovbrInviteService`, um botão por pendente na aba, qualquer ordem — salvo o diretor, que
  espera quem é de fora da diretoria): PDF a assinar anexado
  (`SignatureDocument::govbrFileToSign` — original, ou o arquivo do anterior) + passo a passo. **Sem link**: o Lara
  não é acessível de fora. **O arquivo assinado NÃO volta por e-mail** (decisão do usuário, 26/10/2026): o texto diz
  "Entregue esse arquivo ao atendimento do clube", e o atendente o envia na aba. O `Reply-To` (atendente que
  enviou) ficou só para dúvidas; o parâmetro `replyGoesToAttendant` do mailable saiu. E-mail **síncrono, dentro da transação** (falhou → nada registrado). `signature_govbr_invites`
  só registra para quem/quando/por quem. A migration `2026_10_10_100300` tirou da homologação as colunas do link e
  o valor `signer` do enum da trilha (uma versão anterior tinha link público).
- `signed_at` = hora declarada na assinatura do gov.br; `signature_signers.govbr_check_id` diz que foi pelo
  gov.br; `signature_documents.govbr_check_id` aponta o arquivo final (o `FinalizeSignatureDocument` o confere
  contra o hash da conferência).

- `app/Services/Signature/Govbr/GovbrSignatureValidator.php` — o núcleo. "É este documento" = o arquivo
  **começa byte a byte** pelo `original` ou `final` do Lara (o gov.br só acrescenta, atualização incremental);
  "pessoa certa" = CPF do otherName `2.16.76.1.3.1` (posições 8–18 dos 45 dígitos) igual ao de um signatário,
  certificado subindo até uma raiz do repositório — `resources/certs/govbr/cadeia-govbr.pem` (vence 2033) ou
  `resources/certs/icp-brasil/raizes-icp-brasil.pem` (v5…v13; v5 vence 2029) —, validade na hora da assinatura
  **e** na da conferência. O resultado diz o tipo: `kind` = `govbr` (avançada) ou `icp-brasil` (qualificada,
  e-CPF assinado no programa do certificado e devolvido pela mesma aba). Elo que falta: AIA
  (`PkiRepository::issuers`). Hora: `signingTime` ou, sem ele, `/M` do dicionário (`declaredTime`).
- **Revogação** (por assinatura, chave `revogacao`): `Pki\RevocationChecker` confere cada elo na LCR declarada,
  assinada pela AC de cima e em vigor. Na lista → **reprova** (qualquer data). Indisponível → `null`
  (não reprova), salvo `SIGNATURE_PKI_REVOCATION_REQUIRED`. LCR guardada em `signature/pki/lcr/` até o
  `nextUpdate`; `signature:crl` (hora em hora + deploy) renova. A do gov.br tem ~71 mil séries:
  `CertificateRevocationList` indexa com cursor (não troque por `Asn1::children`, passa de 50 MB).
- `Asn1.php` — leitor **BER**: o CMS do gov.br tem comprimento indefinido; não troque por leitor DER nem
  corte os zeros do `/Contents`.
- `GovbrCheckService` grava arquivo (também os recusados) + conferência + evento; o evento não leva nome nem CPF.
- Recusa e "não concluiu" voltam como flash `warning` ("Atenção"), não `error` (que manda procurar a TI).
- Testes: `SignatureGovbrCheckTest` (conferência), `SignatureGovbrSigningTest` (conclusão), `SignatureGovbrInviteTest`
  (convite) e `SignatureGovbrFinalizationTest` (relatório e entrega), com AC de teste. Rode com
  `php -d memory_limit=1G vendor/bin/phpunit --filter Signature` (o `artisan test` não passa o limite ao subprocesso)
  (`Tests\Concerns\BuildsGovbrSignedPdf`). As amostras reais ficam fora do git (`storage/app/govbr-amostras/`,
  com o inspetor da Fase 0) — têm CPF real.
- Não há API do gov.br envolvida: ela é só para órgão público. A rede da conferência é só LCR e AIA
  (`SIGNATURE_PKI_NETWORK=false` desliga; a suíte roda desligada pelo `phpunit.xml` — teste que precisa
  liga a config e usa `Http::fake` + `preventStrayRequests`). Testes: `SignatureGovbrRevocationTest`.
- Helper de testes ampliado (`BuildsGovbrSignedPdf`): `icpConfiaEm`, `govbrAcIntermediaria`, `govbrLcr`
  (LCR assinada pela AC de teste), extensões no certificado (LCR/AIA) e `govbrAssina(..., $semAtributos, $cadeia)`.

## Lacre do clube (e-CNPJ) + carimbo de tempo

- `SIGNATURE_PADES_ENABLED`: `FinalizeSignatureDocument` passa pelo `SignaturePdfSealer` o final do tablet,
  o final do gov.br **e** o relatório. `final_sha256` = arquivo lacrado; o `/validar` também aceita o arquivo
  da conferência gov.br sem lacre.
- `Pki\PdfSignatureWriter`: assinatura por **atualização incremental** (só xref clássica, sem criptografia),
  campo invisível na 1ª página. Preserva as assinaturas do gov.br (DocMDP `/P 2` permite). Conferido com
  pyHanko em 08/10/2026 nas amostras reais.
- `Pki\TimestampClient`: RFC 3161 na ACT (`SIGNATURE_TSA_*`); o token entra como atributo NÃO assinado.
  Confere resumo, nonce e assinatura do carimbo.
- Falha alto (sem .pfx, senha, vencido, ACT fora) → o job tenta de novo. `php artisan signature:seal-check`
  confere tudo sem finalizar nada. Evento `finalized`: `lacrado`, `carimbo_de_tempo`.
- Testes: `SignaturePdfSealTest` (ACT de teste que lê o pedido e devolve carimbo assinado).
- **Não use a marca/selo ICP-Brasil** em tela, PDF ou e-mail: o selo é só de sistema homologado no ITI
  (DOC-ICP-10, item 4), e o Lara não é. Diga "certificado ICP-Brasil", nunca "homologado".

## Peças

| Arquivo | Papel |
|---|---|
| `app/Services/Signature/SignatureStateMachine.php` | **Única** porta de mudança de status; valida o caminho e grava o evento na mesma transação. Nunca faça `update(['status' => …])`. |
| `SignatureAuditor.php` | Trilha `signature_audit_events` encadeada por hash, só inserção; `verify()` confere a cadeia. |
| `SignatureDocumentService.php` | Criar/editar rascunho, título padrão (`titleFor`), congelar. |
| `SignatureRequestService.php` | Emitir/consumir/cancelar QR e código digitado; sessão do tablet. |
| `SignatureCaptureService.php` | Identidade, aceite, traço, visto, foto, recusa (`refuse`, comum ao tablet e ao link remoto). Recusa assinar com formulário pendente. Documento de contrato recusado chama `ContractService::signatureRefused` depois do commit (05/11/2026): presidente ou contratada devolvem o contrato para revisão — ver [Contratos.md](Contratos.md). |
| `RemoteSignatureService.php` | Assinatura remota por link — ver a seção dela. |
| `SignatureSigningDataService.php` | Respostas do signatário e data automática (`signing_data`); refaz PDF e hash antes da leitura. |
| `SignatureDocumentRenderer.php` | HTML do documento a partir do snapshot; resolve `[[campos]]`, posiciona assinaturas por parte (`placeSignatures`). Fonte única do que o tablet mostra e do que o PDF imprime. |
| `SignatureFieldTypes.php` | Tipos de campo: validação, forma canônica, formatação. Único lugar que sabe o que é CPF/CNPJ válido. |
| `DocxTemplateImporter.php` | `.docx` → `body_html` + campos (`[[Rótulo]]`, `[[assinatura: Parte]]`). |
| `DocxTemplateExporter.php` | O caminho de volta (28/10/2026): `body_html` → `.docx` ("Baixar Word" no modelo e em Revisar). Feito para reimportar com as **mesmas chaves** (`[[Rótulo]]` só se `keyFor(rótulo)` = chave; senão `[[chave]]`), porque o formulário casa campos e partes pela chave. XML pelo `App\Support\DocxWriter` (compartilhado com o `ContractDocxExporter`). Teste de ida e volta: `SignatureTemplateDocxExportTest`. |
| `SignaturePdfStamper.php` | Carimba por cima do PDF enviado pronto (FPDI): validação, vistos, assinaturas, folha final. |
| `SignaturePdfSealer.php` | Lacre PAdES com o e-CNPJ do clube + carimbo de tempo (ver seção acima). |
| `Pki/*` | `Certificates`, `CertificateRevocationList`, `PkiRepository`, `RevocationChecker`, `TimestampClient`, `PdfSignatureWriter`, `Der`. |
| `SignaturePageGeometry.php` | Margens, cabeçalho, rodapé e faixa do visto — CSS e desenho do visto leem daqui. |
| `SignatureArchiver.php` + `App\Support\ArchivePath` | Cópia no FTP: tipo → pessoa, nome com data e código. |
| `SignatureQrCode.php` | QR do manifesto no servidor (`bacon/bacon-qr-code`). |
| `SignatureValidationLink.php` | Para onde apontam o QR, o rodapé, a linha carimbada e o botão da via: ITI no final lacrado ou do gov.br; `/validar` no resto. |
| `Govbr/GovbrSignatureValidator.php`, `Govbr/GovbrCheckService.php`, `Govbr/GovbrInviteService.php`, `Govbr/Asn1.php` | Assinatura pelo gov.br — ver a seção acima. |
| `app/Http/Middleware/EnsureSignatureKioskSession.php` | Alias `signature_kiosk`: resolve o cookie, confere prazo, amarra ao documento (outro id → 403 + evento). |
| Models | `SignatureTemplate` (versionado por linha), `SignatureDocument`, `SignatureSigner`, `SignatureRequest`, `SignatureEvidence`, `SignatureAuditEvent` (recusa update/delete com exceção), `SignatureLayout` (versionado), `SignatureGovbrCheck` (conferências gov.br), `SignatureDirectorArea` e `SignatureDirectorAreaHolder` (Assinatura Diretoria). |
| `Directors/DirectorAreaService.php`, `Directors/DirectorKioskService.php` | Assinatura Diretoria — ver a seção dela. |
| Exceções | `InvalidSignatureTransitionException`, `SignatureDocumentLockedException`, `SignatureFormException`, `SignatureSessionException`. |
| Views | `resources/views/signature/` (`documents`, `templates`, `layout`, `guide`, `pdf`, `validate`). Os passos do formulário são só apresentação (`documents/partials/steps.blade.php`). |
| `config/signature.php` | Prazos, mínimos de pontos, disco, flags (arquivo FTP, modo sem HTTPS, e-mail). Variáveis no `.env.example`. |

## Regras que costumam pegar

- **Imutabilidade:** congelado não muda; modelo e papel timbrado revisados criam linha nova — o documento
  aponta para a linha exata. Não reescreva snapshot nem linhas antigas.
- **Hash do que foi lido:** `original_sha256` pode mudar após o congelamento só por data automática (na
  leitura do QR) e respostas do formulário — sempre **antes** da leitura e com evento
  (`signing_date_set`, `form_answered`). Na primeira assinatura `signingDataIsOpen()` fecha.
- **O servidor decide:** CPF nunca vai à tela; imagem conferida pelos bytes; motivo de foto ausente é lista
  fechada (`camera_unavailable`) e só vale com a flag ligada; foto sem `photo_consent` → 422.
- **Hora é sempre do servidor**; o tablet não guarda nada (`localStorage`/`IndexedDB` proibidos).
- **Encerramento da sessão do tablet** (`SignatureRequestService::complete`) grava `session_completed`
  ("Atendimento no tablet encerrado"). Até 08/10/2026 gravava `qr_consumed`, e o manifesto mostrava "QR lido
  pelo tablet" depois de "Assinado". Documentos antigos ficam assim (trilha só-inserção).
- **Hash no manifesto ≠ hash do PDF:** o manifesto imprime o `original_sha256` (antes das assinaturas). O hash
  que um validador (ITI) mostra é o do arquivo final (`final_sha256`, "impressão digital da via assinada" no
  `/validar`) — um PDF não pode trazer o próprio hash. O manifesto diz isso desde 08/10/2026.
- **Trilha não vaza dado:** eventos guardam chaves respondidas, nunca valores; CPF mascarado no manifesto e
  na validação; nome de quem gerou documento/QR é retrato (`created_by_name`).
- **Disco privado:** `SIGNATURE_DISK` nunca `public`/`placar`; imagens e PDFs servidos por rota com policy.
- **Validação pública:** código inexistente e rascunho respondem igual ("não encontrado").
- **PDF pronto:** posição da assinatura é fração da página (0–1); editar signatários do rascunho apaga as
  posições; PDF com object/xref streams é recusado (limite da FPDI livre).
- **QR do atendente:** fundo `bg-white` fixo e cores fixas no `QRCode` (`partials/release.blade.php`). Não troque
  por token do tema (`bg-surface`): no escuro o código fica ilegível para a câmera. `SignatureReleaseQrThemeTest` trava isso.
- **WhatsApp não entrega a via** de propósito (a Poli responde 200 sem entregar). Não ligue sem confirmação real.
- **"Sem conferência" (`IDENTITY_NONE`)**: o tablet pula a etapa de identidade, e o `SignatureCaptureService::capture`
  confirma a liberação do balcão ali mesmo (evento `identity_confirmed`, `modo = none`). Até 21/10/2026 a assinatura
  parava em "Confirme a identidade" (documento 31 de produção). O remoto nunca usa `none` (exige CPF completo).
  Teste: `test_modelo_sem_conferencia_assina_sem_a_etapa_de_identidade`.
- **Visto** é desenhado via `page_script` do dompdf, fora do manifesto — por isso o PDF final com visto é
  montado duas vezes.

## Comandos e agenda (`routes/console.php`)

- `signature:expire` — a cada minuto: QR não lido, sessão parada, documento esquecido (7 dias; o que só espera a
  diretoria perde o prazo em vez de expirar; contrato nunca expira, desde 30/12/2026).
- `signature:reactivate-expired` — manual (13/11/2026): reabre os expirados nos últimos `--days` (4); sem `--force`
  só lista; `--contracts-only`. Única saída de `expired` na `SignatureStateMachine` (evento `reactivated`).
- Prazos: `SignatureDeadlineService` (`forFreeze`, `forGovbr`, `dropIfOpenEnded`, `reactivate`); há prazo ou não: `SignatureDocument::noDeadlineReason()` (contrato = sem prazo); config
  `document_ttl_days` (7), `govbr.ttl_days` (7), `remote.link_ttl_days` (7).
- `signature:archive` — de hora em hora: reenvia cópias pendentes ao FTP; `--testar` só confere a conexão; `--organizar-contratos` move as cópias antigas de contrato para `Lara/Contratos/CONTRATADA`.
  Desligado por padrão (`SIGNATURE_ARCHIVE_ENABLED=false`).
- `signature:crl` — de hora em hora e no deploy: renova as LCR (gov.br + as já consultadas); `--forcar`.
- `signature:seal-check` — manual: certificado do lacre e carimbo de teste na ACT.
- `SignatureTemplateSeeder` — 3 modelos iniciais, idempotente, **fora** do `DatabaseSeeder` de propósito.

## Testes

- Feature: `tests/Feature/Signature*Test.php` (QR, sessão do tablet, captura, congelamento, finalização,
  validação, upload de PDF, partes/visto/papel timbrado, formulário, importação .docx, arquivo, via, guia,
  acesso ao painel, sem HTTPS, busca de associado). Unit: `SignatureStateMachineTest`, `SignatureAuditChainTest`,
  `SignatureFieldTypesTest`.
- Esquema pelo trait `Tests\Concerns\CreatesSignatureSchema` (aplica as migrations reais do módulo);
  usuário por `Tests\Concerns\MocksSignatureUser`. Nenhuma tabela do módulo tem FK para `users`
  (o model `User` fixa a conexão `mysql`).
- **Sem `RefreshDatabase`.** Antes de rodar, confira o isolamento SQLite do `phpunit.xml`. Rode só o módulo:
  `php -d memory_limit=1G vendor/bin/phpunit --filter '/^(?!.*SignatureContractAiReviewTest).*Signature/'`
  e o `SignatureContractAiReviewTest` à parte — o `ContractAiReviewer` chama `set_time_limit(120)`, e o
  processo inteiro morre 120 s depois ("Maximum execution time"). O `SignatureContractKioskTest` também
  passa pelo revisor (09/11/2026): exclua-o do filtro e rode à parte.

## Ao adicionar algo

- Novo status ou transição → `SignatureStateMachine` (mapa de caminhos) + evento de auditoria + teste Unit.
- Novo tipo de campo → `SignatureFieldTypes` (e o palpite por nome na importação do Word).
- Nova evidência → coluna em `signature_evidences`, gravação no `SignatureCaptureService` (mesma transação),
  linha no manifesto (`resources/views/signature/pdf/manifest.blade.php`) e na trilha.
- Nova config → `config/signature.php` + `.env.example` + tabela "Configuração" da doc completa.
- Sempre: doc completa, guia do usuário e este resumo.

## Modelos de exemplo

`php artisan db:seed --class=SignatureExampleTemplatesSeeder` cria 7 modelos "[Exemplo] …" (campos obrigatórios/opcionais com pergunta pronta para o tablet — a marcação é no documento —, anexos, partes+visto, código por e-mail, gov.br). Idempotente, recusado em produção, fora do deploy.

## Sem local do atendimento (08/10/2026)

- O campo `location` saiu de todo o circuito (formulário, request, service, tela, manifesto, `/validar`,
  `config('signature.location')`, `SIGNATURE_LOCATION`). Migration `2026_10_11_100200` derruba a coluna. Não recrie.
- O que identifica o atendimento são os usuários: `signature_documents.created_by_name` ("Gerado por" na tela,
  no manifesto, no relatório gov.br e no `/validar`), `signature_requests.created_by_name` (QR),
  `signature_govbr_invites.sent_by_name` (convite) e, no reenvio da via, `SendSignatureCopy($id, $userId, $userName)`
  grava `actor_type = user` e `payload.reenvio_pedido_por` no evento `copy_sent`.

## Falhas ao salvar no tablet (08/10/2026)

- `api()` do quiosque: erro de rede vira "Sem resposta do servidor…"; resposta não-ok sem `error` no JSON vira
  "Falha na comunicação com o servidor (código N)". Respostas do Lara sempre levam `error` (SignatureSessionException).
- `SignatureCaptureService::capture` confere o retorno de cada `put` (disco `local` tem `throw => false`): falhou →
  apaga o já gravado, `Log::error` e `SignatureSessionException(…, 500)`. Teste: `test_evidencia_que_nao_grava_recusa_a_assinatura`.

## Quem responde cada campo é do documento (08/10/2026)

- O modelo NÃO marca mais "perguntar a quem assina": declara os campos (+ `question` opcional). No preenchimento,
  cada campo tem "Perguntar ao signatário" (`ask_signer[]` no form) → `signature_documents.signer_field_keys`.
- Leia sempre do documento: `$document->fieldDefinitions()/attendantFields()/signerFields()/automaticFields()`.
  No modelo só existem `manualFields()` e `automaticFields()`. `SignatureDocumentRenderer::body($document)` e
  `missingVariables($document)` recebem o documento.
- Migration `2026_10_11_100300` backfill: documentos existentes herdam o `ask_signer` legado do JSON do modelo.
- Efeito: qualquer modelo pode ir ao gov.br, se o atendente não marcar nenhum campo para o tablet (o visto, se houver, é dispensado no documento ao preparar — 20/10/2026).
- **Campo restrito ao atendente (29/10/2026):** `attendant_only` na variável do modelo ("Só o atendente
  responde"). Sem a caixa no documento, marca forçada recusada no `StoreSignatureDocumentRequest`, e
  `fieldDefinitions()` nunca o marca `ask_signer` (vale para o remoto). Teste: `SignatureLinkedTemplateTest`.
- **Título do campo na web = pergunta do tablet (13/10/2026):** `field.blade.php` mostra `$campo['question']`
  (que já cai no rótulo quando está em branco — `SignatureTemplate`); o rótulo vai miúdo embaixo só se for
  diferente. Não volte a mostrar o rótulo como título. `data-fill-label` segue com o rótulo (palpite do dado).

## Contrato da reserva de espaço social (01/12/2026)

Espaços Sociais usa um modelo daqui como contrato da locação: o grupo social (ou o espaço) escolhe
o modelo, e a reserva gera o documento **em rascunho** com os campos de chave conhecida
preenchidos (`socio_nome`, `espaco`, `data_evento`, `valor_total`… — lista em
`App\Services\Social\SocialContractService::DATA_FIELDS`) e o sócio como signatário. Detalhes em
[Espaços Sociais.md](Espaços%20Sociais.md) e `docs/funcionalidades/espacos-sociais.md`.

- O documento é comum (sem flag própria); a ligação mora em `social_bookings.signature_document_id`.
- **Gancho na `SignatureStateMachine::documentTo`**: indo para `signed`, depois do commit, chama
  `SocialContractService::documentSigned` (marca o "Contrato ok" da reserva). Mesmo desenho do
  gancho de Contratos; falha só vai ao log. Não tire ao mexer na máquina de estados.
- Modelo com chave nova para a reserva: a chave precisa estar em `DATA_FIELDS`. Renomear a chave
  de um campo num modelo usado por reserva faz o campo deixar de vir preenchido.
- As telas de Assinaturas não consultam `social_bookings` (a suíte daqui roda sem a tabela).

## Modelo vinculado (29/10/2026)

"Quem assina X assina também Y", num sentido só. Y entra **no mesmo PDF** de X, em página nova; o
traço único sai no lugar de cada parte. Doc completa: seção "Modelo vinculado" de `assinatura-eletronica.md`.

- **Decisões do usuário:** mesmo PDF (não documento separado); campos ligados no ato de vincular, **mesmo
  com chaves diferentes** (tipo igual); partes de Y ligadas a uma de X, a todos, ou **somadas** como parte
  nova; Y entra **sempre** (sem olhar se a pessoa já assinou Y antes).
- `signature_templates.linked_templates` (JSON, versionado): `[{root_id, fields: {chaveY: chaveX|null},
  parties: {parteY|_todos: parteX|_todos|_nova}}]`. Validado em `StoreSignatureTemplateRequest::validateLinks`
  (ciclo, tipo, a si mesmo, inativo). Tela: seção **Modelos exigidos junto** do `templates/partials/form`
  (JS puro; opções refeitas a cada mudança nos campos/partes de X).
- `LinkedTemplateComposer` monta um `SignatureTemplate` **composto em memória** (`composite = true`,
  `saving` recusa; `composedParts`, `compositionProblems`). `SignatureTemplate::composed($versoes)`.
- `signature_documents.linked_templates` = raiz ⇒ versão, gravado no `create`. **Leia regra do documento
  SEMPRE por `SignatureDocument::effectiveTemplate()`** (renderer, captura, congelamento, sessão do tablet,
  revisão, manifesto, `SignatureSigner::requiresPhoto`). `template` direto só para nome/versão de X.
- `SignatureTemplate::inUse()` também conta documento que levou o modelo por vínculo (LIKE na raiz).
- Migration `2026_10_30_100000` (no `CreatesSignatureSchema`). Teste: `SignatureLinkedTemplateTest`.

## Conferência das respostas no tablet (29/10/2026)

Balcão + documento com pergunta ao signatário: o atendente confere as respostas antes da assinatura.
Doc completa: seção "Conferência das respostas pelo atendente" de `assinatura-eletronica.md`.

- **Decisões do usuário:** todo documento com pergunta (sem opção no modelo); ao vivo, campo a campo;
  atendente aprova, devolve com observação ou corrige (corrigir já aprova); fora: remoto, Diretoria,
  Termo de Menores.
- `SignatureAnswerCheckService`: `requiredFor`/`documentRequires`, `status` (filling|pending|returned|approved),
  `saveDraft` (só `Cache`, chave por liberação), `approve`/`giveBack`/`correct`, `assertApproved` (chamado
  no `SignatureCaptureService::capture`), `kioskPayload` (chave `answer_check` no `sessionPayload`, **só
  fora do remoto**) e `panelPayload` (chave `answer_check` no `ReleaseController::status`).
- A aprovação vale para o `document_sha256` dela: resposta mudada = original novo = conferência de novo.
- `signature_answer_checks` (só inserção, `user_name` retrato). Eventos `answers_approved`,
  `answers_returned` (sem a observação), `form_corrected` (`SignatureSigningDataService::correct`, só chaves).
- Tablet: rota `quiosque.answers-draft`; aceite travado (`#aguardaConferencia`); devolvido volta ao
  formulário com `#avisoConferencia`; `pdf_version` novo sem ser envio próprio = correção do atendente
  (releitura). Batimento mais velho que o último envio é ignorado (`S.respondidoEm`).
- Painel: `documents/partials/answer-check.blade.php` dentro do cartão do QR; ouve o evento
  `signature:status` que o polling do `release.blade.php` dispara.
- Migration `2026_10_30_100100` (no `CreatesSignatureSchema`). Teste: `SignatureAnswerCheckTest`.
- Não muda a API do site: nenhum prompt novo de API (ver `docs/prompts/NextJS/`).
- **05/11/2026 (documento 131):** resposta dada pelo link remoto mostrava o cartão "Aguardando a sua conferência"
  e aceitava aprovar/corrigir. Agora, sem liberação do balcão viva, `panelPayload` devolve null e `assertCanAct`
  dá 409 quando o último `form_answered` veio de `link_email`/`matricula_pin` (`answeredAtCounter`). Respondeu
  pelo link e foi ao balcão: a conferência vale. Teste `test_resposta_pelo_link_remoto_nao_mostra_cartao_nem_aceita_conferencia`.

## Throttle por rota (08/10/2026)

- `throttle:N,M` é contado POR ROTA (`App\Http\Middleware\ThrottleRequestsPerRoute`, alias em `bootstrap/app.php`).
  Antes, um contador só por IP/usuário: o batimento do tablet (`/sessao` a cada 5 s) estourava o `/assinar` (10/min) → 429.
  Ao criar rota nova com polling, o limite dela não afeta mais as outras.

## Tamanho do traço no PDF (08/10/2026)

- `SignatureDocumentRenderer::signatureImages()` devolve `{src, width, height}`: PNG recortado (`PngTrimmer`) e
  encaixado em 280×100px (`SIGNATURE_BOX_*`); `signature-area.blade.php` põe o tamanho no `style`. Antes era a tela
  inteira com `height: 68px` (traço minúsculo). O PDF enviado pronto (`SignaturePdfStamper`) já recortava.

## Revisão interna (08/10/2026)

- `SignatureReviewService` (`blockReason`, `review`), `SignatureReview` (tabela `signature_reviews`),
  `signature_documents.review_status` (null|ok|issues) + `reviewed_at`, `signature_templates.review_items`.
- Regras: só `finalized`; a partir de `finalized_at`+1 dia 00:00; não quem acompanhou (`involvedUserIds()`: criador,
  QR, convite e conferência gov.br). `assinatura.revisar-coordenacao` dispensa as duas e grava `early`/`own`.
- "ok" exige todos os itens; "issues" exige observação e mantém na fila; "ok" encerra. Evento `reviewed` sem a observação.
- **"Pendente envio de anexo" (30/10/2026):** também só de exibição. `statusLabel()` mostra isso, em amarelo, para
  `signed` com `missingAttachments()` (`awaitsAttachments()`). O filtro "Assinado" da lista traz os dois casos.
- **`Assinado*` (30/10/2026):** só de exibição. No banco segue `finalized` (via, arquivamento e fila dependem dele).
  `statusLabel()` mostra `Assinado*` enquanto `awaitsReview()`, e "Finalizado" depois da revisão "ok", no termo de
  menores e no contrato (`skipsReview()`). Filtro da lista: `?status=aguardando-revisao` (`scopeAwaitingReview`) e `?status=finalized` (`scopeReviewSettled`).
  Frase com a situação usa `statusLabelInline()`. Regra nova sobre "concluído" pergunta ao status, não ao rótulo.
- Fila `GET assinatura/revisao` (`ReviewController@index`), registro `POST .../{doc}/revisao` (aba `?aba=revisao`).
  Quem revisa vê o documento (`viewAny` inclui as duas permissões). Teste: `SignatureReviewTest`.

## Termo de Menores (08/10/2026)

Autorização de entrada de menor em evento, assinada pelo **próprio sócio** num tablet de autoatendimento.
Doc completa: [docs/funcionalidades/termo-de-menores.md](../funcionalidades/termo-de-menores.md).

- **Tablet:** `/assinatura/kiosk/menores` = a MESMA view `quiosque.index` com `$modo = 'menores'`. Telas
  novas em `quiosque/telas/menores` + `quiosque/js/menores` (incluídos dentro do `@verbatim`/IIFE com
  `@endverbatim … @verbatim`). Ganchos no JS do quiosque, todos atrás de `CFG.menores`: `prefixoEntrada`/
  `rotaEntrada`/`aoEntrar` (no modo menores o QR PAREIA o tablet), `identity_confirmed` pula a identidade,
  via automática, `menoresTelaVerde` no sucesso, `menoresDepoisDoAtendimento` no fim. O balcão não muda.
- **Fluxo** (`MinorTerms\MinorTermService`): título → pai ou mãe (titular ou cônjuge 18+) → CPF **completo**
  (RateLimiter por tablet+título, 5/15 min) → filhos e filhas menores do título (`MinorTermRules`; parentesco
  do MultiClubes é em relação ao titular, ids em `signature.minor_terms.parentages`) → `createDocument`
  (exige `relationship` = `pai`|`mae`, declarado na tela; vai para `[[parentesco_responsavel]]` e
  `responsible_relationship`):
  `SignatureDocumentService::create` + `freeze` + `SignatureMinorAuthorization` + `issue` →
  `SignatureRequestService::consumeIssued` (novo; abre a sessão sem QR) → `identity_confirmed_at` +
  evento `identity_confirmed` (`modo = cpf_autoatendimento`). Estado do fluxo em `Cache`, chave por tablet,
  só ids; MultiClubes relido a cada passo.
- **Resposta de sessão comum:** trait `Signature\Concerns\RespondsWithKioskSession` (saiu do
  `QuiosqueController`): `sessionPayload` (agora com `rules.identity_confirmed`), cookie `lara_sign`.
- **Pareamento:** `KioskDeviceService` + `SignatureKioskDevice` (QR `LARA-PAIR:v1:`, 5 min, uso único;
  cookie `lara_minor_device` 12 h, path `/assinatura/kiosk/menores`; só hashes no banco). Middleware
  `EnsureMinorTermDevice` (alias `signature_minor_device`) → 401 `device_unpaired`.
- **Termo do evento:** `SignatureMinorTerm` (raiz do modelo + `starts_on`/`ends_on`, um ativo por vez —
  `overlapping()`); o documento usa `currentTemplate()`. Modelo validado por
  `MinorTermFields::templateProblems` (campos Texto com as chaves do importador de Word, sem campo
  obrigatório órfão, foto obrigatória, sem código por e-mail, sem visto, sem partes). Dado ausente e
  pulado = "não informado" (`MinorTermFields::data`).
- **Autorizado** = documento `signed`/`finalized` (`SignatureMinorAuthorization::scopeAuthorized`).
  Gerar de novo para o mesmo menor/termo cancela o documento aberto anterior.
- **Fora da revisão:** `SignatureDocument::isMinorTerm()` em `awaitsReview`, `reviewStatusLabel`,
  `SignatureReviewService::blockReason`; `ReviewController` filtra com `whereDoesntHave('minorAuthorization')`.
  Por isso a migration nova entrou no `CreatesSignatureSchema` (sem ela a fila de revisão quebra nos testes).
- **MultiClubes:** `MinorTerms\MinorTermMemberDirectory::title()` — lança `MinorTermDirectoryUnavailable`
  (não devolve vazio como a busca do atendente). Nos testes, substitua no container.
- **Modelo do OKTOBERPET 2026:** `MinorTermTemplateSeeder` (idempotente, fora do deploy).
- Testes: `SignatureMinorTermKioskTest`, `SignatureMinorTermPanelTest`, `Unit\MinorTermRulesTest`.

### Termo de Menores: balcão, site, acompanhante e entrada (18/12/2026)

Só **pai ou mãe** assina. Origens (`SignatureMinorAuthorization::origin`): `tablet`, `balcao`, `site_socio`,
`site_declarado`. Tipo (`kind`): `responsavel` ou `acompanhante` (o pai/mãe autoriza outro adulto; duas
assinaturas no mesmo documento: pai/mãe = `ROLE_GUARDIAN`, acompanhante = `ROLE_SIGNER`).

- **Emissão única fora do tablet:** `MinorTerms\MinorTermIssuer::issue` (balcão e site). Identidade do menor
  em `minor_key` (`mc:<id>`, `cpf:<cpf>` ou `nb:<hash nome|nascimento>`), "já autorizado" = 409, documento
  aberto do mesmo menor é cancelado (assim se troca o acompanhante). Formulário declarado exige os anexos
  `documento_responsavel` e `documento_menor` (`attachment_requirements`); o do acompanhante
  (`documento_acompanhante`) entra quando ele assina na entrada.
- **Termo do evento:** `companion_template_id` (modelo com `[[nome_acompanhante]]`, validado por
  `MinorTermFields::companionTemplateProblems`), `online_enabled`, `online_code` (fixo, gerado uma vez),
  `online_opens_on`. Link = `SIGNATURE_REMOTE_SITE_URL` + `/termo-menores/{codigo}`.
- **Site (Next.js):** `MinorTermOnlineService` + `Api\MinorTermOnlineApiController`, sócio pelo `login_token`
  (só titular/cônjuge pai/mãe), declarado com código de 6 dígitos por e-mail (cache, 15 min, 5 tentativas).
  Assinatura pelo link remoto: `RemoteSignatureService::issueForMinorTerm` (o painel continua sem mandar link
  de termo de menores).
- **Comprovante:** `receipt_code` (8 caracteres, QR `LARA-TM:<codigo>`) por e-mail quando o pai/mãe assina
  fora do tablet — gancho em `SignatureStateMachine::signerTo` → `MinorTermReceiptService::signerSigned`.
- **Entrada do evento (no site):** aparelho `SignatureKioskDevice` com `kind = entrada`, pareado em
  `minor-terms.entry-devices` (QR com a URL do site + `#LARA-PAIR:v1:`), header `X-Entry-Device`, middleware
  `minor_entry_device`. Operador por nome + CPF digitados (`operator_name`/`operator_cpf`). `MinorTermEntryService`:
  buscar, cartão com anexos paginados e fotos (proxy), **Conferido** (`checked_*`, evento
  `minor_entry_checked`) e colher o acompanhante (`startCompanion` → link remoto na hora).
- **API:** `/api/termo-menores/*`, escopo `termo-menores` (`ApiScopes::TERMO_MENORES`), rate limiters
  `minor-term-online`, `minor-term-online-code`, `minor-term-entry`. Prompt do site:
  `docs/prompts/NextJS/termo-menores-site-prompt.md`.
- **Permissões novas:** `assinatura.termo-menores.emitir` (balcão) e `assinatura.termo-menores.entrada`
  (parear o aparelho da entrada).
- Teste: `SignatureMinorTermOnlineTest`.
## Assinatura Diretoria (20/10/2026)

Diretor do clube assina no tablet do balcão entrando com **matrícula + PIN do Lara** e vê a lista dos documentos
pendentes dele. Doc completa: seção "Assinatura Diretoria" de `docs/funcionalidades/assinatura-eletronica.md`.

- **Áreas e mandatos:** `SignatureDirectorArea` (`signature_director_areas`) e `SignatureDirectorAreaHolder`
  (`signature_director_area_holders`, `role` = `primary`|`substitute`, vigente = `ended_at` nulo; titular novo
  encerra o anterior; não se edita nem apaga). Regras em `Services\Signature\Directors\DirectorAreaService`
  (elegível = ativo + matrícula + setor Diretoria via `User::isDirector()`; CPF de `users.cpf` ou do funcionário).
  `users.cpf` se edita em **Usuários → Editar/Novo** (`UserController::cpfRules`: só dígitos, válido, único) —
  campo criado em 21/10/2026; antes não havia tela que gravasse a coluna. Teste: `UserCpfTest`.
- **Decisões do usuário:** login por **matrícula + PIN** (`users.pin`), não senha do painel nem `approval_password`;
  **sem ordem**; identidade = PIN (sem CPF/código), **foto sempre obrigatória** (`SignatureSigner::requiresPhoto`);
  e-mail de aviso **sem link**; **o atendente escolhe a pessoa (titular ou substituto) ao criar o documento** —
  o original imprime nome e CPF dela; se faltar, cancela e emite outro (não troque signatário de congelado).
- **No documento:** `signers[i][director]` = "área:usuário"; `StoreSignatureDocumentRequest::prepareForValidation`
  resolve no servidor (`DirectorAreaService::signerData`) e descarta nome/CPF/`user_id`/`director_*` do formulário.
  Signatário ganha `user_id`, `director_area_id`, retrato `director_area_name`/`director_role`, `director_notified_at`
  (`isDirector()`, `directorLabel()`, `capacityLabel()`). O `role` continua `signer` (enum intocado).
  Nos DOCUMENTOS (PDF, manifesto, relatório, carimbo, visto) use `documentCapacityLabel()`: sem
  titular/substituto (05/11/2026); telas e e-mails seguem com `capacityLabel()`.
  Parte do modelo pode ter `director_area_id` (JSON `parties`): o formulário já traz o titular.
- **Congelar:** prazo do documento (`signature.document_ttl_days`) enquanto falta alguém de fora da diretoria; só
  diretoria = **sem prazo** (`SignatureDeadlineService`, 13/11/2026; `directors.ttl_days` saiu); job `NotifySignatureDirector` (fila, `afterCommit`) manda
  `SignatureDirectorPendingMail`, grava `director_notified_at` e o evento `director_notified`.
- **Tablet:** `DirectorKioskService` — limite por matrícula (`RateLimiter`, 15 min), sessão do diretor em `Cache`
  (hash do cookie `lara_director`), lista = pendentes do diretor, aguardando, no prazo e **sem `govbr_sent_at`**;
  `open` faz `issue` + `consumeIssued`, grava `identity_confirmed_at` e `signature_requests.identity_method =
  matricula_pin` (o manifesto imprime "Matrícula e PIN do Lara" e "aberto pelo próprio diretor"). JS em
  `quiosque/telas/diretoria` + `quiosque/js/diretoria` (só no modo balcão; gancho `diretoriaDepoisDoAtendimento`
  em `encerraAtendimento`, `diretoriaAtiva()` nos textos).
- **Sem QR para diretor** (21/10/2026): `SignatureSigner::releaseBlockReason($directorLogin, $remote)` recusa liberar diretor
  pelo atendente; só a liberação com `identity_method = matricula_pin` (gravado na emissão:
  `SignatureRequestService::issue(..., $identityMethod)`) ou, desde 09/11/2026, `link_email` (link remoto) passa — na
  emissão, na leitura (`open`) e nos middlewares `EnsureSignatureKioskSession` e `EnsureSignatureRemoteSession`.
  `partials/release` tira o diretor da lista "Quem vai assinar agora"; `partials/remote` inclui o diretor.
- **Diretor por link (09/11/2026):** `RemoteSignatureService::blockReason` não barra mais o diretor. CPF completo e foto,
  como qualquer pessoa. A ordem da diretoria (abaixo) vale também para o link.
- **gov.br:** documento preparado sai da lista; o diretor assina pelo mecanismo do gov.br (CPF dele).
- **Diretoria depois de quem é de fora dela (26/10/2026):** com signatário não-diretor pendente, o documento NÃO chegou
  à diretoria — fora da lista do tablet (`pending` usa `SignatureDocument::scopeReleasedToDirectors`), não abre
  (`SignatureSigner::releaseBlockReason` diz de quem espera), sem e-mail de aviso, sem convite gov.br ao diretor
  (`GovbrInviteService::blockReason`) e fora do filtro "Aguardando diretoria". Fonte única:
  `SignatureDocument::pendingNonDirectors()` / `releasedToDirectors()`. O aviso: `NotifySignatureDirector::forReleased`
  (no `freeze` e no fim de cada `capture` de não-diretor que não fechou o documento); o job também confere e sai
  sem marcar nada se ainda falta alguém. Painel: o cartão do diretor diz "Vai para a diretoria depois da assinatura de…".
  **Só no módulo Assinaturas** (09/11/2026): documento de contrato (`isContract()`) não tem ordem —
  `pendingNonDirectors()` volta vazio e `scopeReleasedToDirectors` deixa passar quem tem `contract`.
- **Ciência de quem já assinou (09/11/2026):** a sessão (tablet, diretoria, API remota) e o lote trazem `signers`
  (`SignatureDocument::readerSigners`: nome, papel, `me`, `signed`, `signed_at`, `status` — sem CPF/contato). O PDF de
  leitura sai de `SignatureDocumentRenderer::readingPdf()`: o original enquanto ninguém assinou; depois, `MODE_PROGRESS`
  (traço, visto e data só de quem assinou, sem manifesto, não gravado). `pdf_version` não muda com assinatura de outro.
- **Assinatura em lote (26/10/2026):** na lista o diretor marca vários (só os sem perguntas a responder —
  `DirectorKioskService::batchable`; o visto não impede) e toca "Assinar selecionados": lê um por um ("Documento 1 de N"),
  um aceite, um traço, um visto (se algum pedir), uma foto, e o servidor grava **uma captura por documento** (mesmo
  `SignatureCaptureService::capture`, evento `signed` com `em_lote` = N; leitura com `em_lote` no `viewed`). Sem via
  por e-mail e sem recusa no lote (recusa é de um documento: abre-se sozinho). Rotas `quiosque.diretoria.batch.*`
  (`lote`, `lote/{signer}/pdf`, `lote/{signer}/visualizado`, `lote/assinar`, `lote/cancelar`), todas pelo cookie
  `lara_director` — sem `lara_sign` e sem batimento. Nada no cache: a liberação viva de cada documento é achada no
  banco (`batchRequest`: do diretor, `matricula_pin`, consumida, no prazo). Abrir é tudo-ou-nada (cancela o que abriu);
  assinar é documento a documento (o que falhar volta no resultado). Máximo `BATCH_MAX` = 20. Um marcado só = fluxo avulso.
- **Ler um por um é opcional (05/11/2026):** aberto o lote, a tela `tela-d-lote-ver` pergunta "Deseja ver cada
  documento individualmente?". Sim → leitura de sempre (rolar até o fim de cada um). Não → direto ao aceite;
  `lote/assinar` com `skip_reading: true`, sem `viewed`, e o `signed` de cada documento leva `leitura_dispensada: true`.
  JS em `quiosque/js/diretoria.blade.php` (`lotePergunta`, `S.lote.dispensou`). Teste
  `test_lote_assina_sem_ver_cada_documento_e_a_trilha_registra`.
- **"Já assinados" (26/10/2026):** aba na lista do tablet (`signedPayload`: últimos 90 dias, até 50) com a situação
  (falta quem, gerando via final, concluído, recusado…). Só leitura, sem PDF.
- **Painel:** tela Assinaturas → Diretoria (áreas, mandatos, histórico, pendentes de quem saiu do mandato); filtro
  "Aguardando diretoria" (`status=diretoria`) na lista de documentos; aviso no cartão do signatário-diretor.
- Config: `SIGNATURE_DIRECTOR_SESSION_MINUTES`, `SIGNATURE_DIRECTOR_MAX_LOGIN_ATTEMPTS`,
  `SIGNATURE_DIRECTOR_IDLE_SECONDS` (inatividade da lista no tablet; vai à tela como `CFG.diretoria.ociosoSegundos`).
- Testes: `SignatureDirectorTest` (usuários reais com `SharesSqliteWithUserConnection` + `MigratesAccessSchema`).

## Signatário "usuário do Lara" (09/11/2026)

Doc completa: seção de mesmo nome em `assinatura-eletronica.md`.

- **Decisões do usuário:** dados do cadastro do usuário (nunca do formulário); assina **pelo QR ou pelo link,
  como qualquer pessoa** (sem matrícula + PIN); qualquer usuário **ativo com CPF válido**; conta como **de fora
  da diretoria** (a diretoria espera por ele); a parte do modelo pode **fixar um usuário**.
- `LaraUserSignerService` (`search`, `optionsFor`, `signerData`, `ineligibilityReason`, `names`); rota
  `signature-documents.lara-users` (`GET assinatura/documentos/usuarios`, documentos **ou** `assinatura.modelos`).
- Documento: `signers[i][lara_user]`, resolvido em `StoreSignatureDocumentRequest::prepareForValidation`
  (diretor na mesma linha vence). Marca no signatário: **`user_id` sem `director_area_id`** →
  `SignatureSigner::isLaraUser()`. Sem migration. Não use `user_id !== null` como "é diretor": use `isDirector()`.
- Modelo: `parties[i][lara_user_id]`, validado em `StoreSignatureTemplateRequest`; `declaredParties()` devolve a chave.
- Telas: bloco "Usuário do Lara" em `signer-row` + JS do `form` (mesma trava de campos do diretor); parte do
  modelo com busca. Contratos não têm o tipo. API do site intocada.
- Teste: `SignatureLaraUserSignerTest`. O CPF/telefone do usuário são cadastrados no registro, no Perfil e em
  Usuários — ver [Usuários](Usu%C3%A1rios.md).

## Assinatura remota (21/10/2026)

Link por e-mail → tela de quem assina no **site externo** (Next.js na DMZ, o mesmo das reservas), sem
login. Doc completa: seção "Assinatura remota" de `docs/funcionalidades/assinatura-eletronica.md`.
Prompt do site: `docs/funcionalidades/assinatura-remota-prompt-site.md`. **Mudou a API → atualize o
prompt e gere um novo para o agente do site** (regra do CLAUDE.md).

- **Decisões do usuário:** CPF **completo** sempre (qualquer regra do modelo), 5 tentativas **no link**
  (somadas entre aberturas; a quinta bloqueia), link de **7 dias do envio** (era 72 h até 13/11/2026; reenvio = novo
  link com mais 7 dias, `remote.link_ttl_days`), **qualquer documento** (sem opção no
  modelo), **foto sempre obrigatória**. Diretoria e Termo de Menores fora. O Lara segue fechado: o
  navegador fala com o site; o servidor do site chama a API.
- `RemoteSignatureService`: `send` (substitui o anterior, estende `expires_at` do documento até o fim do
  link, e-mail síncrono na transação), `revoke`, `revokeForDocument` (chamado pelo
  `GovbrCheckService::prepare`), `resolve`/`summary` (página de entrada), `open` (emite **e** consome uma
  `SignatureRequest` com `identity_method = link_email` + `signature_remote_link_id`; sessão de
  `remote.session_minutes`; abrir de novo derruba a anterior), `confirmIdentity` (leva as tentativas ao
  link), `sign`/`refuse` (marcam o link `used`).
- **CPF antes do documento:** na API, `pdf`, `respostas`, `visualizado` e `anexos` pedem a identidade
  confirmada (409 `identity_required`). O tablet não tem essa trava (o atendente vê quem assina).
- **Anexos pela pessoa** (decisões do usuário, 21/10): `GET/POST /anexos`, `DELETE /anexos/{id}`.
  `SignatureAttachmentService::store(..., via: $request, context: ...)` grava
  `uploaded_by_signer_id` e o nome "Fulano (signatário, pelo link)"; `removeOwn` só para o que ela
  enviou e antes de assinar. **No remoto o obrigatório trava a assinatura**
  (`RemoteSignatureService::sign`, 409 `attachments_missing`); no balcão continua travando só a conclusão.
  `RemoteSignatureService::attachments()` monta a lista (vem também no estado da sessão, depois do CPF).
  Itens são do documento, não por signatário.
- Modelo `SignatureRemoteLink` (`signature_remote_links`, só o sha256 do token; vencido = `active` com
  `expires_at` passado, `isExpired()`), status `active|used|revoked|superseded|locked`.
- Ganchos no código comum, todos por `SignatureRequest::isRemote()`: `SignatureRequestService::issue`
  (não derruba o QR do tablet, sem evento `qr_issued`), `open` (sem a faixa de IP do clube, evento
  `remote_opened`), `SignatureCaptureService::confirmIdentity` (modo `full`, "peça um novo link"),
  `capture` (foto obrigatória, sem `camera_unavailable`), `SignatureSigner::requiresPhoto($via)`,
  `RespondsWithKioskSession::sessionPayload` (`pdf_url` nulo, `pdf_version`, `identity_check = full`),
  `EnsureSignatureKioskSession` (sessão remota não abre o tablet), manifesto (texto e origem "Link remoto").
- A recusa saiu do `QuiosqueController` para `SignatureCaptureService::refuse` (comum aos dois).
- API: middlewares `signature_remote_api` (Bearer: token gerenciado com escopo `assinatura-remota`
  desde 18/11/2026, ou o antigo `SIGNATURE_REMOTE_API_TOKEN` enquanto
  `SIGNATURE_REMOTE_LEGACY_TOKEN_ENABLED`; nunca o `API_TOKEN` nem o escopo `site`. Origem
  `SIGNATURE_REMOTE_ALLOWED_IPS`, contexto de quem assina de `X-Signer-Ip`/`X-Signer-User-Agent` —
  **nunca use `$request->ip()` nessa API**, é o do site) e `signature_remote_session`. Limitadores
  nomeados `signature-remote`/`signature-remote-open` por IP de quem assina + rota. Recusas
  `{error, reason}` (`SignatureRemoteLinkException::reason`).
- `App\Support\IpRange` (saiu do `SignatureRequestService`): faixas de IP do tablet e do site.
- Painel: cartão `partials/remote.blade.php`, só com `SIGNATURE_REMOTE_SITE_URL`; o status do
  acompanhamento leva `request.remote` ("Assinando a distância, pelo link"). Desde 30/10/2026, na volta do envio,
  o cartão mostra o link uma vez, com **Copiar link** (`SignatureRemoteLink::plainUrl`, flash `remote_link` cifrado).
  Não grave o token em claro para mostrar depois: o banco guarda só o hash de propósito.
- Config `signature.remote.*` e `SIGNATURE_REMOTE_*` no `.env.example`. Migration `2026_10_21_120000`
  (no `CreatesSignatureSchema`). Testes: `SignatureRemoteLinkTest`.

## Contratos (módulo próprio desde 04/11/2026)

Os contratos têm menu, permissões, guia e resumo próprios: [Contratos.md](Contratos.md). Continuam usando o
motor deste módulo: o documento de assinatura gerado na aprovação, o papel timbrado e a Diretoria (presidente).
A aba **Contratos › Assinaturas** reaproveita as telas e os controllers de documento por rotas
`contract-signatures.*`; por isso **as views de documento e os redirecionamentos usam
`App\Support\DocumentRoutes::route()`** e as rotas de um documento ficam na closure `$rotasDoDocumento`
(`routes/web.php`). Rota nova de documento: registre na closure e peça o nome pelo `DocumentRoutes`.
`SignatureDocumentPolicy` dá a quem tem `contratos.assinatura` (setor do contrato ou Gerência) os atos de
atendimento do documento de contrato.

## Pendências (atualizado em 09/10/2026)

Em aberto, por ordem de impacto. Ao resolver uma, tire daqui e atualize a doc completa.

Resolvidas em 08/10/2026: lacre instalado em produção (e-CNPJ A1 do clube, AC SAFEWEB RFB v5, `.pfx`
convertido do formato RC2 antigo e com a cadeia embutida, em `storage/certificates/clube.pfx`) e PDF
lacrado conferido no `validar.iti.gov.br`: "Assinatura aprovada", classificada como **assinatura
eletrônica qualificada**, sem queixa da falta de política ICP-Brasil (DOC-ICP-15).
Resolvida em 09/10/2026: QR, rodapé, linha carimbada e botão da via apontam para o `validar.iti.gov.br`
quando o PDF final é lacrado ou assinado pelo gov.br (`SignatureValidationLink`); o original segue no `/validar`.

| # | Pendência | Situação / o que fazer |
|---|---|---|
| 1 | **Carimbo de tempo (ACT) não contratado** | Decisão do usuário (08/10): seguir **só com o `.pfx` A1** por enquanto. O lacre sai sem carimbo, com a hora do servidor. Sem carimbo, depois que o A1 vencer (1 ano), um validador pode marcar o lacre como não verificável. Ao contratar uma ACT credenciada na ICP-Brasil (em geral a própria certificadora vende): preencher `SIGNATURE_TSA_URL`/`USER`/`PASSWORD`, `config:cache`, `signature:seal-check`. Não muda código |
| 2 | **Sem aviso de vencimento do A1** (e-CNPJ do clube vence em **21/07/2027**) | Vencido, a finalização **falha** (de propósito) e os documentos param em "Assinado". Falta um aviso com antecedência (ex.: o `signature:seal-check` agendado avisando 30 dias antes). Hoje: anotar a data que o `seal-check` mostra |
| 3 | **Âncoras com prazo** | Raiz ICP-Brasil v5 vence em **03/2029**; a cadeia do gov.br, em **06/2033**. Trocar ou acrescentar antes (`resources/certs/`) |
| 4 | **Flag `SIGNATURE_GOVBR_ENABLED`** (estava no plano do gov.br) | Não criada: pergunta em aberto ao usuário. Hoje a aba existe sempre |
| 5 | **Tablet → gov.br no mesmo documento** | Não feito. Seria viável com um PDF intermediário com os traços do tablet; hoje é proibido nos dois sentidos |
| 6 | **Teste de certificado vencido na hora da assinatura** | Fora da suíte: a extensão OpenSSL não emite certificado no passado |
| 7 | Retenção sem exclusão física; via por WhatsApp desligada | Conhecidos e de propósito (ver doc completa) |
