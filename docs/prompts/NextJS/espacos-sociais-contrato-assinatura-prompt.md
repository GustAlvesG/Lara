# Prompt para o agent do site Next.js: situação do contrato da reserva de espaço social

**Sistema externo:** NextJS (site das Reservas: espaços sociais, churrasqueiras e salões)

## O que mudou no Lara (01/12/2026)

Até agora o contrato da reserva de espaço social era feito **fora do Lara**: a secretaria marcava
"Contrato ok" e só então aprovava. Agora o grupo social (ou o espaço) pode ter um **modelo de
contrato**, e a secretaria gera o contrato da reserva **no Lara**, já preenchido com os dados
dela. O sócio assina de um destes jeitos:

- no **tablet do balcão**;
- pelo **link que recebe por e-mail**, que abre a tela de assinatura remota que **o site já tem**
  (`/api/assinatura/remota/*`, ver `docs/funcionalidades/assinatura-remota-prompt-site.md`). Essa
  tela e essa API **não mudaram**;
- pelo gov.br.

Quando todos assinam, a reserva fica "contrato ok" sozinha, e a secretaria aprova. O caminho
manual (contrato em papel) continua existindo.

Para o site, mudaram duas coisas:

1. A reserva ganhou o campo **`contract`**.
2. A pré-reserva deixa de aceitar alterações **assim que o contrato é gerado**, e não só no
   "contrato ok". O motivo continua sendo `contract_closed`; o que muda é o texto da mensagem.

Nenhuma rota nova, nenhuma rota renomeada. A autenticação é a de sempre
(`Authorization: Bearer <api_token do site>` + `Session: <login_token do sócio>`, chamadas pelo
servidor do Next).

## Campo novo: `contract`

Vem em **toda** reserva que o `/api/social/*` devolve (`GET /api/social/bookings`,
`GET /api/social/bookings/{id}`, `POST /api/social/bookings`, `PUT /api/social/bookings/{id}`,
`PUT /api/social/bookings/{id}/guests`, `DELETE /api/social/bookings/{id}`):

```json
{
  "id": 123,
  "stage": "requested",
  "can_edit": false,
  "contract": { "ok": false, "status": "awaiting_signature" },
  "…": "…"
}
```

- `ok` (bool): o contrato está ok. É o que libera a aprovação pela secretaria.
- `status` (string ou null): em que pé está o documento de contrato **no Lara**:
  - `null`: não há documento de contrato no Lara (o espaço não usa modelo, ainda não foi gerado,
    ou o último foi cancelado). Pode ser que o contrato seja feito em papel;
  - `preparing`: a secretaria está preparando o contrato;
  - `awaiting_signature`: o contrato está pronto e **espera a assinatura**. Pode faltar a do
    sócio ou a de alguém do clube; o site não sabe qual;
  - `signed`: todos assinaram.

## O que fazer no site

1. **Na tela da reserva do sócio (Minhas reservas / detalhe da reserva social)**, com
   `stage = requested`, mostre a etapa do contrato conforme `contract`:
   - `ok: true`: "Contrato assinado. Aguardando a aprovação da secretaria." (ou o texto que o site
     já usa para essa etapa);
   - `status: "awaiting_signature"`: "Seu contrato está pronto para assinatura. Confira o e-mail
     que enviamos com o link para assinar, ou assine na secretaria do clube.";
   - `status: "preparing"`: "A secretaria está preparando o seu contrato.";
   - `status: null` e `ok: false`: mantenha o texto atual (aguardando contato/contrato).
   Não mostre o `status` cru.
2. **Não crie link para assinar a partir da reserva.** O link de assinatura é pessoal e vai só
   por e-mail (a API não devolve o link, de propósito). A tela de assinatura remota que o site já
   tem continua sendo a porta de entrada.
3. **Edição da pré-reserva:** continue usando `can_edit` para mostrar ou esconder o botão
   "Editar". Ele agora fica `false` também quando o contrato já foi gerado (`status` não nulo),
   mesmo antes do "contrato ok". Se o sócio tentar salvar numa tela que ficou aberta, o
   `PUT /api/social/bookings/{id}` responde **409**
   `{ "message": "O contrato desta reserva já foi gerado: a pré-reserva não aceita mais alterações. Fale com a secretaria.", "reason": "contract_closed" }`.
   Trate como já trata o `contract_closed`: mostre a `message` e recarregue a reserva.
4. A lista de convidados (`PUT /api/social/bookings/{id}/guests`) **não** muda: continua editável
   até a véspera, com contrato ou sem contrato.
5. **Cache:** a etapa do contrato muda quando o sócio assina. Não guarde a reserva por mais de
   alguns segundos, como já é para o `stage`.

## Como testar

- Reserva de um espaço sem modelo: `contract` = `{ "ok": false, "status": null }` até a secretaria
  marcar o contrato à mão; depois `{ "ok": true, "status": null }`.
- Reserva de espaço com modelo: depois que a secretaria gera o contrato, `status` = `preparing` e
  `can_edit` = `false`; um `PUT` de edição volta 409 `contract_closed`.
- Depois que a secretaria congela e manda o link: `status` = `awaiting_signature`, e a reserva
  mostra o aviso para conferir o e-mail.
- Depois que o sócio assina pelo link (e o clube, se o modelo pedir): `status` = `signed` e
  `ok` = `true`; a secretaria aprova, e o pagamento aparece como sempre (`can_pay`).
- Se a secretaria cancelar o documento para corrigir algo: `status` volta a `null` e `can_edit`
  volta a `true` enquanto a reserva estiver em análise.
