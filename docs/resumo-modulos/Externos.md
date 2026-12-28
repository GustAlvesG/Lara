# Externos — resumo para quem vai mexer

Documentação completa: [docs/company-access-control.md](../company-access-control.md) (telas,
regras, liberação pontual, API de registro) e
[docs/funcionalidades/empresas.md](../funcionalidades/empresas.md) (cadastro).
O pedido de carro de aplicativo pelo WhatsApp está em
[bot-whatsapp.md](../funcionalidades/bot-whatsapp.md) e no [resumo do Bot WhatsApp](Bot%20WhatsApp.md).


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

Em Externos: Empresas saiu do layout antigo (slot header, `partials.crud.search-create` e a
paginação `navPagination`, que não tinha script e não fazia nada) para `x-page`: título com Nova
empresa / Novo funcionário, faixa do crachá (empresas, com acesso agora — `accessStatuses` —,
bloqueadas agora, funcionários), busca `#search-filter-text` (o mesmo `js/information/filter.js`
e a busca de funcionários) e os cartões de sempre, com sombra de cartão e subida no hover.

## Locais de acesso (24/12/2026)

O Monitor tem local (Clube, Parque Aquático; o Parque inclui o Clube) e cada liberação diz onde
vale — regras, telas e API em
[docs/funcionalidades/locais-de-acesso.md](../funcionalidades/locais-de-acesso.md).

- Toda conta de local passa pelo `App\Services\Access\AccessAreas`; liberação sem local = só o
  Clube. Gravar locais só pelo trait `GrantsAccessAreas::syncAccessAreas` (regra de exclusão com
  `close: false`).
- `CompanyService::atArea()` antes de consultar/registrar; linha nova de acesso passa por
  `applyArea()` e todo registro pelo `log()` (grava `access_area_id`). Não chame
  `CompanyAccessLog::create` direto no serviço.
- Terceirizado, freelancer e liberação pontual entram e saem nos dois locais; a **liberação
  pontual vale o dia todo** desde 24/12/2026 (não se gasta mais). Só o ingresso tem entrada única
  (no Clube).
- A API da portaria aceita `access_area` (vazio = Clube) e tem `GET /api/company-access/areas`.
  Mudou isso, gere o prompt em `docs/prompts/LaraExternos/`.
- Os locais se cadastram na tela **Externos › Locais de Acesso** (`company.access-areas.*`,
  permissão `externos.locais`), gravados só pelo `App\Services\Access\AccessAreaWriter`:
  código do nome e imutável, Clube travado (ativo, entrada única, não inclui nada), sem ciclo de
  inclusão, desativa em vez de apagar. Nunca escreva local novo no código.

## Em uma frase

Quem **não é sócio** e entra no clube: terceirizados de empresas parceiras (regras de dia e
horário), freelancers (o contrato libera), liberações pontuais (uma entrada no dia) e carros de
aplicativo pedidos pelo sócio no WhatsApp. A portaria consulta e registra no **Monitor de
Acesso** (tela web ou a aplicação Python da guarita, pela API); tudo cai no mesmo histórico,
`company_access_logs`.

## Telas e permissões

| Aba | Rota | Permissão |
|---|---|---|
| Empresas (+ prestadores e regras) | `company.index`, `company.show`, `company.worker.*`, `company.rules.*` | nenhuma (todo logado) |
| Monitor de Acesso | `company.access.monitor` | nenhuma (todo logado) |
| Liberação Pontual | `company.one-off.*` | `externos.liberacao-pontual` |
| Histórico | `company.access.logs` | `externos.historico` |
| Carros de Aplicativo | `company.uber.requests`, `company.uber.accesses`, `company.uber.waiting` (fila da portaria, fora do menu) | `externos.carros-aplicativo` |

Rotas fixas (`/one-off-accesses`, `/uber-*`, `/workers/search`) ficam **antes** de `/{company}`
em `routes/web.php`, senão o segmento é lido como empresa.

## Como a consulta decide (`CompanyService`)

O `target` digitado decide o tipo (`registerAccess` / `validateTryToAccess`):

| `target` | Tipo |
|---|---|
| CPF | terceirizado **e/ou** freelancer **e/ou** liberação pontual **e/ou** ingresso de evento (desde 27/10/2026) — as buscas somam linhas |
| `CT-48291` / `ct48291` / `48291` (e o antigo `ING-XXXXXXXX`) | ingresso de evento pelo código (o QR) — módulo [Ingressos](Ingressos.md); código que não acha grava `ticket_not_found` no histórico (23/11/2026) |
| `PLACA.Nome.Obs` | motorista de aplicativo avulso (`app_drivers`, cadastrado na hora) |
| placa de pedido de Uber | `validateUberAccess` (pedido `aguardando_acesso` e dentro de `expires_at`) |
| texto | nome de empresa → todos os prestadores, um botão de registro por pessoa |

- **CPF com e sem máscara (09/11/2026):** toda busca por CPF casa os dois formatos. A busca exata
  usa `whereIn(coluna, Cpf::variants($cpf))` e a parcial usa
  `whereRaw(Cpf::digitsSql('tabela.coluna') . ' like ?')`. Há prestadores antigos gravados como
  `123.456.789-00`, e o cadastro novo grava só dígitos. Busca nova por CPF segue a mesma regra.
  Teste: `tests/Feature/CpfMaskedSearchTest.php`.
- **Terceirizado:** regras do prestador **vigentes pela data**, se houver, **substituem** as da
  empresa (`validateRulesForAccess`; desde 23/12/2026 a vencida não conta mais e ele volta às da
  empresa). Precisa de alguma `include` ativa e nenhuma `exclude` ativa.
- **Liberação rápida** (23/12/2026): botão **Liberar** na lista de Empresas, no perfil da
  empresa e no do funcionário → `POST company.worker.rules.quick` (JSON) →
  `CompanyService::quickRelease` (regra individual `include`, todos os dias, hoje/amanhã/período,
  horário opcional). Uma janela só por tela: `companies/partials/quick-release` (Alpine, evento
  `quick-release` para abrir e `quick-release:done` para a tela trocar o selo).
- **Freelancer:** sem regra; vale contrato com janela de **30 min antes do início até o fim**
  (vira a meia-noite). Ignora cancelados e aditivados (vale o aditivo). Assinatura **não** é
  exigida na portaria.
- **Liberação pontual** (`OneOffAccessService`, `one_off_accesses`): uma por CPF (não cancelada)
  por dia, só no dia de criação. Desde 24/12/2026 **vale o dia todo** (entra e sai, nos locais
  marcados); o primeiro registro grava a hora da primeira entrada em `used_at`. Vence sozinha
  na virada do dia, sem job; pode ser cancelada mesmo depois de usada.
- **Ingresso** (`TicketCheckinService`, `company_access_logs.ticket_id`): só eventos com a
  entrada aberta (horas antes do início até o fim); registrar faz o check-in (uma entrada,
  atômico); fora da janela, nega. A busca só roda se a tabela `tickets` existe
  (`ticketsAvailable`): os testes daqui sobem um banco sem ela.
- Registro por botão usa endpoint próprio por tipo (`register-worker-access`,
  `register-freelancer-access`, `register-one-off-access`, `register-ticket-access`) — os ids
  são de tabelas diferentes.
- Mudou a resposta da API da portaria: gere o prompt para o agente do app da guarita (o de
  Ingressos está em `docs/ingressos-prompt-portaria.md`) e atualize o prompt consolidado
  `docs/externos-prompt-portaria-geral.md` (28/10/2026), que junta tudo o que a guarita
  precisa (acesso, liberação pontual, ingressos, fila do Uber, funcionário bloqueado, frota).

## Carros de aplicativo (Uber)

- O sócio pede pelo WhatsApp (Poli). A máquina de estados `UberAccessRequestFlow`, por
  `contact_uuid`: matrícula → nome → local → placa → print → `aguardando_acesso`. Sem resposta
  por `SESSION_TIMEOUT_SECONDS` (200 s) o pedido expira; um novo gatilho recomeça do zero. No
  bot do Lara, o mesmo pedido nasce pela ação `uber_request` (`registrarPedidoDoBot`).
- O sócio é conferido no MultiClubes e o funcionário no cadastro de
  [Funcionários](Funcion%C3%A1rios.md) (`MemberValidator`): `validado`, `nao_encontrado`,
  `indisponivel` ou `funcionario_bloqueado` (desligado, férias, afastamento — motivo em
  `member_validation_detail`, funcionário em `employee_id`). É informativo, não bloqueia; o
  bloqueado sai em vermelho na fila e na API da portaria.
- A portaria libera **pelo id** do pedido (`GET /api/company-access/uber-waiting` +
  `POST register-uber-request-access`), não pela placa — a placa é o campo que mais chega
  errado. `POST uber-request-plate` corrige a placa.
- Liberado, sai o aviso de chegada ao sócio (`SendPoliTextMessage`, assíncrono; Poli fora do ar
  não segura a liberação). Encerra a conversa conforme `poli.messages.uber_arrival.close_after`.
- Agendados: `app:expire-uber-access-requests` (a cada minuto) e
  `app:prune-uber-access-request-messages` (03:00).
- O webhook é `POST /api/webhooks/whatsapp` (`UberAccessRequestWebhookController`), o mesmo do bot.

## API da portaria (`/api/company-access/*`)

`validate-access`, `register-access`, `register-worker-access`, `register-freelancer-access`,
`register-one-off-access`, `register-ticket-access`, `uber-waiting`, `register-uber-request-access`, `uber-request-plate`.
**Sem middleware de token** no grupo (ver `routes/api.php`) — mudar isso quebra o Monitor Python.

## Peças

| Arquivo | Papel |
|---|---|
| `app/Services/CompanyService.php` | Toda a decisão e o registro de acesso. |
| `app/Services/OneOffAccessService.php` | Liberação pontual. |
| `app/Services/UberAccessRequestFlow.php`, `app/Services/MemberValidation/*` | Captura do pedido e conferência do sócio. |
| `app/Http/Controllers/Company/*` | Empresas, prestadores, regras, monitor, histórico, Uber, liberação. |
| `app/Models/Company/*`, `UberAccessRequest.php`, `UberAccessRequestMessage.php`, `AppDriver.php` | Dados. |
| `resources/views/companies/*` | Telas (`uber/` para Carros de Aplicativo). |

O SIV usa `company_access_logs` e `uber_access_requests` para dizer quem estava no carro (ver
[SIV](SIV.md)); o Dashboard conta permitidos/negados do dia.

## Testes

`tests/Feature/OneOffAccessTest.php`, `UberAccessValidationTest.php`, `UberRequestsSearchTest.php`,
`UberAccessRequestWebhookTest.php`, `PruneUberAccessRequestMessagesTest.php`,
`tests/Unit/FreelancerAccessWindowTest.php`, `tests/Feature/Rebrand/ExternosScreensTest.php`,
`tests/Feature/CompanyQuickReleaseTest.php` (liberação rápida e volta às regras da empresa),
`tests/Feature/AccessAreasPortariaTest.php` e `AccessAreasCatalogTest.php` (locais de acesso).
Confira o isolamento SQLite do `phpunit.xml` antes de rodar.
