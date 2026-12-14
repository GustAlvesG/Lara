# Espaços Sociais — resumo para quem vai mexer

Documentação completa: [espacos-sociais.md](../funcionalidades/espacos-sociais.md). Guia do usuário:
[docs/guias/espacos-sociais.md](../guias/espacos-sociais.md). Até 26/11/2026 era a aba Espaços Sociais do módulo
Reservas (hoje [Quadras](Quadras.md)): o código é o mesmo das quadras (`PlaceGroup`, `Place`, `Schedule`), separado por
`PlaceGroup.category = social`.

## Em uma frase

Churrasqueiras e salões, reservados **o dia inteiro** com pré-reserva → contato → contrato (assinado no Lara pelo
modelo de Assinaturas do grupo/espaço, ou feito fora e marcado à mão) → aprovação → pagamento
pelo site (Next.js, o mesmo das quadras) ou no balcão; o painel tem a **Agenda** do mês, a lista com a fila de análise,
o catálogo de bebidas e mobiliário e os grupos sociais.

## Telas e permissões

Permissões continuam com o nome `reservas.*` (o catálogo só mudou o grupo e o rótulo da tela Setores em 26/11/2026).

| Aba / tela | Rotas | Permissão |
|---|---|---|
| Agenda (desde 26/11/2026) | `social-booking.calendar` (`GET /social-bookings/agenda?mes=Y-m&dia=Y-m-d&grupo=`) | `reservas.sociais` |
| Reservas (a lista) | `social-booking.index/create/store/show/details/guests/guests.pdf/contract.download/availability/contact` | `reservas.sociais` |
| Decidir | `social-booking.contract/contract.generate/approve/refuse/cancel` (estornar pede também `reservas.pagamentos.estornar`) | `reservas.sociais.aprovar` |
| Bebidas e mobiliário (aba desde 26/11/2026; também botão na lista) | `social-booking.beverages.*` | `reservas.configurar` |
| Locais e Grupos (desde 26/11/2026: só os grupos sociais) | `social-booking.groups` (`PlaceGroupController@indexSocial`); edição em `place-group.*` | `reservas.configurar` |
| Galeria de fotos (na edição do espaço) | `place-group.photos.*` | `reservas.configurar` |
| Baixa manual | `payment.manual` | `reservas.pagamentos.baixa-manual` |

Contas do site fica no módulo Quadras (serve aos dois); a lista social tem o botão de atalho.

## Agenda (desde 26/11/2026)

`SocialBookingController@calendar` → `resources/views/location/social/calendar.blade.php` (página) +
`partials/agenda-board.blade.php` (o quadro). Mês, dia e grupo vão na URL; cada célula é um link para o próprio dia.
Com o header `X-Agenda-Board` o controller devolve só o quadro (`Vary: X-Agenda-Board`), e o script da página troca o
quadro sem recarregar (pushState, popstate, prefetch dos meses vizinhos e do link sob o mouse, cache de 30 s). Sem
JS, os links recarregam a página. Link novo dentro do quadro que deva trocar sem recarregar leva `data-agenda`.

- Espaços = sociais **ativos** (`status_id` 1), por grupo e nome; filtro `grupo` só aceita grupo social.
- Situação de cada espaço em cada dia: `SocialAvailabilityService::monthForPlaces()` (a mesma régua do calendário da
  pré-reserva: `available` / `reserved` / `blocked` / `out_of_window`, com conflito e regra de exclusão), **em lote**:
  três consultas no total (conflitos, ocupações, regras). `test_mes_em_lote_igual_ao_de_um_espaco_por_vez` prova que
  dá o mesmo que `month()` espaço a espaço — mudou a régua de um, mude a do outro.
- Reservas: só `SocialBooking::active()` (as que ocupam a data). Recusada, cancelada e expirada ficam na lista.
- Dia aberto: um espaço por linha com a reserva própria (se houver). `reserved` **sem** reserva própria = ocupado por
  conflito (`place_conflicts`). `available` → "Pré-reservar" (`social-booking.create?place_id=&date=`; o `create`
  valida os dois antes de usar como valor inicial — `old()` vence).
- Sem `dia`: hoje, se for do mês; senão o primeiro dia com reserva; senão nenhum.
- **Exportar** (`social-booking.calendar.export`, `reservas.sociais`): período até 366 dias, tabela (PDF/Excel) ou
  calendário (PDF), `confirmadas` opcional. `App\Services\Social\SocialAgendaExport` (`bookings`, `rows` — fonte única
  das linhas do PDF e do Excel —, `months`, `xlsx`); views `location/social/export/table-pdf` e `calendar-pdf`.
  Requisição: `SocialBooking::hasBeverages()` → Abastecimento; senão Consumo no bar (mobiliário não conta). Horário em
  `scheduleLabel()` ("13h00 às 19h00" / "Dia inteiro").
- Teste: `tests/Feature/Social/SocialCalendarTest.php` (dados do controller e API) e
  `EspacosSociaisScreensTest::test_agenda_mostra_o_mes_e_os_espacos_do_dia` (tela).

## API do site: dois caminhos de busca (desde 26/11/2026)

O site oferece **Local › Calendário** (o de sempre: grupo → espaço → `GET /api/social/availability?place_id&month`) e
**Calendário › Local** (novo):

1. `GET /api/social/calendar?month=Y-m[&place_group_id=]` → `{month, place_group_id, days: [{date, available, total}]}` —
   quantos espaços ativos estão livres por dia (`SocialAvailabilityService::monthSummary`).
2. `GET /api/social/availability/day?date=Y-m-d[&place_group_id=]` → `{date, place_group_id, places: [...]}`; cada
   espaço no formato do `/groups/{group}/places` (com `photos` visíveis) + `group: {id, name}` + `status`. Livres primeiro.

Mesmo grupo do resto do `/api/social/*` (`api_token:site` + `login_token`). Grupo que não é social → 404
`place_not_social`. A pré-reserva continua sendo o `POST /api/social/bookings` de sempre. Prompt do site:
`docs/prompts/NextJS/espacos-sociais-calendario-local-prompt.md`.

## Regras do fluxo (desde 14/10/2026)

Guia completo: [espacos-sociais.md](../funcionalidades/espacos-sociais.md). Pontos para quem mexe:

- `PlaceGroup.category` = `esportiva` | `social` (constantes `CATEGORY_*`, scopes `sport()`/`social()`).
  Tudo que é de quadra filtra `sport()`: agenda do painel, `index_api` (`/api/places/group`),
  `getTimeOptions` (devolve `[]` para social), `createSchedule` (recusa social).
- Fluxo em `App\Services\Social\SocialBookingService`: `requested` → (contrato ok + `approve`) →
  `awaiting_payment` → (`markPaid`, chamado por `SchedulePaymentController::store`) → `confirmed`;
  saídas `refused`, `cancelled`, `expired` (`social:expire-bookings`, 5 min).
- A ocupação é um `Schedule` 00:00–23:59:59 ligado 1:1 (`social_bookings.schedule_id`); o status
  dele segue `SocialBooking::SCHEDULE_STATUS`. `ExpirePendingSchedules` usa `withoutSocial()`;
  `updateSchedulesStatus` e `destroyPending` recusam schedule social.
- Edição da pré-reserva (`updateDetails`, painel e `PUT /api/social/bookings/{id}`): tudo menos
  data e espaço, só em `requested` **e antes do contrato ok e do documento de contrato**
  (`SocialBooking::isEditable()`; depois, `contract_closed`). Campo ausente fica; `items`/`guests` substituem a lista.
- Valor = `base_price` + `extras_total` + `items_total` − `discount` (desconto só na aprovação,
  com motivo). Preços congelados na pré-reserva (itens copiam nome, código MV e preço).
- Convidados: lista até `max_guests` + `extra_guests` contratados; confirmada → `OneOffAccess` na
  data (Monitor de Acesso). Sócio edita pelo app até a véspera.
- `place_conflicts` vale nos dois sentidos (`Place::conflictingPlaceIds`) e entra no `checkColide`
  e na disponibilidade social. É também como se monta espaço combinado ("Sauna + Tênis").
- Recusas são `SocialBookingException` com `reason` estável; a API devolve `{message, reason}`.
- E-mails `social.*` num template só (`emails.social.status`) via `SocialBookingNotifier`.
- Espaço social não tem contator (o controller zera): a reserva acenderia a luz 24 h.
- Mobiliário (16/10/2026): mesmo catálogo das bebidas (`social_beverages.category` =
  `bebida`|`mobiliario`, `tables_per_unit`, `chairs_per_unit`, `max_quantity`); o nome da classe
  `SocialBeverage` é histórico. Base do espaço (`places.base_tables/base_chairs`) copiada na
  reserva; totais em `SocialBooking::tablesTotal()/chairsTotal()`. API: `/api/social/furniture`;
  `items[].item_id` (alias de `beverage_id`). Recusa `item_limit`.
- Horário: `places.event_duration_hours` (+ faixa `event_earliest_start/latest_start`) exige
  `start_time`; `end_time` = início + duração (pode virar o dia; `endsNextDay()`). A ocupação
  segue o dia inteiro. Recusa `invalid_time`.
- Prazo de contato: `contact_due_at` = `BusinessDays::deadline(criação, config social_bookings.contact_business_days)`
  (seg–sex, sem feriados). Pré-reserva do app avisa no sino quem tem `reservas.sociais` por setor
  ou individual (`AccessResolver::holderIds`, sem acesso total) — `SocialStaffNotifier`;
  vencido, `social:contact-reminders` avisa uma vez (`contact_overdue_notified_at`).
  Balcão nasce contatado; `registerContact`, contrato ok, aprovação e recusa marcam
  `contacted_at`. Scope `SocialBooking::pendingContact()` (não confundir com o método de
  instância `awaitingContact()`).
- Reserva completa no balcão (19/10/2026): `SocialCounterBookingService::book` faz `request` +
  `markContract` + `approve` (+ `ManualPaymentService::record`) numa transação, com `notify:
  false` nos passos e um e-mail só no fim. Sem baixa, termina `awaiting_payment` e o site
  mostra para o sócio pagar (dono = `member_id`). Formulário: `complete` (pede
  `reservas.sociais.aprovar`) e `paid_now` (pede também `reservas.pagamentos.baixa-manual`).
- API: `origin` (`site` | `secretaria`, por `created_by_user`) e `payment` (null ou
  `{paid_amount, paid_at, method, method_label, manual, refunded_amount}`).

## Contrato pelo modelo de Assinaturas (desde 01/12/2026)

Doc: [espacos-sociais.md › Contrato pelo modelo](../funcionalidades/espacos-sociais.md#contrato-pelo-modelo-de-assinaturas-01122026).

- **Decisões do usuário:** modelo de **Assinaturas › Modelos** (não a Biblioteca de Contratos);
  escolhido no **grupo**, com exceção no **espaço**; "Contrato ok" pelos **dois caminhos**
  (assinado marca sozinho + botão manual).
- Colunas: `place_groups.social_contract_template_id` e `places.social_contract_template_id`
  (RAIZ do modelo; a versão é a ativa na hora de gerar) e `social_bookings.signature_document_id`
  (o último documento gerado). Migration `2026_12_04_100000` (no `CreatesSocialBookingSchema`).
- `App\Services\Social\SocialContractService`: `templateOptions`, `normalizeChoice` (ativo, não
  `single_use`; grava a raiz), `templateFor`/`templateSource` (espaço vence grupo), `generate`
  (rascunho pelo `SignatureDocumentService::create`, campos pela chave em `DATA_FIELDS`, sócio na
  parte `socio`/`locatario`/`contratante` ou na primeira livre, diretoria → titular, usuário do
  Lara → ele; recusa = `SocialBookingException::CONTRACT_UNAVAILABLE`) e `documentSigned`.
- **Gancho em Assinaturas:** `SignatureStateMachine::documentTo` → `signed` chama, depois do
  commit, `SocialContractService::documentSigned` (`markContract($booking, null)`). Confere
  `Schema::hasTable('social_bookings')` sem memória estática (a suíte de Assinaturas roda sem a
  tabela). `markContract` aceita `?int $userId` e não muda a data/autor de um ok que já existia.
- **Trava:** `SocialBooking::hasLiveContractDocument()` (doc não cancelado/recusado/vencido) entra
  no `isEditable()` e no `updateDetails` (`contract_closed`). `contractDocumentSigned()` para a tela.
- Tela: quadro Contrato do `show` (modelo e origem vêm do controller: `contractTemplate`,
  `contractTemplateSource`); selects nos formulários do grupo (`placeGroup/partials/form`, editado
  na tela `show` do grupo) e do espaço (`place/partials/form`), alimentados por `contractTemplates`
  (só grupo social consulta). Grupo: `PlaceGroupController::mergeContractTemplate`; espaço:
  `socialAttributes`.
- API: `contract: {ok, status}` no `present()` (`presentContract`). Prompt do site:
  `docs/prompts/NextJS/espacos-sociais-contrato-assinatura-prompt.md`.
- Testes: `tests/Feature/Social/SocialContractTest.php` (+ `CreatesSignatureSchema`),
  `SocialBookingApiTest`, `EspacosSociaisScreensTest`.

## Galeria de fotos dos espaços sociais (desde 10/11/2026)

Carrossel do site. Guia: [espacos-sociais.md › Galeria](../funcionalidades/espacos-sociais.md#galeria-de-fotos-carrossel-do-site).

- **O navegador de quem visita o site não alcança o Lara.** A foto é **arquivo estático** em
  `public/images/galeria/{place_id}/` (o Apache entrega, sem rota PHP); a API devolve `path`
  relativo e o **servidor do Next.js** busca e serve no domínio dele. Não crie rota do Lara que
  entregue imagem.
- `place_photos` (`file`, `thumb`, `width`, `height`, `caption`, `position`, `active`);
  `Place::photos()` já vem em ordem. Formato da API num lugar só: `PlacePhoto::toApi()`.
- `PlacePhotoService` (GD pelo `App\Services\Images\PhotoReencoder`, compartilhado com as motos elétricas do SIV): gira pelo EXIF, reduz a 1920 px + miniatura de
  480 px, sempre JPEG, nome aleatório (nunca sobrescreve: cache eterno no site). Um envio é
  tudo ou nada, mas a **tela manda uma foto por requisição, já reduzida no navegador** (canvas,
  1920 px, JPEG) e pedindo JSON — várias fotos num POST estouravam o `post_max_size` e uma foto de
  celular o `upload_max_filesize`. Sem JS, o `PostTooLargeException` dessa rota volta para a
  galeria (`bootstrap/app.php`) e o `photos.*.uploaded` diz o limite (`PlacePhotoService::uploadLimitMb()`).
  20 fotos por espaço; só espaço social; só upload (link não entra na galeria). "Usar como
  capa" grava uma **cópia** em `public/images` e põe em `places.image`. Recusas são
  `ValidationException` em `photos`. Sobe `memory_limit` para 512M durante o processamento.
- Raiz configurável `social_bookings.gallery_root` (vazio = `public/images`) — os testes apontam
  para uma pasta temporária; não grave foto de teste no `public/`.
- API: `GET /api/social-showcase` e `/api/social-showcase/places/{id}` (`SocialShowcaseApiController`,
  **só `api_token`**, vitrine sem login); `photos` também em `GET /api/social/groups/{group}/places`.
- `social:copy-config` copia as linhas (casa por espaço + `file`) e avisa os arquivos que faltam.
- Testes: `tests/Feature/Social/PlacePhotoGalleryTest.php`, `CopySocialConfigTest`,
  `SocialBookingApiTest`, `EspacosSociaisScreensTest::test_galeria_de_fotos_na_edicao_do_espaco`.

## Copiar a configuração social entre bancos

`social:copy-config --from=lara_hml --to=lara [--dry-run] [--force]`
(`app/Console/Commands/CopySocialConfig.php`): grupos sociais + `week_days_place_group`, espaços,
`place_conflicts` e `social_beverages`, casando por nome (upsert, nunca apaga, ignora excluídos e
reservas). Colunas = interseção dos dois esquemas, sem id/carimbos; espaço social sai sem
contator. `--dry-run` só lê (não abre transação no destino). Teste:
`tests/Feature/Social/CopySocialConfigTest.php` (duas conexões SQLite).

## Peças

| Arquivo | Papel |
|---|---|
| `app/Http/Controllers/Social/SocialBookingController.php` | Painel: Agenda, lista, pré-reserva, decisões, convidados. |
| `app/Http/Controllers/Api/SocialBookingApiController.php` | API do site (`/api/social/*`), inclusive `calendar` e `day`. |
| `app/Http/Controllers/PlaceGroupController.php` | `indexSocial` (Locais e Grupos sociais), `listRoute()`. |
| `app/Services/Social/SocialAvailabilityService.php` | Situação por dia (`month`, `monthForPlaces`, `monthSummary`, `dayStatus`) e limites. |
| `app/Services/Social/SocialBookingService.php`, `SocialCounterBookingService.php` | Fluxo da reserva. |
| `resources/views/location/social/*` | Telas (agenda em `calendar.blade.php`). |

## Testes

`tests/Feature/Social/*` (fluxo, API, agenda, galeria, cópia de configuração),
`tests/Feature/Rebrand/EspacosSociaisScreensTest.php`, `tests/Feature/Payments/ManualPaymentTest.php`.
Confira o isolamento SQLite do `phpunit.xml` antes de rodar.
