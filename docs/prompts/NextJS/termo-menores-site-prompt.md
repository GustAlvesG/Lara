# Prompt para o agent do site (Next.js): Termo de Menores — link fixo do evento e entrada

> Sistema externo: **NextJS** (o site das Reservas, Torneios e Ingressos, que já hospeda a assinatura
> remota em `/assinar/{token}`).
> Origem: O Lara, 18/12/2026. Contrato do código: `App\Http\Controllers\Api\MinorTermOnlineApiController`
> e `MinorTermEntryApiController` (rotas `api.termo-menores.*`). Documentação do Lara:
> `docs/funcionalidades/termo-de-menores.md`.
> Pré-requisito: a área de assinatura remota (`/assinar/{token}`, prompt
> `docs/funcionalidades/assinatura-remota-prompt-site.md`) já funcionando.

---

Você vai construir duas áreas novas no site, as duas para o **Termo de Menores** dos eventos do clube
(a autorização para um menor de idade entrar num evento). O back-end é O Lara: ele decide todas as
regras, gera o documento e guarda tudo. Aqui só ficam a interface e a integração. **Nenhuma regra é
decidida no site**: idade, quem pode assinar, prazos, tentativas e mensagens vêm da API.

1. **O link fixo do evento**: `/termo-menores/{codigo}`. O pai ou a mãe, de casa, preenche o termo e
   assina.
2. **A entrada do evento**: `/termo-menores/entrada`. Um celular ou tablet da equipe, pareado por QR,
   confere os termos na porta e colhe a assinatura do acompanhante.

## Restrições não negociáveis

- **Só o servidor do site fala com O Lara.** O navegador nunca recebe o token nem o endereço do Lara (o
  Lara fica na rede interna). Use rotas do servidor (route handlers / server actions) como proxy.
- **Token novo**: `LARA_MINOR_TERMS_API_TOKEN`, gerado pela TI em Administração › Integrações com o
  escopo **`termo-menores`**. Ele vai em `Authorization: Bearer …` em toda chamada a
  `/api/termo-menores/*`. A assinatura continua com o `LARA_SIGNATURE_API_TOKEN` (escopo
  `assinatura-remota`) em `/api/assinatura/remota/*`. Não reaproveite o token geral do site.
- Em **toda** chamada, repasse o IP e o navegador de quem usa: `X-Signer-Ip` e `X-Signer-User-Agent`
  (como na assinatura remota). Os limites de tentativa do Lara são por esse IP.
- **Nada de dado pessoal na URL, em log, em analytics, em cache ou em armazenamento do navegador**: CPF,
  nomes, fotos, anexos, `verification`, `sign_token`, `device_token`. Respostas com dados pessoais
  saem do seu servidor com `Cache-Control: no-store` e as páginas com `noindex`.
- **Fotos e anexos da entrada nunca viram arquivo público.** O servidor do site busca na API do Lara e
  repassa ao navegador na mesma requisição, sem gravar em disco nem em cache, com `no-store`.
- Toda recusa do Lara é `{error, reason}` com o status HTTP. Mostre `error` (já vem pronto em
  português). Use `reason` para decidir a tela: `not_found`, `conflict`, `invalid`, `forbidden`,
  `too_many_attempts`, `unavailable`, `no_session`, `device_unpaired`, `operator_required`, `no_event`.
  Erros de validação de campo vêm no formato do Laravel (`422` com `errors.{campo}`).

## 1. O link fixo do evento — `/termo-menores/{codigo}`

O clube divulga um endereço por evento (por exemplo `https://site/termo-menores/k7m2xq9pab`). O
`{codigo}` são 4 a 16 letras/números; repasse como está.

### Página de entrada

`GET /api/termo-menores/eventos/{codigo}` →

```json
{
  "event": {"name": "OKTOBERPET 2026", "starts_on": "2026-07-10", "ends_on": "2026-07-12", "period_label": "10/07/2026 a 12/07/2026"},
  "open": true,
  "opens_on": "2026-07-01",
  "companion_available": true,
  "declared_attachments": [
    {"key": "documento_responsavel", "label": "Documento do pai ou da mãe (com foto)"},
    {"key": "documento_menor", "label": "Documento do menor (com a filiação)"}
  ],
  "adult_age": 18,
  "server_time": "…"
}
```

- `404 not_found`: "link não encontrado".
- `open: false`: mostre o nome do evento e "o termo abre no site em `opens_on`" (ou "não está mais
  aberto", se `opens_on` já passou). Não mostre formulário.
- Aberto: explique em poucas linhas que **só o pai ou a mãe** preenche, e ofereça dois caminhos:
  **"Sou sócio — entrar com meu login"** e **"Não sou sócio / não tenho login"**.
- Se `companion_available`, mostre a pergunta **"O menor vai com quem?"** — "com o pai ou a mãe" ou "com
  outro adulto (acompanhante)". Explique o acompanhante: o pai ou a mãe autoriza um adulto (vizinho,
  amiga) e **ele assina na entrada do evento, com um documento com foto**. Sem `companion_available`,
  não pergunte (o `kind` é sempre `responsavel`).

### Caminho do sócio (login do site)

Use o login do sócio que o site já tem (o JWT vai no header `Session`, como nas reservas).

`GET /api/termo-menores/eventos/{codigo}/socio` →

```json
{
  "event": {"name": "…", "period_label": "…"},
  "companion_available": true,
  "responsible": {"name": "Carla Mendes Rocha", "relationship": "mae", "email": "c***a@example.com", "missing": ["rg"]},
  "minors": [{"id": 11, "name": "Bia Mendes Rocha", "age": 9, "authorized": false, "missing": ["cpf", "rg"]}]
}
```

- `403 forbidden`: quem entrou não é o titular nem o cônjuge do título (só o pai ou a mãe pelo login).
  Mostre o `error` e um botão para o **formulário sem login**.
- `400`/`401`: o login venceu — mande entrar de novo.
- Tela: "Você é o pai ou a mãe?" com **Sou o pai** / **Sou a mãe** (marque o `relationship` sugerido;
  a pessoa confirma ou troca — é obrigatório). Lista dos filhos menores (`minors`); quem tem
  `authorized: true` aparece como "Já autorizado ✓" e não é selecionável.
- `responsible.missing` contém `email`: peça o e-mail (obrigatório — é para onde vai o comprovante).
  Contém `rg`: campo RG opcional. `minors[].missing`: CPF e RG do menor opcionais.
- Com acompanhante: nome completo e CPF do acompanhante (obrigatórios).

`POST /api/termo-menores/eventos/{codigo}/socio`

```json
{"minor_id": 11, "relationship": "mae", "kind": "responsavel",
 "email": null, "rg": null, "minor_cpf": null, "minor_rg": null,
 "companion": {"name": "…", "cpf": "…"}}
```

`kind` é `responsavel` ou `acompanhante` (`companion` só no segundo). Resposta `201`: veja
"Depois de gerar o termo".

### Caminho declarado (sem login)

1. **E-mail**: `POST /api/termo-menores/eventos/{codigo}/codigo` `{"email": "…"}` →
   `{"verification": "…40 caracteres…", "expires_in": 900, "email": "m***e@example.com"}`. Guarde
   `verification` **no servidor** (cookie httpOnly, `SameSite=Strict`, do seu domínio, 1 hora). Diga
   "enviamos um código de 6 números para m***e@…". `429 too_many_attempts`: peça para esperar.
2. **Formulário** (uma página ou passos curtos, pensando no celular):
   - Pai ou mãe: nome completo, CPF (máscara, teclado numérico), RG (opcional), endereço (opcional),
     **Sou o pai / Sou a mãe** (obrigatório).
   - Menor: nome completo, data de nascimento, CPF e RG (opcionais).
   - Se acompanhante: nome completo e CPF dele.
   - Código do e-mail (6 números).
   - Aviso antes de enviar: "Depois, você vai **anexar o seu documento com foto e o documento do menor
     (certidão ou RG, com a filiação)**, tirar uma foto sua e assinar".
3. `POST /api/termo-menores/eventos/{codigo}/declarado`

```json
{
  "verification": "…", "code": "123456", "kind": "responsavel",
  "responsible": {"name": "…", "cpf": "…", "rg": null, "address": null, "relationship": "mae"},
  "minor": {"name": "…", "birth_date": "2013-05-20", "cpf": null, "rg": null},
  "companion": null
}
```

   - `422` com `reason: invalid`: código errado (o `error` diz quantas faltam) ou dado recusado (menor
     já maior de idade, CPF inválido, acompanhante igual ao pai/mãe…). Mantenha o formulário preenchido.
   - `429`: código errado 5 vezes — volte ao passo do e-mail.
   - `409 conflict`: o código venceu (volte ao e-mail) **ou** o menor já está autorizado no evento.
   - Para autorizar **outro filho** depois, mande de novo com o mesmo `verification` e `code: null`
     (vale por 1 hora depois de conferido).

### Depois de gerar o termo (sócio ou declarado)

Resposta `201`:

```json
{
  "receipt_code": "K7M2XQ9P",
  "kind": "responsavel",
  "minor_name": "Theo Andrade Lima",
  "sign_token": "…64 caracteres…",
  "sign_url": "https://site/assinar/…",
  "attachments_required": ["Documento do pai ou da mãe (com foto)", "Documento do menor (com a filiação)"],
  "companion_signs_at_entry": false
}
```

Leve a pessoa **direto** para a assinatura: redirecione do servidor para `/assinar/{sign_token}` (a
área que já existe). Não mostre o token na tela nem o ponha em log. O Lara também mandou o mesmo link
por e-mail, para retomar.

Na área `/assinar`, nada muda no contrato, mas confira:

- a etapa de **anexos** precisa aceitar **foto tirada na hora** além de arquivo:
  `<input type="file" accept="image/*,application/pdf" capture="environment">` — o termo declarado
  chega com os dois anexos acima obrigatórios, e a assinatura não passa sem eles;
- a **foto** da assinatura é só de quem assina (selfie), como já é.

Ao terminar a assinatura, a tela de sucesso pode dizer: "Pronto. O comprovante com o QR Code para a
entrada chega no seu e-mail." Se `companion_signs_at_entry` era `true`, acrescente: "O acompanhante
assina na entrada do evento, com um documento com foto."

## 2. A entrada do evento — `/termo-menores/entrada`

Para a equipe do clube, num celular ou tablet. Interface de uso rápido, botões grandes, alto contraste,
funciona em pé, com uma mão.

Toda chamada daqui em diante, menos o pareamento, leva o segredo do aparelho em **`X-Entry-Device`**.
Guarde-o em cookie httpOnly, `Secure`, `SameSite=Strict`, do seu domínio, com o caminho
`/termo-menores/entrada`, pelo tempo de `device.expires_at`. Em qualquer `401 device_unpaired`, apague o
cookie e volte à tela de pareamento.

### Pareamento — `/termo-menores/entrada/parear`

No Lara, a equipe gera um QR cujo conteúdo é **o endereço desta página com o segredo depois do `#`**
(`https://site/termo-menores/entrada/parear#LARA-PAIR:v1:…`). O `#` não chega a servidor nenhum: a
página, no navegador, lê `location.hash`, manda para o **seu servidor** (POST, corpo) e apaga o hash
da barra (`history.replaceState`). O seu servidor chama:

`POST /api/termo-menores/entrada/parear` `{"payload": "<conteúdo depois do #>"}` →
`{"device_token": "…", "device": {"name": "Portão", "expires_at": "…"}}`

Sem câmera / sem hash: a página mostra um campo **"Código de pareamento"** (8 letras/números) e manda
`{"code": "…"}`. `422` = código inválido ou vencido ("gere outro no Lara").

### Quem opera

`GET /api/termo-menores/entrada/estado` →
`{"device": {…}, "operator": null | {"name": "…"}, "event": null | {"name": "…", "period_label": "…"}, "server_time": "…"}`

- `operator: null`: antes de tudo, peça **nome completo e CPF** de quem vai conferir →
  `POST /api/termo-menores/entrada/operador` `{"name", "cpf"}`. Mostre o nome no topo, com um botão
  **"Trocar"** (mesma chamada). `409 operator_required` em qualquer ação: volte a esta tela.
- `event: null`: "Não há evento com Termo de Menores hoje".

### Busca

Tela principal: botão grande **"Ler QR do comprovante"** (câmera traseira; o QR contém
`LARA-TM:XXXXXXXX`) e um campo **"Código, nome ou CPF"**.

`GET /api/termo-menores/entrada/buscar?q=…` (o texto lido ou digitado, como está) →

```json
{"event": "OKTOBERPET 2026",
 "results": [{"receipt_code": "K7M2XQ9P", "minor_name": "…", "minor_age": 13, "responsible_name": "…",
   "relationship": "Mãe", "kind": "acompanhante", "companion_name": "…", "authorized": false,
   "situation": "Aguardando a assinatura do acompanhante (na entrada)", "checked": false}]}
```

Um resultado só (QR lido): abra o cartão direto. Vários: lista com nome do menor, idade, pai/mãe e a
situação (verde = `authorized`, amarelo = aguardando). Lista vazia: "Nenhum termo encontrado hoje".

### Cartão — `GET /api/termo-menores/entrada/termos/{receipt_code}`

Campos principais: `minor_name`, `minor_age`, `minor_birth_date`, `responsible` (`name`,
`relationship`, `cpf_masked`, `signed`, `signed_at`, `has_photo`), `companion` (null ou o mesmo
formato), `origin_label` (tablet, balcão, site…), `kind_label`, `situation`, `authorized`,
`attachments[]`, `check` (null ou `{at, by}`), `can_check`, `can_collect_companion`,
`companion_block_reason`.

Mostre, de cima para baixo:

1. Uma faixa grande: **AUTORIZADO** (verde) ou a `situation` (amarelo/vermelho). Se `check` existe:
   "Conferido por {by} às {hora}".
2. Menor (nome, idade, nascimento), pai ou mãe (nome, "Pai"/"Mãe", CPF mascarado), origem, e o
   acompanhante, se houver.
3. A **foto** de quem assinou: `GET …/termos/{código}/foto/responsavel` (e `…/foto/acompanhante` se
   `companion.has_photo`). Seu servidor repassa os bytes (`image/jpeg`) com `no-store`.
4. **Os anexos, em páginas**: um visualizador com **"Anexo 1 de N"** e botões anterior/próximo (e
   deslizar). Cada item de `attachments` é uma página: `label` como título, `GET
   …/termos/{código}/anexos/{id}` para o arquivo (repasse com o `Content-Type` que vier e `no-store`).
   Imagem: mostre ajustada à tela, com zoom por pinça. PDF: PDF.js, uma página do PDF por vez dentro
   daquele anexo, com "página x de y". Não baixe nem guarde.
5. Botões:
   - **Conferido** (só com `can_check`): `POST …/termos/{código}/conferir` → devolve o cartão
     atualizado. Peça confirmação ("Conferi a foto e os documentos").
   - **Colher assinatura do acompanhante** (só com `can_collect_companion`):
     `POST …/termos/{código}/acompanhante` → `201 {"sign_token": "…", "sign_url": "…"}`. Abra a área
     `/assinar/{sign_token}` **no próprio aparelho** (mesmo fluxo da assinatura remota: o acompanhante
     digita o CPF dele, **anexa o documento dele — de preferência a foto tirada na hora com a câmera
     traseira** —, lê, assina e tira a selfie). Ao terminar, volte ao cartão (recarregue): ele passa a
     **AUTORIZADO** e aí a equipe toca em **Conferido**.
   - Sem `can_collect_companion` num termo com acompanhante, mostre `companion_block_reason`.

### Cuidados da entrada

- Não guarde nada dos cartões no navegador entre telas além do necessário para a tela atual; ao voltar
  para a busca, descarte.
- Depois de 2 minutos sem toque num cartão, volte à busca (o próximo da fila não deve ver o anterior).
- Use `server_time` para hora na tela.

## Variáveis e testes

- `.env` do site: `LARA_MINOR_TERMS_API_TOKEN` (novo). As que já existem: o endereço do Lara e
  `LARA_SIGNATURE_API_TOKEN`.
- No Lara, a TI preenche `SIGNATURE_REMOTE_SITE_URL` com o endereço público deste site (é dele que saem
  o link fixo do evento e o QR de pareamento da entrada).
- Teste com a API mockada: link aberto/fechado/inexistente; sócio pai/mãe, sócio recusado (403 → ir ao
  formulário), filho já autorizado; declarado com código certo, errado, vencido e "outro filho" sem
  código; termo com acompanhante; o redirecionamento para `/assinar` com anexos por foto; pareamento por
  hash e por código; operador; busca por QR, por nome e vazia; cartão autorizado, aguardando e
  conferido; visualizador de anexos com imagem e PDF de várias páginas; assinatura do acompanhante e
  volta ao cartão; `device_unpaired` em qualquer tela; nenhum dado pessoal em URL, log ou cache.

Ao terminar, me diga o que foi feito, o que ficou de fora e como testar de ponta a ponta contra a
homologação do Lara.
