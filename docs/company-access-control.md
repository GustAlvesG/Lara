# Controle de Acesso de Empresas Parceiras

Sistema para validar e registrar acessos de funcionários de empresas terceirizadas, com interface web.

---

## Sumário

- [Visão Geral](#visão-geral)
- [Cadastro de Empresas](#cadastro-de-empresas)
  - [Empresa](#empresa)
  - [Funcionários](#funcionários)
  - [Regras de Acesso](#regras-de-acesso)
- [Interface Web](#interface-web)
  - [Monitor de Acesso](#monitor-de-acesso)
  - [Liberação Pontual](#liberação-pontual)
  - [Histórico de Acessos](#histórico-de-acessos)
- [Locais de acesso](#locais-de-acesso)
---

## Visão Geral

O módulo funciona é bem simples

| Camada | Finalidade |
|---|---|
| **Interface Web** | Porteiros / operadores realizam consultas e registros em tempo real |

A validação sempre verifica as **regras de acesso** cadastradas para a empresa e/ou o funcionário específico antes de liberar ou negar.

A consulta por CPF atende também os **freelancers**, que não têm regra de acesso: quem os autoriza é o contrato de serviço. Ver [Freelancer](#freelancer).

E a **liberação pontual**: vale o dia (entra e sai, desde 24/12/2026), para quem não tem vínculo nenhum — nem empresa, nem Uber, nem contrato. Ver [Liberação Pontual](#liberação-pontual).

---

## Cadastro de Empresas

**Navegação:** Externos → Empresas (`lara.clubedosfuncionarios.com.br/company`)

O módulo é organizado em três níveis: **Empresa → Funcionários → Regras de Acesso**.  
Uma empresa pode ter regras gerais (valem para todos os funcionários) e cada funcionário pode ter regras individuais que sobrescrevem as da empresa.

---

### Empresa

#### Listar empresas

Página inicial do módulo. Exibe todas as empresas cadastradas em cards com nome, e-mail e telefone.

**URL:** `lara.clubedosfuncionarios.com.br/company`

---

#### Cadastrar empresa

**URL:** `lara.clubedosfuncionarios.com.br/company/create`  
**Botão:** "Nova Empresa" na listagem

| Campo | Obrigatório | Descrição |
|---|---|---|
| Nome | Sim | Nome da empresa parceira |
| E-mail | Não | E-mail de contato |
| Telefone | Não | Telefone de contato |
| Endereço | Não | Endereço físico |
| Descrição | Não | Observações gerais |
| Imagem / Logo | Não | Foto ou logo da empresa |

Após salvar, redireciona para a listagem com mensagem de sucesso.

---

#### Perfil da empresa

**URL:** `lara.clubedosfuncionarios.com.br/company/{id}`

Exibe o perfil completo com duas abas:

- **Funcionários** — lista todos os funcionários cadastrados com avatar, nome e cargo. Cada item tem atalhos para ver o perfil ou excluir.
- **Regras de Acesso** — lista todas as regras gerais da empresa (válidas para todos os funcionários). Cada regra exibe tipo, vigência, dias da semana ativos e horário (se definido).

Ações disponíveis no cabeçalho:
- **Editar Dados** → abre o formulário de edição
- **Excluir** → remove a empresa (solicita confirmação)

---

#### Editar empresa

**URL:** `lara.clubedosfuncionarios.com.br/company/{id}/edit`

Mesmo formulário do cadastro, com campos pré-preenchidos. Salva via `PUT /company/{id}` e retorna ao perfil.

---

### Funcionários

#### Cadastrar funcionário

**URL:** `lara.clubedosfuncionarios.com.br/company/{id}/worker/create`  
**Botão:** "Adicionar Funcionário" na aba Funcionários do perfil da empresa

| Campo | Obrigatório | Descrição |
|---|---|---|
| Nome | Sim | Nome completo |
| E-mail | Sim | E-mail do funcionário |
| Cargo | Sim | Função/cargo na empresa |
| CPF (Documento) | Não | Usado para identificação no monitor de acesso |
| Telefone | Não | Telefone de contato |
| Foto | Não | Imagem em base64 (capturada via câmera ou upload) |

> O CPF é o campo-chave para buscas no Monitor de Acesso. Sem ele, o funcionário só pode ser localizado via nome da empresa.

Após salvar, redireciona para o perfil da empresa.

---

#### Perfil do funcionário

**URL:** `lara.clubedosfuncionarios.com.br/company/{company_id}/worker/{worker_id}`

Exibe dados do funcionário (foto, nome, cargo, e-mail, telefone, CPF) e a seção **Regras de Acesso Individuais**.

Se não houver regras individuais, o funcionário segue as regras gerais da empresa (mensagem informativa exibida).

Ações disponíveis:
- **Editar** → abre o formulário de edição
- **Excluir** → remove o funcionário (solicita confirmação)
- **Nova Regra Individual** → cria uma regra exclusiva para este funcionário

---

#### Editar funcionário

**URL:** `lara.clubedosfuncionarios.com.br/company/{company_id}/worker/{worker_id}/edit`

Mesmo formulário do cadastro, com campos pré-preenchidos. Salva via `PUT` e retorna ao perfil do funcionário.

---

### Regras de Acesso

As regras determinam quando um funcionário (ou todos da empresa) pode ou não acessar o local.

#### Criar regra para a empresa

**URL:** `lara.clubedosfuncionarios.com.br/company/{id}/rules/create`  
**Botão:** "Nova Regra" na aba "Regras de Acesso" do perfil da empresa  
A regra criada aqui vale para **todos os funcionários** da empresa.

#### Criar regra individual para um funcionário

**URL:** `lara.clubedosfuncionarios.com.br/company/{company_id}/worker/{worker_id}/rules/create`  
**Botão:** "Nova Regra Individual" no perfil do funcionário  
A regra criada aqui vale **somente para aquele funcionário** e sobrescreve as regras da empresa enquanto estiver vigente.

#### Liberação rápida (23/12/2026)

**Botão:** "Liberar" ao lado do funcionário na lista de Empresas (sanfona Funcionários e resultados da busca) e na aba Funcionários do perfil da empresa; "Liberação rápida" no perfil do funcionário.  
**Rota:** `POST /company/{company}/worker/{worker}/rules/quick` (`company.worker.rules.quick`, `CompanyAccessRulesController::quickRelease`), JSON, sem permissão própria (como o resto de Empresas).

| Campo | Regra |
|---|---|
| `period` | `today`, `tomorrow` ou `range` |
| `start_date`, `end_date` | só em `range`; início não antes de hoje, fim não antes do início |
| `start_time`, `end_time` | opcionais, os dois ou nenhum, fim depois do início |
| `description` | opcional (padrão "Liberação rápida") |

Cria pela `CompanyService::quickRelease` uma regra individual `include`, todos os dias da semana, no período. Resposta: `{ok, message, allowed, worker_id, company_id, rule_id}` — `allowed` é o acesso recalculado agora, usado pela tela para trocar o selo sem recarregar (evento `quick-release:done` da janela `companies/partials/quick-release`). Funcionário de outra empresa: 404. Teste: `tests/Feature/CompanyQuickReleaseTest.php`.

---

#### Campos do formulário de regra

| Campo | Obrigatório | Descrição |
|---|---|---|
| Tipo | Sim | `Inclusão` (permite) ou `Exclusão` (bloqueia) |
| Data de Início | Sim | Data a partir da qual a regra entra em vigor |
| Data de Término | Não | Deixar vazio para regra por tempo indeterminado |
| Dias da semana | Não | Marque os dias em que a regra é válida (padrão: todos marcados) |
| Horário de início | Não | Hora a partir da qual o acesso é válido |
| Horário de término | Não | Hora limite para o acesso |
| Observações | Não | Descrição/motivo da regra |

> Se nenhum horário for informado, a regra vale o dia inteiro nos dias selecionados.

---

#### Como as regras são avaliadas

```
Para cada funcionário no momento do acesso:

1. Existe alguma regra de INCLUSÃO ativa agora?
   → Não → Acesso NEGADO

2. Existe alguma regra de EXCLUSÃO ativa agora?
   → Sim → Acesso NEGADO

→ Acesso PERMITIDO
```

**Prioridade de regras:**

1. Se o funcionário tem **regras individuais vigentes** (hoje dentro de `start_date`–`end_date`) → somente elas são usadas
2. Se **não tem regras individuais vigentes** → as regras gerais da empresa são usadas

Até 23/12/2026 bastava existir regra individual, mesmo vencida, para as da empresa deixarem de valer — e o funcionário ficava bloqueado para sempre depois de uma liberação de um dia. Agora a regra individual vencida (ou futura) não conta (`CompanyService::validateRulesForAccess`).

Uma regra está "ativa agora" quando a data atual está dentro do período de vigência, o dia da semana está marcado, e o horário atual está dentro da faixa (se definida).

---

#### Excluir uma regra

Cada regra exibe um ícone de lixeira. Ao clicar, uma confirmação é solicitada e a regra é removida permanentemente. Históricos de acessos já registrados **não são afetados**.

---

## Interface Web

### Monitor de Acesso

**URL:** `lara.clubedosfuncionarios.com.br/company/access-monitor`  
**Navegação:** Externos → Monitor de Acesso

#### Como usar

1. Digite no campo de busca um **CPF** (com ou sem formatação) ou **nome parcial da empresa**
2. Escolha a ação:

| Botão | Comportamento |
|---|---|
| **Consultar** | Valida o acesso e exibe o resultado, mas **não registra** no histórico |
| **Registrar Acesso** | Valida e **grava** no histórico de acessos |
| **Enter** | Equivale a "Registrar Acesso" |

#### Busca por CPF

Retorna o funcionário correspondente. Se `Registrar Acesso` for acionado, o registro é gravado imediatamente com o status (permitido/negado).

```
Campo: 123.456.789-09
         ↓
Resultado: João Silva — ✓ Permitido
```

**Com ou sem máscara, nos dois sentidos (desde 09/11/2026).** O CPF digitado é procurado como veio, só nos dígitos (`06213468706`) e com máscara (`062.134.687-06`), via `App\Support\Cpf::variants()`. Isso vale para terceirizado, freelancer, liberação pontual, a API do Lara Externos (`GET /api/telegram/freelancer/freelancer/{cpf}`) e o tablet dos freelancers. Buscas parciais (lista de prestadores, lista de freelancers, filtro de serviços, Histórico) comparam a coluna sem pontuação (`Cpf::digitsSql()`). O motivo: prestadores cadastrados em 06/2026, antes da normalização do cadastro, ficaram gravados com máscara, e a portaria não os achava ao digitar só os números.

O mesmo CPF também é procurado entre os **freelancers** — ver [Freelancer](#freelancer) logo abaixo. As duas buscas são somadas: se o CPF responder pelos dois cadastros, as duas linhas aparecem no resultado, cada uma com seu próprio status e seu próprio botão de registro.

#### Freelancer

O freelancer **não tem regra de acesso cadastrada**: quem autoriza a entrada dele é o **contrato**. Ter serviço registrado para aquele momento é o que libera a portaria.

A janela abre **30 minutos antes** do início do turno e fecha no **horário de término** do contrato:

```
Serviço das 08:00 às 12:00
         ↓
Entrada liberada das 07:30 às 12:00
```

Turnos que viram a meia-noite acompanham o término no dia seguinte (22:00 → 02:00 libera das 21:30 às 02:00).

| Situação | Resultado |
|---|---|
| Existe contrato com a janela aberta agora | ✓ Permitido — a linha mostra o horário liberado, o período do turno, a função e o local |
| Cadastro existe, mas nenhum contrato na janela | ✗ Negado — "Sem serviço registrado para este horário" |
| CPF não é de freelancer nem de terceirizado | Não encontrado |

Não entram na conta:

- **Contratos cancelados** — saíram do fluxo.
- **Contratos aditivados** — quem responde pelo período corrigido é o aditivo; o contrato base pode ter horário que não vale mais.

A **assinatura não é exigida**: ela é colhida no tablet, dentro do clube, depois de o freelancer já ter passado pela portaria. Cobrá-la aqui deixaria todo freelancer do lado de fora.

O acesso é gravado no mesmo histórico dos terceirizados, com a tag `Freelancer` na coluna *Empresa* e o contrato que liberou a entrada abaixo do nome. Em `company_access_logs`, as colunas são `freelancer_id` (sempre preenchida, mesmo no acesso negado) e `freelancer_service_id` (o contrato — só existe quando foi ele que liberou a entrada).

O registro pelo botão do monitor usa endpoint próprio, `POST /api/company-access/register-freelancer-access` com `freelancer_id` — o `register-worker-access` grava terceirizado, e os ids são de tabelas diferentes.

---

#### Busca por Nome de Empresa

Retorna **todos os funcionários** da empresa. Para registrar, cada funcionário possui um botão individual **"Registrar"** — o registro é por pessoa, não em massa.

```
Campo: Acme Serviços
         ↓
Resultado: 3 funcionários
  João Silva  ✓ Permitido  [Registrar]
  Maria Costa ✗ Negado     [Registrar]
  Pedro Alves ✓ Permitido  [Registrar]
```

Após clicar "Registrar" em um funcionário, o botão muda para `✓ Registrado` (verde) ou `✗ Registrado` (vermelho) e fica desabilitado.

#### Indicadores visuais

| Barra de cor | Significado |
|---|---|
| Verde | Todos os funcionários do resultado estão permitidos |
| Amarelo | Resultado misto (alguns permitidos, alguns negados) |
| Vermelho | Todos negados |

#### Tags de status

| Tag | Cor | Significa |
|---|---|---|
| Registrado | Índigo | Acesso gravado no histórico |
| Selecione o funcionário | Amarelo | Busca por empresa — escolha quem registrar |
| Apenas Consulta | Cinza | Resultado sem gravação |

#### Consultas da sessão

No rodapé da página, as últimas 10 consultas da sessão atual são exibidas em ordem cronológica reversa, com:
- Alvo consultado
- Empresa encontrada
- Horário
- Se foi consulta (`cons`) ou registro (`reg`)

---

### Liberação Pontual

**URL:** `lara.clubedosfuncionarios.com.br/company/one-off-accesses`  
**Navegação:** Externos → Liberação Pontual (ou o botão "Liberação Pontual" do Monitor)

Para o caso extraordinário: alguém precisa entrar agora e não há tempo de fazer o cadastro formal de terceirizado. A liberação **não vincula a pessoa a nenhuma empresa** e é estreita de propósito:

| Regra | Como funciona |
|---|---|
| O dia todo | Desde 24/12/2026 segue o terceirizado: entra, sai e volta no dia, nos locais marcados (Clube, ou Clube + Parque Aquático). O primeiro registro guarda a hora da **primeira entrada** (`used_at`); nada se gasta. Antes de 24/12/2026 era uma entrada só. |
| Só no dia | Vale no dia em que foi criada. Virou o dia, ela vence sozinha (sem job). |
| Uma por CPF no dia | Não se cria outra para o mesmo CPF enquanto houver uma (não cancelada) hoje. Para trocar o local ou o motivo, cancele a de hoje e crie outra. Pode cancelar mesmo depois da primeira entrada. |
| Quem cria | Quem pode cadastrar terceirizado — hoje, qualquer usuário logado. Quem criou fica gravado como "autorizada por". |

#### Criar

| Campo | Obrigatório | Descrição |
|---|---|---|
| Nome | Sim | Nome completo |
| CPF | Sim | Validado pelos dígitos verificadores. É por ele que a portaria encontra a liberação. |
| Motivo | Sim | Aparece para a portaria e fica no histórico |
| Foto | Não | Câmera ou importação, a mesma captura do cadastro de freelancer |

Quando o Monitor responde *Não encontrado* para um CPF — ou todas as linhas vêm negadas —, aparece o atalho **Criar liberação pontual**, que abre o formulário com o CPF preenchido.

#### Na portaria

Nada muda: digita-se o CPF. A liberação entra na mesma soma de terceirizado e freelancer, com a tag âmbar `Liberação Pontual`, o motivo e quem autorizou.

| Situação | Resultado |
|---|---|
| Liberação disponível hoje | ✓ Permitido — "Uma entrada, válida só hoje." |
| Já usada hoje | ✗ Negado — "Já utilizada às HH:MM." |
| Cancelada, ou de outro dia | Não aparece |

Desde 24/12/2026 o registro não gasta nada: confere que a liberação ainda vale (do dia, sem cancelamento) e marca a hora da primeira entrada (`UPDATE … WHERE used_at IS NULL`). Se ela foi cancelada entre a consulta e o registro, o registro é gravado — e mostrado — como negado.

#### Ingresso de evento (desde 27/10/2026)

O módulo **Ingressos** vende ingressos nominais (nome + CPF) de eventos do clube; o não
sócio entra pela portaria com eles. Por isso o ingresso entra na mesma soma do CPF:

| Situação | Resultado |
|---|---|
| CPF com ingresso pago de um evento com a entrada aberta (3 h antes do início até o fim, `TICKETS_CHECKIN_HOURS_BEFORE`) | ✓ Permitido — tag verde `Ingresso`, evento, tipo, código e janela |
| O mesmo ingresso já usado | ✗ Negado — "Já entrou às HH:MM" |
| Evento fora da janela | Não aparece na busca por CPF; pelo código, ✗ Negado — "fora do horário de entrada" |

O campo também aceita o **código do ingresso** (`CT-48291` desde 23/11/2026: as iniciais do
evento + 5 números; o conteúdo do QR — leitor de QR na guarita funciona sem mudança). Digitado,
vale com ou sem hífen, em minúsculas, com espaço, **ou só os 5 números** (procura nos eventos com
a entrada aberta). O formato antigo `ING-XXXXXXXX` continua aceito. Código com cara de ingresso
que não acha nada é **gravado no histórico** (negado, `ticket_not_found`) — também na consulta
(`validate-access`), a única exceção ao "consultar não grava"; no `register-access` a linha é uma só. **Registrar usa o ingresso** (check-in, uma entrada só,
atômico): se ele foi usado entre a consulta e o registro, a linha volta negada. O botão
"Registrar" de uma linha usa `POST /api/company-access/register-ticket-access` com
`ticket_id`. No histórico, `company_access_logs.ticket_id` e a tag `Ingresso`. Ver
[ingressos.md](funcionalidades/ingressos.md#check-in-ticketcheckinservice).

#### Listagem e cancelamento

A tela lista as liberações do dia (com filtro por data): status (*Disponível*, *Cancelada*, *Vencida*; *Utilizada* só nas de antes de 24/12/2026), locais, motivo, quem autorizou e a hora da primeira entrada. A liberação do dia pode ser cancelada a qualquer momento, mesmo depois da primeira entrada; as entradas feitas ficam no histórico.

#### Armazenamento

- **`one_off_accesses`**: `cpf` (só dígitos), `name`, `reason`, `image`, `access_date`, `used_at`, `canceled_at`/`canceled_by_user`, `created_by_user`.
- **`company_access_logs.one_off_access_id`**: o acesso entra no mesmo histórico, com `company_id` nulo.
- O registro pelo botão do monitor usa `POST /api/company-access/register-one-off-access` com `one_off_access_id`.

---

### Histórico de Acessos

**URL:** `lara.clubedosfuncionarios.com.br/company/access-logs`  
**Navegação:** Externos → Histórico

Exibe todos os acessos registrados com filtros e estatísticas.

#### Cards de estatísticas (dia atual)

| Card | Dado |
|---|---|
| Registros hoje | Total de entradas criadas no dia |
| Permitidos hoje | Total com `allowed = true` |
| Negados hoje | Total com `allowed = false` |

#### Filtros disponíveis

| Filtro | Campo | Tipo |
|---|---|---|
| Empresa | `company_id` | Select com todas as empresas cadastradas |
| Status | `status` | Todos / Permitido / Negado |
| Data de | `date_from` | Data (YYYY-MM-DD) |
| Data até | `date_to` | Data (YYYY-MM-DD) |

Ao aplicar filtros, o botão `✕` aparece para limpar todos de uma vez.

#### Colunas da tabela

| Coluna | Descrição |
|---|---|
| Data / Hora | Timestamp do registro |
| Alvo | CPF ou nome que foi pesquisado (fonte monoespaçada) |
| Empresa | Nome com link para a página da empresa (pode ser `—` se foi deletada) |
| Funcionário | Avatar + nome com link para o perfil (pode ser `—` se foi deletado) |
| Status | Badge verde `Permitido` ou vermelho `Negado` |
| Motivo | Texto traduzido do código interno |

#### Tradução dos motivos

| Código interno | Exibição |
|---|---|
| `access_granted` | Acesso liberado pelas regras |
| `access_denied` | Bloqueado pelas regras |
| `worker_not_found` | Funcionário não encontrado |
| `company_not_found` | Empresa não encontrada |
| `app_driver_access` | Motorista de aplicativo |
| `freelancer_access_granted` | Liberado pelo contrato de freelancer |
| `freelancer_no_service` | Freelancer sem serviço no horário |
| `one_off_access_granted` | Liberação pontual |
| `one_off_access_used` | Liberação pontual já utilizada |
| `one_off_access_canceled` | Liberação pontual cancelada |
| `one_off_access_expired` | Liberação pontual vencida |
| `ticket_access_granted` | Ingresso válido |
| `ticket_already_used` | Ingresso já utilizado |
| `ticket_not_valid` | Ingresso não está válido (pendente, cancelado ou expirado) |
| `ticket_outside_window` | Ingresso fora do horário de entrada do evento |
| `ticket_not_found` | Código de ingresso que não existe (gravado também na consulta desde 23/11/2026) |

Acessos de **motorista de aplicativo** aparecem nesta mesma tabela: a coluna *Empresa* exibe a tag `Motorista de App`, a coluna *Funcionário* mostra o nome do motorista, e a *Obs* (quando informada) aparece abaixo do motivo.

---

## Locais de acesso

Desde 24/12/2026 o Monitor tem **local**: **Clube** e **Parque Aquático** (o Parque inclui o
Clube). O operador escolhe o local da portaria (tela web: botões no topo, gravado no navegador;
app da guarita: `access_area` em toda chamada) e cada liberação diz onde vale:

| Liberação | Onde se marca o local | Entrada |
|---|---|---|
| Regra de terceirizado (empresa ou individual) e liberação rápida | No formulário da regra / botão "Onde" da liberação rápida | Várias, enquanto as regras liberarem |
| Contrato de freelancer | "Acesso na portaria" no contrato (no lote, um campo para todas as linhas; o aditivo herda) | Várias, na janela do contrato |
| Liberação pontual | "Onde pode entrar" | Várias, no dia |
| Ingresso | Evento, com exceção no tipo | Clube: **uma** por dia; Parque: várias |

Liberação sem local marcado vale **só no Clube** (tudo o que existia antes continua igual). Quem
tem liberação, mas não para o local da consulta, sai **negado** com o motivo
`area_not_allowed` (ingresso: `ticket_area_not_allowed`). Regra de exclusão bloqueia os locais
marcados; bloquear o Clube bloqueia o Parque junto. Detalhes e fases em
[funcionalidades/locais-de-acesso.md](funcionalidades/locais-de-acesso.md).

## Registro de Acesso via API (endpoint único)

Endpoint único usado por integrações (câmera/LPR, totem etc.) para registrar acessos. O **tipo de registro é decidido pelo conteúdo do `target`** enviado no corpo — não há rotas separadas por tipo.

**Rota:** `POST /api/company-access/register-access`

**Local (desde 24/12/2026):** toda chamada da portaria aceita `access_area` (`clube`,
`parque_aquatico`; vazio = `clube`; outro valor = 422). A resposta traz `access_area`
(`code`, `name`) e cada linha traz `areas` (os locais que a pessoa tem agora) e `areas_label`.
Os locais ativos saem em `GET /api/company-access/areas`.

#### Detecção pelo corpo (`target`)

| Formato do `target` | Detecção | Tipo de registro |
|---|---|---|
| CPF (ex: `123.456.789-09`) | regex de CPF (11 dígitos) | **Terceirizado** — funcionário da empresa parceira — **e/ou Freelancer**, pelo contrato, **e/ou Liberação Pontual** do dia (vale o dia todo desde 24/12/2026) **e/ou Ingresso** de evento com a entrada aberta (o registro faz o check-in) |
| Código de ingresso (ex: `CT-48291`, `ct48291`, `48291`; antigo `ING-7KQ2MZ9H`) | 2 letras + 5 números, só 5 números, ou `ING` + 8 letras/números | **Ingresso** daquele código (o registro faz o check-in); sem ingresso, grava `ticket_not_found` no histórico |
| `PLACA.Nome.Obs` (ex: `ABC1D23.João Silva.Entrega`) | 1º segmento é placa válida (Mercosul `ABC1D23` ou antiga `ABC1234`) + há nome | **Motorista de aplicativo** |
| Texto livre (ex: `Acme Serviços`) | qualquer outro caso | **Empresa** — todos os funcionários da empresa |

> A ordem de detecção é: placa → senão CPF/empresa. Como o 1º segmento de um CPF (`123`) nunca é uma placa válida, não há colisão entre CPF e o formato de motorista.

#### Motorista de aplicativo

Ao receber `PLACA.Nome.Obs`, o sistema **cadastra o veículo automaticamente** (caso a placa ainda não exista) e **registra o acesso** naquele momento.

- A **placa** é normalizada (maiúsculas, sem espaços/símbolos) e é a chave única do veículo.
- O **nome** é obrigatório.
- A **Obs** é opcional, um campo de descrição livre gravado no acesso (não no veículo).

```
target: ABC1D23.João Silva.Entrega iFood
         ↓
veículo ABC1D23 cadastrado (se novo) + acesso registrado com obs "Entrega iFood"
```

Resposta (motorista):
```json
{ "found": true, "created": true, "driver": { "id": 1, "plate": "ABC1D23", "name": "João Silva", "obs": "Entrega iFood" } }
```
`created` indica se o veículo foi cadastrado agora (`true`) ou já existia (`false`).

#### Armazenamento (motorista de aplicativo)

- **`app_drivers`** (tabela dedicada): registro do veículo/motorista — `plate` (única), `name`.
- **`company_access_logs`**: o evento de acesso é gravado junto com os acessos de empresas (colunas `app_driver_id` e `obs`), por isso aparece no mesmo Histórico de Acessos.

---