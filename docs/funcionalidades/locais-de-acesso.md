# Locais de acesso (Clube e Parque Aquático)

> Desde 24/12/2026. Módulos afetados: **Externos** (Monitor de Acesso, regras de terceirizados,
> liberação rápida, liberação pontual), **Freelancers** (contrato) e **Ingressos** (check-in).
> Situação: **F0–F5 feitas em 24/12/2026** (tabela no fim). Desde 24/12/2026 os locais se
> cadastram pela tela **Externos › Locais de Acesso** (seção "Cadastro de locais").

## O que é

O Monitor de Acesso deixa de responder só "esta pessoa entra?" e passa a responder
"esta pessoa entra **aqui**?". Cada consulta diz o local da portaria, e cada liberação diz em
quais locais vale. Por enquanto são dois locais:

| Local | Código | Entrada de quem se gasta (ingresso) |
|---|---|---|
| Clube | `clube` | **Única**: entrou, queimou |
| Parque Aquático | `parque_aquatico` | **Múltipla**: entra, sai e volta enquanto o ingresso vale |

**O Parque inclui o Clube:** quem é liberado para o Parque também está liberado para o Clube. O
contrário não vale.

## Regras de entrada (decididas em 24/12/2026)

| Origem | Clube | Parque Aquático |
|---|---|---|
| Ingresso | uma entrada por dia (o check-in de hoje) | várias, dentro da janela de entrada |
| Terceirizado (regras) | várias, enquanto as regras liberam | várias, enquanto as regras liberam |
| Freelancer (contrato) | várias, na janela do contrato | várias, na janela do contrato |
| Liberação pontual | várias, no dia | várias, no dia |
| Carro de aplicativo | como antes | não se aplica |

- **Só o ingresso se gasta.** A liberação pontual **deixa de ser gasta no primeiro registro**
  (mudança da F3): vale o dia todo, como o terceirizado.
- O ingresso que já entrou no Clube continua entrando no Parque. Não ter entrada registrada no
  Clube **não impede** o Parque: uma falha da portaria principal não trava a pessoa no Parque.
- O status `usado` do ingresso continua querendo dizer "entrou no Clube".
- **Sócios ficam fora**: o Monitor não confere sócio (isso é do MultiClubes).
- **Quem escolhe o local é o operador**, na tela web (gravado no navegador) e no app da guarita
  (a guarita do Parque é outra instalação, com token próprio, mas o local não fica preso ao token).
  No app da guarita a troca fica num item "Portaria" do menu de contexto, nunca na tela principal,
  que só mostra o local ativo como texto.
  O local escolhido fica em destaque na tela, e o histórico grava onde cada entrada foi registrada.

## Modelo de dados (F0)

Migration `2026_12_24_100000_create_access_areas_tables.php` (idempotente; os dois locais nascem nela):

| Tabela / coluna | Papel |
|---|---|
| `access_areas` | O catálogo: `code`, `name`, `single_entry` (entrada única para quem se gasta), `sort_order`, `active`. |
| `access_area_includes` | Um local que inclui outro (`access_area_id` inclui `included_area_id`): Parque → Clube. |
| `access_area_grants` | Os locais de cada liberação (polimórfico: `grantable_type`, `grantable_id`, `access_area_id`). **Liberação sem linha = só o Clube** (o comportamento de antes; nada precisa ser migrado). |
| `company_access_logs.access_area_id` | Onde a entrada foi registrada. Nulo nos registros antigos = Clube. |

O modelo é genérico: um terceiro local é cadastrado pela tela **Locais de Acesso** (abaixo), sem
migration e sem código.

## Cadastro de locais (Externos › Locais de Acesso)

Rotas `company.access-areas.*` (`/companies/access-areas`), permissão `externos.locais`
(nasce sem setor, pelo `PermissionCatalogSeeder`), controller
`App\Http\Controllers\Company\AccessAreaController`. Gravar **só** pelo
`App\Services\Access\AccessAreaWriter`:

- **Código** nasce do nome (`Academia Nova` → `academia_nova`, sufixo `_2` se repetir) e **nunca
  muda**: vai na API da guarita e está gravado nas liberações.
- **Nome** único (sem diferenciar maiúsculas).
- **Inclui**: os locais em que quem é liberado para este também entra (o Parque inclui o Clube).
  Vale o fecho (A inclui B, que inclui C). Ciclo (A inclui B, que inclui A) e incluir a si mesmo
  são recusados. O formulário já vem com o Clube marcado no local novo.
- **Ingresso neste local**: "Entra e sai" (como o Parque) ou "Uma entrada por dia". Terceirizado,
  freelancer e liberação pontual sempre entram e saem.
- **Ativo**: desativado some do Monitor, da guarita (`GET /areas`), dos campos "Onde pode
  entrar" e a API recusa o código (422). As liberações gravadas continuam apontando para ele;
  ao editar uma liberação que o marcava, ele sai dela (o campo só mostra os ativos).
- **O Clube é a base**: sempre ativo, entrada única e não inclui nada; nele só mudam o nome e a
  ordem.
- **Não se apaga local**: desativa.

A lista mostra o código, o que cada local inclui (fechado), a regra do ingresso, quantas
liberações marcaram o local (`access_area_grants`) e o status. O texto de ajuda do campo de
locais (`x-access-areas-field`) sai do catálogo ("Parque Aquático inclui Clube.").

Local novo de **entrada única** para ingresso (que não seja o Clube) grava em
`ticket_area_entries`, como o Parque, mas aceita uma entrada por dia (ou uma só, em evento sem
dias): a segunda dá `ticket_already_used`, e o check-in trava a linha do ingresso para dois
registros simultâneos não passarem juntos. Não mexe no status do ingresso nem no Clube.

## Como a portaria decide

- `CompanyService::atArea($code)` define o local da consulta (o controller da API valida
  `access_area`; vazio = Clube). Cada linha passa por `applyArea`: ganha `areas` e
  `areas_label` e, se a pessoa tem liberação mas não para o local, vira negada com
  `area_not_allowed` (+ `area_message`). Todo registro vai pelo `log()`, que grava
  `access_area_id`.
- **Terceirizado** (`workerAreasNow`): regras individuais vigentes, senão as da empresa. Os
  locais são a união das inclusões que batem agora (fechadas) menos as exclusões que batem
  (`AccessAreas::subtract`). A exclusão é gravada **como foi marcada** (`close: false`): marcar
  só o Parque bloqueia só o Parque; marcar o Clube (ou nada, como as regras antigas) bloqueia
  tudo, porque sem o Clube não há Parque. O rótulo da regra é `accessAreasLabel()`.
- **Freelancer**: contratos na janela; vale o que libera o local da consulta. Os locais ficam no
  contrato (`FreelancerService` usa o trait); o aditivo de horário herda os do base; no
  registro em lote, um campo vale para todas as linhas.
- **Liberação pontual**: `OneOffAccess` usa o trait; `status()` não tem mais "utilizada";
  `consume()` só confere e marca a primeira entrada; `scopeOpen` = não cancelada.
- **Ingresso** (`TicketCheckinService`): `areasFor($ticket)` = locais do tipo, senão do evento
  (`AccessAreas::firstGranted`); `evaluate($ticket, $at, $area)` e
  `checkIn(..., $force, $area)`. Local fora do ingresso = `ticket_area_not_allowed`. Local de
  entrada única (Clube) = a regra de sempre em `ticket_checkins`. Local de entrada múltipla
  (Parque) = válido e na janela entra; cada entrada é uma linha de `ticket_area_entries`
  (sem trava), o status não muda e o Clube não conta. `areaCounts()` conta pessoas e entradas
  (tela de check-in e dashboard do evento) em todo local que não é o Clube.
  **`ticket_checkins` é o Clube**; outro local de entrada única vai para
  `ticket_area_entries`, uma por dia (ver "Cadastro de locais").
- **Carro de aplicativo**: sem mudança (só grava o local no histórico).
- **SIV**: a correlação com o estacionamento só usa registros do Clube
  (`CompanyAccessLog::atArea('clube')`); o do Parque é de quem já está dentro.
- **Dashboard** geral: permitidos e negados de hoje somam os dois locais; por local, use o filtro
  do Histórico.

## Telas

| Tela | O que mudou |
|---|---|
| Monitor de Acesso | Botões "Local desta portaria" no topo (gravado no navegador, `localStorage` `lara.accessMonitor.area`); o local vai em toda consulta e registro; cada linha mostra os locais e, se negado pelo local, "Não liberado para …". |
| Histórico | Filtro **Local** (registro sem local = Clube) e o local abaixo da hora quando não é o Clube. |
| Regras de acesso (empresa e funcionário) | Campo **Locais** (caixas soltas); selo com os locais no cartão da regra. |
| Liberação rápida | Botões **Onde**: "Clube" ou "Clube + Parque Aquático". |
| Liberação pontual | Campo **Onde pode entrar**; lista mostra os locais e a "primeira entrada". |
| Contrato de freelancer (e lote) | Campo **Acesso na portaria** (fora do contrato assinado, que não muda). |
| Evento e tipo de ingresso | **Locais de acesso dos ingressos** no evento; no tipo, vazio = os do evento; selo no tipo com local próprio. |
| Check-in dos ingressos | Seletor **Local**; "Registrando no: …"; contagem do Parque (pessoas e entradas). |
| Dashboard do evento | Linha do Parque por dia: pessoas e entradas. |
| **Locais de Acesso** (Externos) | Lista e cadastro dos locais: nome, ordem, o que inclui, ingresso (entra e sai × uma entrada por dia), ativo. |

O campo de locais é o componente `x-access-areas-field` (marcar o Parque marca o Clube;
`:linked="false"` nas regras; `inherit` no tipo de ingresso). Validação:
`AccessAreas::validationRules()`.

## API

- Portaria (`/api/company-access/*`, Lara Externos): `access_area` em toda chamada;
  `GET /areas`; `access_area` na resposta; `areas`/`areas_label` nas linhas; motivos
  `area_not_allowed` e `ticket_area_not_allowed`. Prompt:
  [prompts/LaraExternos/locais-de-acesso-portaria-prompt.md](../prompts/LaraExternos/locais-de-acesso-portaria-prompt.md).
- Site (`/api/tickets/*`, NextJS): `areas` nos tipos do evento e nos ingressos (`code`, `name`,
  `single_entry`). Prompt: [prompts/NextJS/ingressos-locais-de-acesso-prompt.md](../prompts/NextJS/ingressos-locais-de-acesso-prompt.md)
  (v15 do [ingressos-site-prompt.md](ingressos-site-prompt.md)).

## Peças (F0)

| Arquivo | Papel |
|---|---|
| `app/Models/Access/AccessArea.php` | O local (`CLUBE`, `PARQUE_AQUATICO`, `includes()`). |
| `app/Services/Access/AccessAreas.php` | **Toda** conta de local passa por aqui: `closure` (fecha pela inclusão; vazio = Clube), `grants`, `resolve` (local da consulta: vazio = Clube, desconhecido ou inativo = null), `label`. Sem a tabela (testes que sobem só parte do banco), tudo vale como Clube. Registrado como `scoped` no `AppServiceProvider` (lê o catálogo uma vez por requisição). |
| `app/Models/Concerns/GrantsAccessAreas.php` | Trait da liberação: `accessAreas()`, `grantedAccessAreaCodes()` (já fechado), `syncAccessAreas($codes)` (grava fechado). Gravar locais de uma liberação só por ele. |

| `database/migrations/2026_12_24_100100_create_ticket_area_entries_table.php`, `app/Models/Ticket/TicketAreaEntry.php` | Entradas do ingresso no Parque (entrada múltipla). |
| `resources/views/components/access-areas-field.blade.php` | O campo de locais dos formulários. |
| `app/Services/Access/AccessAreaWriter.php`, `app/Http/Controllers/Company/AccessAreaController.php`, `resources/views/companies/access-areas/` | Cadastro de locais (tela Locais de Acesso). |

Testes: `tests/Unit/AccessAreasTest.php` (fecho, ciclo, local independente),
`tests/Feature/AccessAreasCatalogTest.php` (migration, fecho, local inativo, trait, sem tabela),
`tests/Feature/AccessAreasPortariaTest.php` (regras, exclusão, API, histórico),
`tests/Feature/OneOffAccessTest.php` (o dia todo, local) e
`tests/Feature/Tickets/TicketAccessAreasTest.php` (Clube uma vez, Parque várias, tipo × evento,
monitor, local novo de entrada única) e `tests/Feature/AccessAreaRegistryTest.php` (cadastro:
código, nome único, ciclo, Clube travado, desativar, telas).

## Plano das fases

| Fase | Conteúdo | Situação |
|---|---|---|
| **F0 Base** | Tabelas, os dois locais, `AccessAreas`, trait, coluna no histórico, testes | feita (24/12/2026) |
| **F1 Monitor** | Seletor de local na tela (gravado no navegador, em destaque); `access_area` na API da portaria (vazio = Clube; desconhecido = 422); cada linha da resposta com `areas` e `allowed` para o local da consulta; motivo `area_not_allowed`; `access_area_id` no histórico e filtro por local; prompt para o app da guarita (`docs/prompts/LaraExternos/`) e o consolidado `docs/externos-prompt-portaria-geral.md` | feita (24/12/2026) |
| **F2 Externos** | Locais nas regras (empresa e individual) e na liberação rápida; `validateRulesForAccess` devolve o conjunto de locais liberados agora (união das inclusões que batem, menos as exclusões — excluir o Clube derruba o Parque); selo "Clube" / "Clube + Parque Aquático" na lista e nos perfis | feita (24/12/2026) |
| **F3 Pontual e Freelancer** | Campo de local nos dois cadastros (freelancer: no contrato); liberação pontual deixa de ser gasta no registro e vale o dia todo | feita (24/12/2026) |
| **F4 Ingressos** | Local no evento, com exceção por tipo; check-in do Clube continua único por ingresso e dia; entradas no Parque gravadas à parte, sem trava; tela de check-in do Lara com local; dashboard do evento com "entraram no clube" e "entradas/pessoas no parque"; `areas` na API `/api/tickets/*` e prompt para o site (`docs/prompts/NextJS/`) e para a guarita | feita (24/12/2026) |
| **F5 Fechamento** | Dashboard (ficou somando os dois locais; por local, o filtro do Histórico), conferir o SIV (a correlação com o estacionamento só olha o Clube), guias `docs/guias/externos.md`, `docs/guias/ingressos.md` e freelancers, resumos dos módulos | feita (24/12/2026) |
