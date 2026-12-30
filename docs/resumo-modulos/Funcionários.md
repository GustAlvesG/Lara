# Funcionários — resumo para quem vai mexer

Documentação completa: [docs/funcionalidades/funcionarios.md](../funcionalidades/funcionarios.md).

## Em uma frase

Cadastro do RH (`/funcionarios`, rotas `employees.*`, permissão `funcionarios.gerenciar`) de
quem trabalha no clube — matrícula, CPF e setor — que **autentica** o funcionário no pedido de
carro de aplicativo (WhatsApp) e na frota (SIV). Tem CRUD, férias/afastamentos, soft delete com
restauração e **importação em massa por .xlsx**.

## Regras que costumam pegar

- **Funcionário não é usuário.** Os dois só se ligam quando `users.matricula` =
  `employees.employee_code` (`Employee::user()`, hasOne). Não há coluna de vínculo nem botão de
  vincular. `users.matricula` tem 5 caracteres: matrícula mais longa nunca casa.
- **Setor do funcionário → usuário, nunca o contrário.** `EmployeeSectorSync` coloca o usuário
  de mesma matrícula no setor do funcionário (colaborador), só acrescentando, só para funcionário
  ativo. Chame-o **explicitamente** depois de gravar — não há evento de model, de propósito: o
  `User` mora na conexão `mysql`, e um gancho no `saved` faria todo teste que cria funcionário
  abrir essa conexão. A gravação passa por `AccessManager::addMemberFromEmployee` (auditoria).
- **Apto = `Employee::scopeEligible()` / `blockReason()`.** Bloqueia: excluído, rescisão em vigor,
  férias ou afastamento vigentes. Quem precisa "funcionário que pode usar algo" usa esses dois,
  nunca `active()` sozinho.
- **CPF é gravado só com dígitos** (mutator em `Employee::cpf()`). Compare direto com
  `Cpf::digits($entrada)`; para exibir, `Cpf::format()`.
- **Matrícula é única contando os excluídos** (índice do banco). Recadastrar excluído estoura;
  restaure. A planilha recusa matrícula de excluído pelo mesmo motivo.
- **Datas no SQLite**: compare `date` com `whereDate`, não `where` — no SQLite a data é gravada
  com hora e a comparação de texto erra (já pegou `EmployeeAbsence::scopeCurrent`).
- **Setor com funcionário não se exclui** (`SectorController::destroy` + FK `restrictOnDelete`
  no MySQL quando a migration conseguiu aplicar).
- A importação do Banco de Horas (`CompTimeService::upsertEmployee`) ainda cria/atualiza
  funcionários, mas **não troca o setor** de quem já tem e não dispara a regra do usuário.

## Escala (desde 21/12/2026)

Documentação completa: [docs/funcionalidades/escala-funcionarios.md](../funcionalidades/escala-funcionarios.md).

- **O setor monta a escala do mês** (`/funcionarios/escalas`, rotas `work-schedules.*`); o RH só
  lança férias e afastamentos, que na escala **apenas avisam**. Régua do setor em
  `ScheduleAccess` (`funcionarios.escala.todas` alcança todos). Permissões: `funcionarios.escala.editar`,
  `.publicar` (desde 23/12/2026 = enviar ao RH), `.aprovar` (RH aprova = publica, ou devolve com motivo), `.todas`, `.regras`; o menu pede `acessar-escalas` (ANY_OF).
- **Perfil**: `employees.work_model` (`5x2`/`12x36`) e `employees.sex` (`M`/`F`). Sem eles, quem
  tem dia marcado bloqueia a publicação.
- **Travas** em `App\Services\WorkSchedule\Rules\*`, listadas em `ScheduleValidator::rules()`: a mesma
  lista confere a grade no salvamento automático (`PUT` em JSON devolve a conferência; `POST …/validar`
  confere sem gravar) e na publicação. A grade é um quadro de pintar com estado no navegador; o
  padrão em lote é `POST …/padrao` em JSON com `employee_ids[]`, que só devolve os dias
  (`previewPattern`, não grava). "Visualizar" abre a última versão publicada em nova guia; a
  grade rola só na horizontal (cabeçalho/rodapé acompanham a página por JS), tem modo Siglas, semana
  recolhível pelo "Sem." (`data-wk`, só desenho) e domingos numerados ("1º Dom"); a tela
  da versão é por semana (mês inteiro num botão). Filtros de nome/matrícula (digitado), função (`position`, várias) e modalidade só escondem
  linhas no navegador; o que for "em lote" na tela alcança só as visíveis. O motor é
  **puro** (teste Unit sem banco); `ScheduleContextBuilder` é quem lê o banco, inclusive os dias de
  outras escalas do funcionário (borda do mês, outro setor).
- **Números com vigência** em `work_schedule_rules` (EC 141/2026: 42h desde 16/12/2026, 40h desde
  16/12/2027; 8h24/dia pela liminar do STF). Nunca escreva 44h, 42h, 8h24 ou 220 no código.
- 5x2: 8h24 + 1h de intervalo (descontado sozinho por `WorkTime`; o setor pode ter intervalo
  próprio, de 1h a 2h, em `sectors.work_schedule_break_minutes`, marcado pelo RH — use sempre
  `ScheduleContext::limitsOn()`, que já aplica o do setor), 42h de **segunda a domingo**, 2
  folgas. A semana que atravessa o mês soma o rascunho da escala vizinha (`ScheduleContextBuilder`,
  14 dias para cada lado, qualquer setor); a grade mostra esses dias só para leitura
  (`WorkScheduleController::edgeDays/edgeEntries`). Setor com **compensação semanal** (`sectors.work_schedule_compensation`, marcado pelo RH
  em Regras da Escala): o dia vai até o limite + `compensation_extra_minutes` da regra (2h), via
  `Limits::dailyCap()`; a semana não muda. Os dias de compensação se marcam **na grade** (pincel
  Compensação): valor do dia `"<shift_id>@<ajuste>"`, gravado em `work_schedule_entries.compensation_minutes`
  com `end_time` já ajustado; nada de turno especial. **Método manual** (22/12/2026): a folha
  "Digitar horários" põe `"HH:MM-HH:MM"` no dia (`WorkScheduleService::parseManual`), gravado com
  `work_shift_id` nulo; mesmas travas, intervalo automático, ✎ na grade. A grade mostra entrada/saída em cada dia e a coluna **Sem.**
  (total seg–dom, com o mês vizinho) depois de cada domingo. PDF da versão: A4 em pé, semanas de segunda a
  domingo (desde 23/12/2026), `HH:MM a HH:MM`, e `?funcionarios[]=` para tirar só de alguns. 12x36: plantão de até 12h e 36h de descanso, **sem** trava semanal e sem aviso de média
  mensal. Todos: 11h entre turnos, 6 dias seguidos (`Limits::MAX_CONSECUTIVE_DAYS`, teto da CLT; foi 5 por algumas horas em 23/12/2026), funcionária com 2 domingos de folga no mês.
- **Compensação por funcionário** (30/12/2026): `employees.work_schedule_compensation`, marcada na ficha, soma-se à do
  setor. Pergunte sempre ao `ScheduleContext::compensates($employee)`, nunca só à marca do setor.
- **Ajustes de 28/12/2026**: (1) `employees.trust_position` (cargo de confiança) fica fora de toda escala via
  `Employee::scopeOnSchedules()` em `WorkSchedule::employees()` e dispensa o `work_model`; (2) o 5x2 tem
  **exatamente** as folgas da regra: `WeeklyRestRule` (mínimo) e `WeeklyRestMaxRule` (máximo; ausência, feriado,
  fora do contrato e mês vizinho sem nada marcado não contam) — em teste que publica, monte o mês inteiro;
  (3) limite de horas por setor (`sectors.work_schedule_daily_minutes`/`_weekly_minutes`), sempre por
  `limitsOn()`, nunca acima da regra; (4) rascunhos com nome (`work_schedule_drafts`, `saveDraft`/`loadDraft`…),
  cópias da grade: a grade em uso continua em `work_schedule_entries`; (5) prévia do PDF sem publicar
  (`work-schedules.preview`, `pdf.blade.php` com `$version` nulo).
- **Ajustes de 29/12/2026** (valem sobre o item 2 acima): folga **a mais** (`WeeklyRestMaxRule`) só **avisa**; a
  semana sem nenhum dia marcado não é conferida (mês em branco não acusa nada); e o RH cadastra **folgas
  concedidas pelo clube** em Regras da Escala (`granted_days_off`, `GrantedDayOff`, `rules.days-off.*`), que não
  contam no máximo de quem está de folga nelas — use `ScheduleContext::isRestFree()`. O mínimo continua bloqueando.
- **PDF em quatro formatos** (30/12/2026): `?formato=` semanal (padrão), mes, individual ou turno (`ScheduleSheet::FORMATS`,
  `pdf.blade.php` + `pdf/*.blade.php`). Nenhum leva total por pessoa: totais só na tela (`partials/month-totals` e coluna
  Mês da grade, `ScheduleSheet::totals`), e só para o coordenador do setor e o RH (`ScheduleAccess::seesTotals`). A prévia
  oferece os mesmos formatos (`partials/preview-picker`). `snapshot.day_status` diz se o dia é férias, afastado ou fora do contrato.
- Aprovação do RH (23/12/2026): setor `submit` → status `pending` (grade travada; `saveGrid`/`applyPattern`
  recusam) → RH `approve` (cria a versão; confere de novo) ou `returnToSector` (motivo obrigatório,
  `return_reason`); o setor pode `recall`. Fila "Aguardando a aprovação do RH" no alto da lista.
  Desde 28/12/2026 o `WorkScheduleNotifier` avisa (sino + pop-up do layout, `WorkScheduleReview`
  com `popup: true`): envio → quem tem `.aprovar` e alcança o setor; aprovação/devolução → quem
  enviou. Respondida ou retirada, o "para aprovar" pendente vira lido. Aviso nunca derruba o fluxo.
  O `popup: true` também manda push no computador (docs/funcionalidades/notificacoes-push.md).
- Gravar só pelo `WorkScheduleService`. Versão publicada (`work_schedule_versions`) é imutável;
  mudar gera a seguinte, com motivo. A notificação da publicação aos usuários de mesma matrícula
  está **desligada** desde 21/12/2026 (`WorkScheduleService::NOTIFY_ON_PUBLISH`); a "Minha escala"
  (`/minha-escala`, sem permissão, só versão publicada) continua, sem item no menu.
- Rotas da escala ficam **antes** do grupo `employees.*`, senão `/funcionarios/{employee}` casa
  "escalas".

## Completar modelo e sexo em lote

`/funcionarios/completar` (`employees.bulk-profile`, mesma permissão `funcionarios.gerenciar`):
tabela com botões de opção para modelo de trabalho e sexo, 100 por página, por padrão só os ativos
incompletos (`Employee::scopeIncompleteProfile`). O JS desabilita as linhas sem mudança antes do
envio (por causa do `max_input_vars`); o `updateBulkProfile` ignora valor vazio, então nunca apaga.

## Planilha

`EmployeeImport` (base `SpreadsheetImport`, tudo-ou-nada). Chave = matrícula: nova cria, existente
atualiza; opcional em branco não apaga. Setor pelo nome, precisa existir. Colunas: Matrícula,
Nome, CPF, Setor (obrigatórias), Cargo, Data de admissão, Modelo de trabalho (`5x2`/`12x36`,
aceita "12 x 36"), Sexo (`M`/`F`/Masculino/Feminino) e Cargo de confiança (Sim/Não) — os três últimos opcionais na planilha e
os dois primeiros, obrigatórios na tela. O bloco de tela é o
`freelancer/partials/import-card` reaproveitado.

## Integrações (mexeu aqui, olhe lá)

- **Uber** (`MemberValidator`): status novo `funcionario_bloqueado` com motivo em
  `member_validation_detail` e `employee_id` no pedido. A API da portaria manda os dois campos —
  mudança de contrato com a aplicação da guarita (prompt em `docs/funcionarios-prompt-portaria.md`).
- **Frota** (`FleetService::resolveDriver`): `driver_blocked` (403) e, com
  `FLEET_REQUIRE_EMPLOYEE=true`, `driver_not_employee` (422). `/api/fleet/drivers` só devolve
  aptos e traz `sector`.

## Testes

`tests/Feature/Employees/EmployeeModuleTest.php`, `WorkScheduleModuleTest.php` e
`tests/Unit/WorkSchedule/ScheduleRulesTest.php` (Feature com `MigratesAccessSchema` +
`SharesSqliteWithUserConnection`; migra também notificações e avisos porque as telas desenham o
layout). Rode com `php -d memory_limit=1G vendor/bin/phpunit` — o `artisan test` não repassa o
limite de memória.
