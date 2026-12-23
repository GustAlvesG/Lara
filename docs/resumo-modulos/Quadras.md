# Quadras — resumo para quem vai mexer

Até 26/11/2026 este módulo era **Reservas** e incluía os espaços sociais; desde então eles são o módulo
[Espaços Sociais](Espa%C3%A7os%20Sociais.md) (mesmas permissões `reservas.*`, mesmas rotas). O código é compartilhado:
`PlaceGroup.category` separa os dois, e tudo que é de quadra filtra `sport()`.

Documentação completa: [agendamento.md](../funcionalidades/agendamento.md) (grade de horários,
colisão, preço proporcional, e-mails), [espacos-e-grupos.md](../funcionalidades/espacos-e-grupos.md)
(cadastro base) e [socios.md](../funcionalidades/socios.md) (login do sócio, JWT).

## Identidade visual (11/11/2026)

Quadras e Espaços Sociais têm desenho próprio, na mesma pegada do SIV (pedido do usuário). A ideia é a quadra.
Peças em `resources/css/app.css` (bloco "Reservas", tokens `--res-court`/`--res-clay`, escuros
nos dois temas, texto sempre branco):

- `res-court`: faixa verde com as linhas da quadra (contorno, meio e círculo, em `::before`/`::after`
  com `z-index: -1` — o conteúdo não precisa de nada). Na agenda leva a foto da arena de areia do
  clube (`public/images/auth/arena-areia.jpg`, `res-court-photo`, só no lg+).
- Agenda (`location/partials/header`): o dia em letra grande, troca de dia, PDF do dia e
  Configurações dentro da faixa, a **ocupação do dia** somando todos os locais (mesma regra de
  estado do `time-card`: bloqueado, confirmado `status 1`, pendente, passado, livre; ocupação =
  reservados ÷ reserváveis, sem bloqueados e passados) e atalhos `#mod-<slug>` para as
  modalidades. Cada local ganha a `res-strip` (uma casa por horário, `data-s` = estado).
- Gestão da reserva (`location/schedule/show`, refeita no `x-page`): o "ingresso" (`res-ticket`,
  recortes laterais por máscara em `--cut`, picote `res-perforation`, carimbo `res-stamp`),
  auditoria em linha do tempo e os painéis de vinculados, cancelamento e baixa manual — campos,
  nomes e regras iguais aos de antes.
- Espaços Sociais (ver [Espaços Sociais](Espa%C3%A7os%20Sociais.md)): a fila (contato atrasado, aguardando contato, em análise, aguardando
  pagamento) virou números grandes na faixa, cada um filtrando a lista.
- Todos os Agendamentos, Pagamentos, Contas do site e Locais e Grupos ficam com o padrão do sistema.

## Em uma frase

O sócio reserva quadras (por horário) pelo **app/site de locação** (Next.js, API com `api_token` +
JWT `login_token`); o painel do Lara mostra a agenda, cria reservas no balcão, cancela com
estorno na **Rede (Itaú)**, dá baixa manual do que foi pago fora da plataforma e configura
grupos, espaços e regras. A reserva confirmada também
acende a luz (Home Assistant) e é o que vincula os clipes do RePET.

## Telas e permissões

| Aba / tela | Rotas | Permissão |
|---|---|---|
| Novo Agendamento | `schedule.index` (agenda do dia), `schedule.create`, `schedule.store.web` | `reservas.agendamentos` |
| Todos os Agendamentos | `schedule.list`, `schedule.show`, `schedule.update` (cancelar) | `reservas.agendamentos` |
| Pagamentos | `payment.index`, `payment.show` (consulta ao vivo na Rede), `payment.export` (CSV, desde 04/11/2026) | `reservas.pagamentos` |
| Estorno | `payment.refund` | `reservas.pagamentos.estornar` |
| Baixa manual (pago fora da plataforma; botões no detalhe do agendamento e da reserva social) | `payment.manual` | `reservas.pagamentos.baixa-manual` |
| Locais e Grupos (aba desde 14/10/2026; também pelo botão Configurações da agenda). Desde 26/11/2026 `place-group.index` lista só os grupos esportivos (`PlaceGroup::sport()`); os sociais estão em `social-booking.groups` | `place-group.*`, `schedule-rules.store` | `reservas.configurar` |
| Contas do site (desde 23/10/2026: senha provisória, e-mail, cadastro manual, duplicadas — ver [Contas do site](Contas%20do%20site.md)) | `site-accounts.*` | `reservas.contas-site` |
| Luz da quadra na agenda (desde 05/11/2026; faixa no cartão da quadra com contator) | `schedule.lights.store` (`ScheduleLightingController`) | `reservas.luz` (+ `reservas.agendamentos` do grupo) |

Pagamentos saiu de Reservas em 13/11/2026: é **Financeiro › Reservas** (`/financeiro/reservas`; `/payments` redireciona), com os mesmos nomes de rota. Ver [Financeiro](Financeiro.md). A baixa manual continua em `POST /payments/manual`.

Menu (26/11/2026, `App\View\Navigation`): o módulo **Quadras** tem Novo Agendamento, Todos os Agendamentos, Contas do site
e Locais e Grupos. Contas do site serve aos dois módulos e fica só aqui (o índice do menu é por nome de rota: a mesma
rota em dois módulos faria a capa cair no primeiro); a lista social tem um botão de atalho. As telas de criar, editar e
detalhe de grupo (`place-group.*`) caem na aba Locais e Grupos de Quadras mesmo para grupo social — o menu não consulta
o banco; o "voltar" do detalhe usa `PlaceGroupController::listRoute($category)`, e `store`/`update` voltam para a lista
da categoria. A chave do módulo no painel (`Str::slug(label)`) passou de `reservas` para `quadras`: a ordem salva por
quem tinha arrastado o módulo Reservas cai para o padrão. Na tela Setores, as permissões aparecem nos grupos
"Quadras", "Espaços Sociais" e "Quadras e Espaços Sociais" (`reservas.configurar` e `reservas.pagamentos.baixa-manual`,
que valem para os dois).

## Modelo

- `PlaceGroup` (grupo: duração do slot, horário, janela de venda do dia, antecedência mín./máx.,
  `daily_limit`, dias da semana via `Weekday`) → `Place` (espaço: preço, status, contator,
  `self_service_lighting`; scope global em ordem alfabética) → `ScheduleRules` (`include`/`exclude`).
- `Schedule` (reserva, um registro **por horário**), `SchedulePayment` (pagamento, N reservas),
  `Status`, `Member` (sócio local; dados vêm do MultiClubes).
- **Status:** 0 cancelado, 1 confirmado, 3 pendente, 4 expirado. O **4 é escondido por global
  scope** do `Schedule` — consultas que precisam dele usam `withoutGlobalScopes`.

## Baixa manual de pagamento (desde 19/10/2026)

- `App\Services\ManualPaymentService::record(scheduleIds, data, userId, notify)`: cria um
  `SchedulePayment` status 1 com `is_manual`, `recorded_by`, `manual_notes`, sem
  `payment_integration_id`; liga os schedules e põe status 1. Linhas travadas com
  `lockForUpdate` (corrida com o pagamento do site).
- Aceita schedules do mesmo sócio, em status 1 ou 3, sem pagamento. Social: sozinho, em
  `awaiting_payment`, valor = `total`; chama `SocialBookingService::markPaid`.
- E-mail: social → `social.confirmed`; quadra → `schedule.confirm` só para os que estavam
  pendentes (3). Recusas são `ManualPaymentException` (mensagem de tela).
- Formas: `SchedulePayment::MANUAL_METHODS` (`manual_cash`, `manual_pix`, `manual_card`,
  `manual_transfer`, `manual_other`); rótulos em `METHOD_LABELS` / `methodLabel()`.
  `is_manual` está **fora do fillable**: o `POST /api/schedule/payment` não cria baixa manual.
- Sem Rede: `isOnline()` esconde consulta/estorno; `RedeItauService::refundPayment` recusa
  pagamento manual com `InvalidArgumentException`.

## Pagamentos: período e extração (desde 04/11/2026)

- `App\Services\SchedulePaymentReport` é a **fonte única dos filtros** da tela `payment.index` e do CSV
  `payment.export` (`GET /financeiro/reservas/exportar`, mesma permissão `reservas.pagamentos`, rota declarada antes de
  `/{schedulePayment}`): `member`, `status_id`, `payment_method` (`manual` = toda baixa manual), `date_from`/`date_to`
  (Y-m-d; o "até" vale o dia inteiro) e `period_by` — `paid` (padrão, `paid_at`) ou `use`
  (`schedules.start_schedule`, via `whereHas`). Filtro novo entra no `query()` e vale para os dois.
- CSV (`;`, BOM, vírgula decimal sem milhar): **uma linha por horário** (`HEADER`), em ordem de horário, com grupo,
  local, data, início, fim (com data quando vira o dia), valor e status do horário. `Valor pago` e `Estornado` só
  na primeira linha do pagamento (a soma fecha). Pagamento sem horário sai numa linha com as colunas do horário
  vazias. Percorre com `lazy(500)`.
- A lista ganhou a coluna "Local e horário" (até 2 horários; "+ N horários" leva ao detalhe).
- Não mexe na API do site: nenhum prompt para o agent do Next.js.
- Testes: `tests/Feature/Payments/PaymentReportTest.php` e `ReservasScreensTest::test_pagamentos_com_busca_e_metodo_por_extenso`.

## Luz da quadra pela agenda (desde 05/11/2026)

Faixa **Luz da quadra** no cartão de cada quadra com `contactor_id` em `/schedule`: campo de
minutos + **Acender**. `ScheduleLightingController@store` grava o **comando manual do Home
Assistant** (`ManualCommandService::apply(..., 'on', $minutes, 'Agenda de reservas', user_id)`):
um comando substitui o anterior, então acender quadra acesa **renova** o prazo para a nova
minutagem a partir de agora (pode encurtar). Prazo de 1 a `home_assistant.manual_max_minutes`
(720), truncado na meia-noite; o campo vem com `manual_default_minutes` (120). Recusa volta como
`warning` de sessão (a agenda não mostra `$errors`). O estado mostrado vem de
`ContactorStateResolver::resolveAll` (`ScheduleController::lightsFor`), só para quem tem
`reservas.luz`; se o cálculo falhar, a agenda abre sem a faixa. Os `<form>` ficam fora de
`#agenda` (atributo `form=` nos campos — o cartão já é um `<form>`). O Lara não aciona o relé:
o HA aplica no polling. Ver [Home Assistant](Home%20Assistant.md).

## Imagens de grupo e espaço (desde 19/10/2026)

`image_vertical`, `image_horizontal` e `places.image` guardam **nome de arquivo** (`public/images`)
**ou URL** `https://` (imgur, postimg…). Grave com `ImageSource::resolve($request, $campo, $atual)`
(arquivo em `$campo`, link em `{$campo}_url`; páginas do imgur/postimg viram link direto; erro
como `ValidationException` no `{$campo}_url`) e leia com `ImageSource::url()`. As leituras
antigas com `str_contains(..., 'http')` continuam certas. Na API da iluminação há `image_url`.
`PlaceGroupService::store` passou a gravar as imagens (antes gravava o objeto do upload).

## Regras que costumam pegar

- **Regra de locação** (bloqueio ou horário extra): gravar só pelo `ScheduleRuleWriter`, que
  também cria, reescreve e apaga o agendamento de luz do Home Assistant amarrado ao bloqueio
  (`home_assistant_overrides.schedule_rule_id`). Validação no `ScheduleRuleRequest`; tela com
  envio por `fetch` (JSON). Detalhes em `docs/funcionalidades/espacos-e-grupos.md` §3
  (desde 23/12/2026).

- **Grade** em `ScheduleRulesService::getTimeOptions()`: slots → dia da semana → janela de venda
  → antecedência → include/exclude → colisão → encerrados → preço.
- **Colisão** (`checkColide`) compara só as horas no espaço; cancelado e expirado não ocupam.
- **Preço proporcional**: horário já começado continua à venda, cobrado minuto a minuto pelo
  tempo restante (`SchedulePricingService`). A venda fecha em `fim − HOLD_MINUTES`.
  **O preço é sempre recalculado no servidor** na gravação; o que o cliente manda não vale.
- **Hold:** a reserva nasce pendente (3); `app:expire-pending-schedules` (a cada minuto) passa a
  4 o que passou de `ExpirePendingSchedules::HOLD_MINUTES` (10 min). Mudar o hold muda a janela
  de venda junto.
- **E-mail** sai pelo status gravado, num ponto só (`SchedulesService::notifyScheduleStatus`):
  `schedule.pending`, `schedule.confirm` (disparado no pagamento, fora da transação) e
  `schedule.cancel` (depois da tentativa de estorno, anunciando só o que foi devolvido).
- **Limite diário** por sócio no grupo (`daily_limit`).
- Endpoints do app que **não** pedem `login_token` (`withoutMiddleware`): `POST /api/schedule`,
  `/api/member/by-title`, `/api/schedule/time-options`, `/api/schedule/home-assistant/automation`.
- O `POST /api/schedule/place` é um GET disfarçado (comentário no código).

## Integrações

| Rota | Papel |
|---|---|
| `/api/places*`, `/api/place/{id}` | Grupos e espaços para o app. |
| `/api/schedule*` | Criar, listar por espaço/sócio, mudar status, excluir pendente. |
| `/api/social/*`, `/api/social-showcase*` | Espaços sociais — ver [Espaços Sociais](Espa%C3%A7os%20Sociais.md). |
| `POST /api/schedule/payment` | Pagamento (`SchedulePaymentController::store`) — confirma e manda o e-mail. |
| `GET /api/schedule/generate-pdf` | PDF da agenda do dia. |
| `/api/login`, `/api/register`, `/api/check-member`… | Sócio (`MemberAuthController`); JWT no header `Session`, vence no fim do dia. |

Rede: `RedeItauService` (token em cache 55 s, `getTransaction`, `refundPayment` total/parcial,
`beginRefund` em lote).

## Peças

| Arquivo | Papel |
|---|---|
| `app/Http/Controllers/ScheduleController.php`, `ScheduleRulesController.php`, `PlaceGroupController.php`, `PlaceController.php` | Painel e API. |
| `app/Http/Controllers/ScheduleLightingController.php` | Acender a luz da quadra pela agenda. |
| `app/Http/Controllers/SchedulePaymentController.php` | Pagamento, baixa manual (`storeManual`), consulta na Rede, estorno. |
| `app/Services/SchedulesService.php`, `ScheduleRulesService.php`, `SchedulePricingService.php`, `PlaceGroupService.php`, `PlaceService.php` | Regras. |
| `app/Services/ScheduleRuleWriter.php`, `app/Http/Requests/ScheduleRuleRequest.php` | Gravação e validação das regras de locação (com a luz do bloqueio). |
| `app/Services/RedeItauService.php`, `SchedulePaymentService.php`, `ManualPaymentService.php` | Pagamento. |
| `app/Services/SchedulePaymentReport.php` | Filtros da lista de pagamentos e extração CSV. |
| `resources/views/payments/partials/manual-fields.blade.php` | Campos da baixa manual (forma, data, comprovante). |
| `app/Console/Commands/ExpirePendingSchedules.php` | Expira o hold (agendado). |
| `app/Services/Social/*`, `app/Models/Social/*`, `app/Http/Controllers/Social/*`, `Api/SocialBookingApiController.php` | Espaços sociais. |
| `app/Console/Commands/ExpireSocialBookings.php` | Expira reserva social aprovada e não paga no prazo. |
| `resources/views/location/social/*`, `emails/social/status.blade.php` | Telas e e-mail dos espaços sociais. |
| `resources/views/location/*` (agenda, `schedule/`, `placeGroup/`, `place/`, `rule/`), `payments/*` | Telas. |

## Testes

`tests/Feature/ScheduleInProgressSlotTest.php`, `tests/Unit/ScheduleProportionalPriceTest.php`,
`tests/Unit/ScheduleNotificationTest.php`, `tests/Feature/Rebrand/ReservasScreensTest.php`,
`tests/Feature/Social/*` (fluxo e API, sobre as migrations reais via `Tests\Concerns\CreatesSocialBookingSchema`),
`tests/Feature/Rebrand/EspacosSociaisScreensTest.php`, `tests/Feature/Payments/ManualPaymentTest.php`,
`tests/Feature/Rebrand/BaixaManualScreensTest.php`, `tests/Feature/Payments/PaymentReportTest.php`,
`tests/Feature/ScheduleLightingTest.php`, `tests/Feature/ScheduleRuleWriterTest.php` (regras de locação e luz do bloqueio).
Confira o isolamento SQLite do `phpunit.xml` antes de rodar.
