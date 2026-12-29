# Termo de Menores (autoatendimento, balcão, site e entrada dos eventos)

## O que é

A autorização de entrada de **menor de idade** nos eventos do Clube, assinada pelo **pai ou pela mãe**
— sem papel. Desde 18/12/2026 o termo chega por **quatro caminhos**, todos para um documento de
Assinaturas, e é **conferido na entrada** do evento pelo site:

| Origem (`origin`) | Onde | Quem | Como se confere quem assina |
|---|---|---|---|
| `tablet` | Tablet de autoatendimento no evento (rede interna) | Sócio: titular ou cônjuge → filho(a) do título | CPF completo, regra do MultiClubes |
| `site_socio` | Link fixo do evento no site Next.js, com o login do sócio | Sócio: titular ou cônjuge → filho(a) do título | Login do site + CPF completo na assinatura |
| `site_declarado` | Link fixo do evento no site, sem login | Quem não é sócio ou o sócio sem login, que **declara** ser pai ou mãe | Código no e-mail, CPF completo, **documento dele e do menor anexados** e conferidos na entrada |
| `balcao` | Assinaturas → Termo de Menores → **Balcão** | Qualquer pai ou mãe | O atendente confere os **originais** (com a filiação) antes de emitir |

E o termo pode ser de dois tipos (`kind`): **com o pai ou a mãe** (`responsavel`, uma assinatura) ou
**com acompanhante autorizado** (`acompanhante`): o pai ou a mãe autoriza o menor a vir com outro adulto
(um vizinho, uma amiga) e o documento tem **duas assinaturas** — a do pai/mãe (site ou balcão) e a do
acompanhante, **colhida na entrada do evento**, com o documento dele anexado. O acompanhante nunca é
oferecido no tablet.

O tablet continua exclusivo para **sócios**: quem assina e o menor são pessoas do **mesmo título** no
MultiClubes.

**Só pai e mãe (desde 18/12/2026).** O MultiClubes não diz quem é filho de quem — os campos de
filiação (`FatherName`, `MotherName`) estão vazios em quase todo menor. O parentesco de cada pessoa
(`dbo.Members.Parentage` → `dbo.Parentages`) é **em relação ao titular**. Por isso:

- **Pai ou mãe** = o **titular** ou o **cônjuge** (CONJUGE) do título, com 18 anos ou mais;
- **Menor** = **FILHO** ou **FILHA** do título, com menos de 18 anos;
- quem assina **declara** na tela "Sou o pai" ou "Sou a mãe" (sugerido pelo sexo do cadastro). A
  declaração vai para o termo (`[[parentesco_responsavel]]`) e para o histórico.

Neto, "ESPECIAL", irmão, filho adulto, pai ou mãe que não está no título como titular ou cônjuge: o
tablet não atende — a pessoa procura a organização do evento. Os ids dos parentescos ficam em
`signature.minor_terms.parentages` (267 cônjuge; 268 filho; 276 filha). Até 18/12/2026 valia qualquer
adulto do título com um sobrenome em comum com o menor; essa regra saiu.

Fica dentro do módulo de Assinaturas (menu **Assinaturas → Termo de Menores**). Cada termo assinado é
um documento comum do módulo — congelado, com hash, manifesto, trilha de auditoria, validação pública
(`/validar/{codigo}`), via por e-mail e cópia no servidor de arquivos (FTP). Ver
[Assinatura eletrônica](assinatura-eletronica.md).

## Para quem

| Quem | O que faz | Permissão |
|---|---|---|
| Organização do evento | Cadastra o termo do evento (modelos, vigência, link do site) | `assinatura.termo-menores.gerenciar` |
| Quem monta o tablet | Pareia o tablet (QR na tela do computador) | `assinatura.termo-menores.parear` |
| Quem atende no balcão | Confere os originais e emite o termo (desde 18/12/2026) | `assinatura.termo-menores.emitir` |
| Quem monta a entrada | Pareia o aparelho da entrada, que confere pelo site (desde 18/12/2026) | `assinatura.termo-menores.entrada` |
| Quem põe a pulseira | Consulta o histórico no Lara | `assinatura.termo-menores.historico` |
| Quem confere na entrada | Usa o aparelho pareado no site; se identifica por nome e CPF | — (aparelho pareado) |
| Pai ou mãe | Assina no tablet, no site ou no balcão | — |
| Acompanhante | Assina na entrada do evento | — |

As permissões nascem **sem setor** (o `PermissionCatalogSeeder` do deploy as cria); configure em
**Setores**. O item do menu aparece para quem tem qualquer uma das cinco (Gate `acessar-termo-menores`).
Liberar a assinatura do termo do balcão no tablet comum é da tela do documento (`assinatura.documentos`).

## Fluxo no tablet

```
título → pai ou mãe → CPF completo → [e-mail/RG que faltam] → "sou o pai / a mãe" + filho(a)
       → [CPF/RG que faltam] → leitura do termo → aceite + autorização de imagem → traço → foto → TELA VERDE
```

1. **Título** — o sócio digita o código do título (o mesmo do cadastro no app).
2. **Pai ou mãe** — a tela lista o **titular** e o **cônjuge** do título com **18 anos ou mais** na
   data. Toca no nome. Título sem nenhum dos dois maior de idade: o tablet recusa e manda procurar a
   organização do evento.
3. **CPF** — o CPF **completo** do responsável, conferido no servidor. 5 tentativas por título neste
   tablet a cada 15 minutos (recomeçar pelo título não zera); esgotou, o atendimento acaba.
4. **Dados que faltam do responsável** — se o MultiClubes não tem **e-mail** ou **RG**, o tablet pede.
   Dá para **pular**: o termo sai com "não informado" e, sem e-mail, sem via.
5. **Pai ou mãe + menor** — no alto da tela, **"Sou o pai" / "Sou a mãe"** (já marcado pelo sexo do
   cadastro; a pessoa confirma ou troca — sem marcar, o tablet não deixa escolher o menor). Abaixo, os
   **filhos e filhas** do título com **menos de 18 anos** (titular e cônjuge veem os mesmos). Quem já
   tem termo assinado neste evento aparece como **"Já autorizado ✓"** e não assina de novo — tocar
   nele só diz que está tudo certo. A declaração vale para os outros menores do mesmo atendimento.
6. **Dados que faltam do menor** — **CPF** ou **RG** vazios no MultiClubes: o tablet pede, dá para pular.
7. **Documento** — o servidor gera o documento com os dados do MultiClubes (e o que foi digitado),
   congela, libera e abre a sessão do tablet. **Um documento por menor.**
8. **Leitura, aceite, traço e foto** — as telas do quiosque de sempre. A identidade não é pedida de
   novo (o CPF completo já foi conferido no passo 3). A **foto é do responsável**. A via vai por e-mail
   **automaticamente** quando há e-mail.
9. **Tela verde** — "**Apresente ao Representante do Clube**", com nome e idade do menor, nome e foto do
   responsável, evento e hora. Só sai no toque:
   - **Autorizar outro menor** — volta à lista com o mesmo responsável, sem pedir o CPF de novo;
   - **Concluir** — volta ao início e esquece o atendimento.

Inatividade de **2 minutos** nas telas de antes do documento devolve o tablet ao início (o próximo
sócio não vê os nomes do anterior). Na tela verde, não — ela fica até alguém tocar.

## O termo do evento

**Assinaturas → Termo de Menores → Termos dos eventos.** Cada evento tem um termo: **nome** (aparece
no tablet, na tela verde e no histórico), **modelo** e **vigência** (do primeiro ao último dia,
inclusive — o período em que o tablet aceita termos novos). Desde 18/12/2026, também:

- **Modelo com acompanhante** (opcional): sem ele, o evento não oferece acompanhante (site e balcão
  oferecem só o termo com o pai ou a mãe).
- **Aceitar pelo site**: liga o **link fixo** do evento, `{SIGNATURE_REMOTE_SITE_URL}/termo-menores/{código}`.
  O código (10 caracteres) nasce na primeira vez que o site é ligado e **não muda** — pode ir para cartaz.
  **O link abre em** (opcional; em branco = primeiro dia do evento) e fecha no último dia. Sem o endereço
  do site configurado, o cadastro recusa ligar.

- **Um vigente por vez**: o cadastro recusa período que cruza o de outro termo ativo. Por isso o tablet
  nunca pergunta "qual evento".
- **Desativar** tira o termo do tablet antes do fim da vigência.
- O termo aponta para a **raiz** do modelo: revisar o modelo (Assinaturas → Modelos) durante o evento
  vale para os termos **seguintes**; os já assinados não mudam (são documentos congelados).
- Sem termo vigente, o tablet mostra "Não há termo de menores disponível hoje".

### O modelo

O texto do evento (nome, local, datas, portaria) fica escrito no **modelo**. As variáveis que o
autoatendimento preenche (todas do tipo **Texto**):

| Variável | Origem |
|---|---|
| `[[nome_responsavel]]` | `dbo.Members.Name` |
| `[[parentesco_responsavel]]` | "pai" ou "mãe", declarado no tablet (opcional no modelo, desde 18/12/2026) |
| `[[e_mail_responsavel]]` (ou `[[email_responsavel]]`) | `dbo.Members.Email`, ou o digitado no tablet |
| `[[cpf_responsavel]]` | `dbo.Members.DocumentUnmasked` (formatado) |
| `[[rg_responsavel]]` | `dbo.Members.Rg`, ou o digitado |
| `[[endereco_responsavel]]` | endereço do **título** (`dbo.Titles`: rua, número, complemento, bairro, cidade/UF, CEP) |
| `[[nome_menor]]` | `dbo.Members.Name` |
| `[[idade_menor]]` | calculada de `dbo.Members.BirthDate` na data |
| `[[cpf_menor]]` | `dbo.Members.DocumentUnmasked`, ou o digitado |
| `[[rg_menor]]` | `dbo.Members.Rg`, ou o digitado |

As chaves são as que o importador de Word gera a partir dos rótulos do termo em papel
(`[[NOME RESPONSAVEL]]` → `nome_responsavel`). Dado ausente e pulado sai como **"não informado"** — por
isso os campos precisam ser **Texto** (um tipo CPF ou e-mail apagaria esse texto). A data vai num campo
do tipo **"Data da assinatura"** (por extenso: "8 de outubro de 2026").

O cadastro do termo **recusa** modelo que: não tem `[[nome_responsavel]]` e `[[nome_menor]]`; tem um
desses campos com tipo diferente de Texto; tem campo **obrigatório** que ninguém preenche (não há
atendente); não exige foto; confere identidade por código no e-mail; exige visto; declara partes. A
tela mostra o motivo de cada modelo bloqueado (`MinorTermFields::templateProblems`).

**Modelo com acompanhante** (`MinorTermFields::companionTemplateProblems`): as mesmas regras, mais o
campo **`[[nome_acompanhante]]`** obrigatório (e `[[cpf_acompanhante]]` opcional). As duas assinaturas
(pai/mãe e acompanhante) saem no `[[assinatura]]`, sem partes.

| Variável (só no modelo com acompanhante) | Origem |
|---|---|
| `[[nome_acompanhante]]` | digitado por quem preenche (site ou balcão) |
| `[[cpf_acompanhante]]` | idem, formatado |

No termo do site e do balcão, as variáveis do responsável e do menor vêm do que foi **digitado** (no
site do sócio com login, do MultiClubes, como no tablet).

**Modelos prontos:** o do OKTOBERPET 2026, com o texto do termo em papel, e (desde 18/12/2026) o
**com acompanhante** (`Termo de Menores com acompanhante — OKTOBERPET 2026`):

```bash
php artisan db:seed --class=MinorTermTemplateSeeder
```

Idempotente (mesmo nome é mantido) e **fora do deploy**, como o `SignatureTemplateSeeder`. Para o
próximo evento, revise o texto em Assinaturas → Modelos ou crie outro modelo.

Desde 18/12/2026 o seeder escreve "Eu, [[nome_responsavel]], na qualidade de [[parentesco_responsavel]]
do menor abaixo" (antes: "nome do pai, da mãe, ou responsável legal"). Um modelo que já existe **não
muda** pelo seeder: inclua o campo `[[parentesco_responsavel]]` (tipo Texto, opcional) pela tela de
Modelos. Sem ele, o termo continua saindo, só não diz "pai" ou "mãe" no texto — a declaração fica no
histórico do mesmo jeito.

## Pareamento do tablet

O autoatendimento é rota pública (`/assinatura/kiosk/menores`) e **só responde a tablet pareado**.

1. No tablet, abra `/assinatura/kiosk/menores` — sem pareamento, ele mostra o leitor de QR.
2. No computador, **Assinaturas → Termo de Menores → Tablet → Gerar QR de pareamento** (nome do tablet
   opcional).
3. Aponte a câmera do tablet para o QR. A tela do computador confirma e o tablet vai para o início.

- O QR vale **5 minutos** e é de **uso único**; o banco guarda só o sha256.
- O tablet fica pareado por **12 horas** (cookie `lara_minor_device`, httpOnly, SameSite=Strict, só no
  caminho `/assinatura/kiosk/menores`; banco com o sha256). Depois disso, pareie de novo.
- **Desparear** na lista da mesma tela corta o tablet na requisição seguinte.
- No modo sem HTTPS (`SIGNATURE_MANUAL_CODE_ENABLED=true`), a tela mostra também um código de 8
  caracteres para digitar no tablet.
- A tela lista só os tablets (`signature_kiosk_devices.kind = tablet`); os aparelhos da entrada têm a
  tela deles.

## Balcão (desde 18/12/2026)

**Assinaturas → Termo de Menores → Balcão** (`assinatura.termo-menores.emitir`). Para quem não é sócio,
para o sócio que o tablet recusa (neto, enteado, filho sem cadastro, pai que não é titular nem cônjuge)
e para o termo com acompanhante.

1. O atendente confere os **documentos originais**: o documento com foto do pai ou da mãe e o do menor
   (certidão ou RG), que mostra a **filiação**. Sem marcar "Conferi os documentos originais", não emite.
2. Escolhe o termo (ativos e não encerrados — dá para adiantar o de um evento futuro), "o menor entra com
   o pai ou a mãe / um acompanhante" (só se o evento oferece), digita os dados (pai ou mãe, CPF, e-mail
   para o comprovante, título se for sócio; menor com nascimento; acompanhante com CPF).
3. **Gerar termo**: o documento sai congelado e a tela vai para o **documento** (ou volta ao Balcão, para
   quem não alcança Documentos). A assinatura do pai ou da mãe é **liberada no tablet do balcão** como
   qualquer documento. O acompanhante assina na entrada.

A trilha registra `minor_term_issued` com `documentos_originais_conferidos_por`; o histórico mostra
"Balcão — conferido por <atendente>". Não há anexo: os originais foram vistos no balcão.

## Link fixo no site (desde 18/12/2026)

O pai ou a mãe preenche **de casa**, pelo site Next.js (o mesmo das Reservas) — o Lara é só rede interna.
O site é quem fala com o Lara, pela API `/api/termo-menores/*` (escopo `termo-menores`); a assinatura é a
**assinatura remota** que já existe (`/api/assinatura/remota/*`, escopo `assinatura-remota`).

- **Sócio com login** (`site_socio`): quem entrou no site precisa ser o **titular ou o cônjuge**
  (maior de idade) do título da conta — a mesma regra do tablet. Escolhe um **filho ou filha menor** do
  título, diz se é o pai ou a mãe, e (se o evento oferece) se o menor vem com acompanhante. Os dados vêm
  do MultiClubes; sem e-mail no cadastro, a pessoa informa. Não pede anexo.
- **Formulário declarado** (`site_declarado`): para quem não é sócio, ou o sócio sem login (ou que o
  login recusa). 1) e-mail → **código de 6 números** (15 min, 5 tentativas; 3 pedidos por e-mail a cada
  15 min); 2) dados do pai ou da mãe (nome, CPF, RG, endereço, "sou o pai / a mãe") e do menor (nome,
  nascimento, CPF/RG opcionais), e do acompanhante se for o caso. Conferido o código, ele vale **1 hora**
  para autorizar outros filhos sem pedir de novo. O documento pede **dois anexos obrigatórios** —
  "Documento do pai ou da mãe (com foto)" e "Documento do menor (com a filiação)" — e a assinatura remota
  não deixa assinar sem eles. A **foto** é só de quem assina (a selfie da assinatura).
- Gerado o termo, o Lara devolve o `sign_token` e o site leva a pessoa direto para `/assinar/{token}`
  (CPF completo, anexos, leitura, traço, foto). O mesmo link vai por **e-mail**, para retomar se fechar a
  página. O painel **não** envia link de termo de menores (`RemoteSignatureService::blockReason`); o link
  sai só por `RemoteSignatureService::issueForMinorTerm`.

## Comprovante (desde 18/12/2026)

Quando o **pai ou a mãe assina** (site ou balcão), vai por e-mail o **comprovante**: o código de 8
caracteres e o **QR** (`LARA-TM:<código>`, desenhado em tabela HTML para aparecer em qualquer leitor de
e-mail). No termo com acompanhante, o e-mail avisa que falta a assinatura dele, na entrada. O tablet não
manda comprovante (a tela verde e a via já fazem esse papel); o termo do tablet também tem código, e a
entrada acha pelo nome. Ver `MinorTermReceiptService` (gancho em `SignatureStateMachine::signerTo`).

## Entrada do evento (desde 18/12/2026)

A conferência roda no **site** (`/termo-menores/entrada`), num celular ou tablet **pareado**:

1. **Pareamento** — Assinaturas → Termo de Menores → **Entrada** (`assinatura.termo-menores.entrada`) →
   Gerar QR. O QR é o endereço `{site}/termo-menores/entrada/parear#<segredo>` (o segredo vai depois do
   `#`, que nenhum servidor recebe); a tela mostra também um **código de 8 caracteres** para digitar.
   O aparelho fica pareado por `SIGNATURE_MINOR_DEVICE_TTL_HOURS` (12 h); "Desparear" corta na hora.
   Mesma tabela do tablet (`kind = entrada`): um não vale pelo outro.
2. **Quem opera** se identifica com **nome e CPF digitados** (sem conferir com usuário do Lara). Fica no
   aparelho e vai no "Conferido" e na trilha (o CPF, mascarado).
3. **Busca** — lê o QR do comprovante ou digita o código; ou busca por nome (menor, pai/mãe,
   acompanhante) ou CPF. Só no **evento de hoje**; termos cancelados, recusados e vencidos não aparecem.
4. **Cartão** — menor e idade, pai ou mãe ("Pai"/"Mãe"), origem, situação, a **foto** da assinatura e
   **cada anexo como uma página** (PDF de várias páginas, o site pagina dentro dele). CPF só mascarado.
5. **Conferido** — só termo **autorizado**; registra quem (operador) e quando, uma vez
   (`checked_at`, `checked_by_name`, `checked_by_cpf`). Trilha: `minor_entry_checked`.
6. **Colher assinatura do acompanhante** — termo com acompanhante, com o pai/mãe já assinado: o documento
   passa a pedir "Documento do acompanhante (com foto)" (**obrigatório**; foto na hora vale) e sai um link
   remoto sem e-mail; o aparelho abre a tela de assinatura ali mesmo (CPF completo do acompanhante,
   anexo, leitura, traço, foto). Assinado, o menor fica autorizado. Trilha: `minor_companion_started`.

Fotos e anexos saem da API com `Cache-Control: no-store`; o servidor do site repassa ao aparelho sem
guardar e nunca os publica como arquivo.

## Histórico

**Assinaturas → Termo de Menores → Histórico.** Para quem põe a pulseira, quando a tela verde já saiu:
cada cartão repete a tela verde (menor, idade, responsável com "(Pai)" ou "(Mãe)", foto do responsável,
evento, título, hora) e, desde 18/12/2026, a **origem** (tablet, balcão — conferido por, site), o
**acompanhante** (assina / assinou na entrada), o **comprovante** e o "Conferido na entrada por … em …".
Filtros: evento (padrão: o vigente, ou o mais recente), "Só os autorizados" / "Todos", e busca por
nome do menor, do responsável, do acompanhante, número do título ou código do comprovante. A foto é servida por rota
(`minor-terms.history.photo`), do disco privado, só para quem tem a permissão do histórico. "Abrir
documento" aparece para quem alcança a tela de documentos.

"Autorizado" = documento **Assinado** ou **Finalizado**. Termo recusado, expirado ou cancelado não conta.

## Regras que valem a pena saber

- **Fora da revisão interna.** `SignatureDocument::isMinorTerm()`: a fila de Revisão não lista, a aba
  diz "Não se aplica" e `SignatureReviewService::blockReason` recusa.
- **Gerado por:** `created_by_name = "Autoatendimento — <nome do tablet>"` (no manifesto, na tela e no
  `/validar`). Não há usuário: `created_by` fica nulo.
- **Signatário** com papel "Responsável legal" (`ROLE_GUARDIAN`), CPF e e-mail do responsável.
- **Trilha:** evento `self_service_started` (termo, tablet — sem nome nem CPF) e
  `identity_confirmed` com `modo = cpf_autoatendimento`. As tentativas de CPF erradas não têm documento
  ainda: vão para o log (`Termo de Menores: CPF do responsável não conferiu.`, sem o CPF).
- **Documento abandonado** (a pessoa saiu antes de assinar): ao gerar outro para o mesmo menor no mesmo
  termo — por qualquer caminho —, o anterior **em aberto** é **cancelado** ("Substituído…"). Os demais
  expiram pelo `signature:expire`. É assim também que se **troca o acompanhante**: um por termo; o termo
  novo cancela o que o acompanhante ainda não assinou.
- **Quem é "o mesmo menor"** (`minor_key`): `mc:<id do MultiClubes>`, senão `cpf:<CPF>`, senão
  `nb:<hash do nome + nascimento>` (`MinorTermIssuer::minorKey`). "Já autorizado" confere a chave **e** o
  CPF do menor — o sócio autorizado no tablet não ganha outro termo no balcão pelo CPF.
- **Termo com acompanhante só autoriza com as duas assinaturas**: até a do acompanhante, a situação é
  "Aguardando a assinatura do acompanhante (na entrada)". O acompanhante não pode ser o próprio pai/mãe
  nem o menor (CPF).
- **Nada do que o tablet digita volta ao MultiClubes.** E o que o MultiClubes já tem não é
  sobrescrito pelo tablet.
- **MultiClubes fora do ar** não vira "título não encontrado": o tablet diz que o cadastro não respondeu
  (503).
- **Estado do atendimento** (título, responsável confirmado) fica no **cache do servidor**, por tablet,
  só com ids — os dados são relidos do MultiClubes a cada passo. Morre com 10 minutos de inatividade ou
  no "Concluir".
- **Sem `queue:work`** o termo para em "Assinado" (sem PDF final nem via) — conta como autorizado mesmo
  assim.

## Configuração

`config/signature.php`, bloco `minor_terms`:

| Variável | Padrão | O que faz |
|---|---|---|
| `SIGNATURE_MINOR_DEVICE_TTL_HOURS` | `12` | Horas que o tablet fica pareado |
| `SIGNATURE_MINOR_PAIRING_TTL_SECONDS` | `300` | Validade do QR de pareamento |
| `SIGNATURE_MINOR_FLOW_TTL_MINUTES` | `10` | Inatividade que encerra o atendimento no servidor |
| `SIGNATURE_MINOR_MAX_CPF_ATTEMPTS` | `5` | Tentativas de CPF por título, por tablet, a cada 15 min |

A maioridade (18) é `minor_terms.adult_age`, sem variável de ambiente. Os parentescos aceitos,
`minor_terms.parentages` (`spouse` = cônjuge, `child` = filho e filha; ids de `dbo.Parentages`), também.

## Integrações

- **MultiClubes (SQL Server, `mc_sqlsrv`)** — só leitura: `dbo.Titles` (título ativo, fora dos tipos
  especiais, e o endereço) e `dbo.Members` (pessoas ativas do título, com `Parentage` e `Sex` —
  0 = masculino, 1 = feminino). Mesmo recorte do cadastro de
  sócio no app. Ver [Integrações](../integracoes.md#114-sql-server--multiclubes).

- **Site Next.js (desde 18/12/2026)** — API `/api/termo-menores/*` (abaixo) e a assinatura remota.
  Mudou essa API ou o fluxo, atualize esta página, `assinatura-remota-prompt-site.md` se tocar na
  assinatura, e gere o prompt para o agent do site em `docs/prompts/NextJS/` (o atual:
  [`termo-menores-site-prompt.md`](../prompts/NextJS/termo-menores-site-prompt.md)).

## API do site (`/api/termo-menores/*`)

Token com o escopo **`termo-menores`** (Administração › Integrações). O servidor do site repassa o IP e o
navegador de quem usa em `X-Signer-Ip` / `X-Signer-User-Agent`. Toda recusa é `{error, reason}`
(`not_found`, `conflict`, `invalid`, `forbidden`, `too_many_attempts`, `unavailable`, `device_unpaired`,
`operator_required`, `no_event`, `no_session`).

| Método e caminho | O que faz |
|---|---|
| `GET eventos/{codigo}` | A página do link: evento, `open`, `opens_on`, `companion_available`, anexos do declarado |
| `POST eventos/{codigo}/codigo` | `{email}` → manda o código; devolve `verification` (o site guarda) |
| `POST eventos/{codigo}/declarado` | `{verification, code, kind, responsible{…}, minor{…}, companion{…}}` → 201 `{receipt_code, sign_token, sign_url, attachments_required, companion_signs_at_entry}` |
| `GET eventos/{codigo}/socio` | Com `login_token` (header `Session`): o pai/mãe e os filhos menores do título |
| `POST eventos/{codigo}/socio` | `{minor_id, relationship, kind, companion?, email?, rg?, minor_cpf?, minor_rg?}` → 201 como o declarado |
| `POST entrada/parear` | `{payload}` (o endereço lido do QR) ou `{code}` → `{device_token}` |
| `GET entrada/estado` | Aparelho, operador e evento de hoje (header `X-Entry-Device` daqui em diante) |
| `POST entrada/operador` | `{name, cpf}` de quem opera |
| `GET entrada/buscar?q=` | QR/código do comprovante, CPF ou nome → linhas |
| `GET entrada/termos/{comprovante}` | O cartão completo, com `attachments[]` (uma página cada) |
| `GET entrada/termos/{comprovante}/foto/{responsavel\|acompanhante}` | A foto da assinatura (`no-store`) |
| `GET entrada/termos/{comprovante}/anexos/{id}` | O arquivo do anexo (`no-store`) |
| `POST entrada/termos/{comprovante}/conferir` | "Conferido" |
| `POST entrada/termos/{comprovante}/acompanhante` | 201 `{sign_token, sign_url}` — a assinatura do acompanhante |

Limites: `minor-term-online` (60/min por IP de quem usa + rota), `minor-term-online-code` (6/min — código
e pareamento), `minor-term-entry` (300/min por aparelho).

## Setor do termo (desde 29/12/2026)

Cada termo de evento tem um **Setor** (`signature_minor_terms.sector_id`), escolhido no cadastro. Os
documentos que ele gera (tablet, balcão e site) nascem com esse setor, e só ele os vê em Assinaturas ›
Documentos (Gerência, Diretoria e TI veem todos). Trocar o setor do termo vale para os próximos.
O cadastro dos termos, os tablets e o histórico seguem **por permissão**, sem recorte de setor: quem põe
a pulseira precisa ver todos os menores do evento. No histórico, "Abrir documento" só aparece para quem
alcança aquele documento.

## Histórico das decisões

- **29/12/2026** — o termo tem setor, que passa para os documentos gerados.

- **18/12/2026 (fase 1)** — só pai e mãe no tablet (titular/cônjuge → filho/filha), com declaração.
- **18/12/2026 (fases 2 a 7)** — balcão com conferência dos originais; link fixo do evento no site (sócio
  com login e declarado com código no e-mail e documentos anexados; foto só de quem assina); termo com
  acompanhante (duas assinaturas, a dele na entrada com documento anexado, foto na hora vale; um por
  termo; trocar cancela o que não assinou; nunca no tablet); conferência da entrada no site, em aparelho
  pareado, operador por nome e CPF digitados, anexos em páginas, fotos e anexos sem cache. O tablet de
  autoatendimento continua no Lara (rede interna).

## Referência técnica

| Camada | Arquivos |
|---|---|
| Migration | `2026_10_12_100000_create_signature_minor_terms` (`signature_minor_terms`, `signature_minor_authorizations`, `signature_kiosk_devices`); `2026_12_18_100000_add_relationship_to_signature_minor_authorizations` (`responsible_relationship`: `pai`/`mae`); `2026_12_18_110000_add_online_and_companion_to_signature_minor_terms` (modelo com acompanhante, link do site, `kind` e operador do aparelho, origem/tipo/chave/comprovante/conferência da autorização; ids do MultiClubes e título opcionais) |
| Models | `SignatureMinorTerm`, `SignatureMinorAuthorization`, `SignatureKioskDevice`; `SignatureDocument::minorAuthorization()` / `isMinorTerm()` |
| Services | `app/Services/Signature/MinorTerms/` — `MinorTermService` (tablet), `MinorTermIssuer` (balcão e site: gera, troca, "já autorizado"), `MinorTermOnlineService` (link fixo: sócio e declarado, código no e-mail), `MinorTermEntryService` (entrada), `MinorTermReceiptService` (comprovante), `MinorTermRules`, `MinorTermFields`, `MinorTermMemberDirectory` (MultiClubes), `KioskDeviceService` (pareamento do tablet e da entrada); `RemoteSignatureService::issueForMinorTerm` |
| Controllers | `MinorTermKioskController` (tablet), `MinorTermController` (computador: termos, tablet, balcão, entrada, histórico), `Api\MinorTermOnlineApiController`, `Api\MinorTermEntryApiController` (trait `Api\Concerns\RespondsToMinorTermApi`) |
| Middleware | `EnsureMinorTermDevice` (alias `signature_minor_device`), `EnsureMinorTermEntryDevice` (alias `minor_entry_device`) |
| Rotas | `quiosque.menores.*` (público, `/assinatura/kiosk/menores`), `minor-terms.*` (`/assinatura/termo-menores`, com `counter*` e `entry-devices*`), `api.termo-menores.*` (`/api/termo-menores`) |
| E-mails | `MinorTermEmailCodeMail` (código do declarado), `MinorTermReceiptMail` (comprovante); o link usa `SignatureRemoteLinkMail` |
| Telas | `resources/views/quiosque/index.blade.php` no modo `menores` + `quiosque/telas/menores` e `quiosque/js/menores`; `resources/views/signature/minor-terms/` (`counter`, `entry-devices`, `terms`, `edit`, `devices`, `history`) |
| Seeder | `MinorTermTemplateSeeder` (os dois modelos; fora do deploy) |
| Testes | `SignatureMinorTermKioskTest`, `SignatureMinorTermPanelTest`, `SignatureMinorTermOnlineTest` (site, entrada, balcão, cadastro), `Unit\MinorTermRulesTest` |
