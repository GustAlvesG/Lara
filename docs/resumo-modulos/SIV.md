# SIV — resumo para quem vai mexer

**SIV** = Sistema de Identificação de Veículos. É a origem do projeto (o repositório ainda se
chama `lpr-app`, de *License Plate Recognition*).

Documentação completa:
[estacionamento-placas.md](../funcionalidades/estacionamento-placas.md) (busca, correlação, foto
do FTP) e [frota.md](../funcionalidades/frota.md) (quilometragem, API da portaria, cancela).
O `frota.md` ainda cita a permissão `manage fleet`: está **desatualizado** — valem as do catálogo
abaixo.

## Em uma frase

As câmeras LPR gravam cada leitura de placa (`parkings`) e a foto no FTP; o Lara **cruza** a
leitura com quem passou na portaria naquele instante para dizer quem estava no carro, **decide
a cancela da diretoria** (lista de placas + frota) e **controla a frota** da empresa (saída e
retorno com hodômetro).

## Identidade visual (11/11/2026)

O SIV tem desenho próprio, pedido do usuário ("um brand maior"): a leitura da placa. Peças em
`resources/css/app.css` (bloco "SIV", tokens `--siv-night`/`--siv-glow`, escuros nos dois temas,
texto sempre branco):

- `siv-night`: a faixa de câmera (azul-noite com grade e brilho). Busca, resultado, Frota (números)
  e Placas Diretoria (cancela) abrem com ela.
- Busca (`parking/partials/form`): a própria placa Mercosul é o campo (`siv-plate-input`), dentro
  do visor (`siv-viewfinder`); a linha de leitura (`siv-scan`) passa uma vez ao abrir e ao focar.
  Com `$todayParkingCount` presente (só na Busca), o quadro "Hoje na cancela" (`dashTotals`) vai ao
  lado; no "Nova busca" do resultado, não.
- Resultado (`parking/show`): `x-plate size="xl"` no visor, amostra da cor do carro (mapa de nomes
  em português → cor da pintura, só para a bolinha), e a linha do dia (`siv-rail`/`siv-dot`): um
  ponto por passagem na posição do minuto do dia, com link para `#acesso-N` — o id de cada item do
  histórico (`dataItemAccess`, agora uma linha do tempo com o horário à esquerda).
- Frota: faixa de situação no topo do cartão (`--ok`/`--warn`/`--danger`), placa `lg` e o
  hodômetro em casas (`siv-odo`, com `aria-label` do valor por extenso).
- Placas Diretoria: o Push manual virou o painel "Cancela da portaria" (ids do script mantidos;
  as mensagens usam cores claras porque ficam sobre a faixa escura).
- Viagens e Veículos ficam com a tabela padrão do sistema.

Tudo para com "reduzir movimento".

## Telas (grupo SIV do menu)

| Aba | Rota | Permissão | Controller |
|---|---|---|---|
| Busca | `parking.search` / `parking.show` (`POST /parking/find`) | `siv.busca` | `ParkingController` |
| Busca › Pessoa | `parking.person` (`POST /parking/person`) | `siv.busca` | `ParkingController@person` |
| Busca › Horário | `parking.period` (`GET /parking/period`) | `siv.busca` | `ParkingController@period` |
| Placas Diretoria | `parking-authorizations.*` (resource) | `siv.placas-diretoria` | `ParkingAuthorizationController` |
| Motos Elétricas | `electric-vehicles.*` | consulta: `siv.motos-eletricas` ou `.cadastrar` (`acessar-motos-eletricas`); gravação: `siv.motos-eletricas.cadastrar` | `Parking\ElectricVehicleController` |
| Frota | `fleet.index`, `fleet.departure`, `fleet.return` | `siv.frota` | `Fleet\FleetController` |
| Viagens | `fleet.trips`, `fleet.trips.cancel` | `siv.viagens` | `Fleet\FleetController` |
| Viagens › Corrigir km | `fleet.trips.correct` (`PUT /fleet/trips/{trip}/odometer`) | `siv.viagens.corrigir-km` | `Fleet\FleetController@correctTrip` |
| Veículos | `fleet.vehicles*` | `siv.veiculos` | `Fleet\FleetController` |

## Busca de placa (quem estava no carro)

`ParkingController::show` monta: cartões do veículo, pedidos de carro de aplicativo da placa,
condutores prováveis (últimos 10 acessos; top 3 em cartões e o resto em "Outras pessoas
encontradas", conta em `App\Services\Parking\LikelyDrivers` — % = aparições ÷ total de
aparições, soma 100, uma por leitura) e o histórico do dia. A ligação leitura → pessoa:

| Quem | Fonte | Liga por | Janela |
|---|---|---|---|
| Sócio | catracas MultiClubes (`mc_sqlsrv`, só leitura) — `AccessController::findAccessByTime` | horário + portaria A/B | ±15 s |
| Terceirizado, freelancer, liberação pontual | `company_access_logs` | só horário | ±60 s |
| Carro de aplicativo | `uber_access_requests` | **placa** normalizada + leitura mais próxima da liberação | até 30 min |

Os dois últimos estão em `App\Services\ParkingAccessCorrelationService`.

## Busca por pessoa e por horário (07/12/2026)

Abas **Pessoa** e **Horário** na mesma faixa da Busca (`parking/partials/form`, Alpine `tab`;
`?busca=pessoa|horario` abre a aba — é para lá que a validação volta, com as bolsas de erro
`person` e `period`, porque os dois formulários têm `from`/`to`). Mesma permissão `siv.busca`.

- **Pessoa** (`App\Services\Parking\PersonSearch`, POST): sócio (MultiClubes por CPF, matrícula
  ou nome), terceirizado e freelancer (CPF ou nome) → entradas no período (até 31 dias) e as
  leituras na janela de cada uma — **as mesmas janelas da busca de placa, no outro sentido**.
  Sócio: só Portarias A/B, mesma portaria, ±15 s; tag do carro conta para o titular, convite não
  conta para quem convidou. Externo: ±60 s, negado incluso.
- **Horário** (`App\Services\Parking\PeriodSearch`, GET): leituras do período (até 12 h, 1000
  linhas) com as pessoas de cada uma. **Uma consulta por fonte** e cruzamento em memória — não
  troque por `findAccessByTime` por leitura (2 mil consultas ao MultiClubes num dia).
- Catracas por faixa: `App\Services\Parking\RatchetAccessRepository` (parametrizado; não use
  `AccessController::queryAccess`, que monta SQL por concatenação). Leituras: `PlateReadings`.
- Índice `parkings_entry_date_idx` + `parkings_plate_entry_idx` (migration de 07/12/2026): sem
  ele, cada entrada da busca por pessoa varre 1,2 milhão de linhas.
- "Ver placa" (`parking/partials/plateLink`) abre a busca de placa (POST) numa aba nova.
- Mudou uma janela de correlação? Mude nas três buscas.

**Foto:** `FtpController::getImage()` procura a cópia em `public/storage/img_car/PLACA/…`
(disco `img_car`), depois o lugar antigo (`storage/app/public/img_car`), depois baixa do FTP
(disco `ftp`, `FTP_ROOT`) via arquivo `.part`. FTP fora → cache de 60 s sem tentar de novo. O
banco às vezes traz `.vehicleBody` no nome que o FTP não tem — `openRemote()` tenta os dois.
URL com `FtpController::imageUrl()` (codifica espaço e `&`). Não há `storage:link`.

## Motos elétricas (14/12/2026)

Motos e scooters elétricas dos sócios, sem placa: sócio (MultiClubes), identificação e 1 a 3 fotos. Só
cadastro e consulta, não mexe na cancela. Completo em
[motos-eletricas.md](../funcionalidades/motos-eletricas.md).

- Gravar **só** pelo `App\Services\Parking\ElectricVehicleService`: nome e matrícula vêm do
  MultiClubes na hora (`ElectricVehicleMemberDirectory`, só sócio ativo) e ficam copiados.
- Na tela é **Identificação** (desde 23/12/2026); no código, banco e API segue `chassis` — não renomeie.
- Identificação única **entre os ativos** pela coluna `active_chassis` (nula na baixa e no "sem identificação").
  Não troque por índice em `chassis`: o mesmo veículo volta no nome de outro sócio.
- Nada se exclui: baixa (`retired_at`) e reativar.
- Fotos no disco privado `local` (`siv/motos-eletricas/{id}`), só pelas rotas com permissão ou
  token. Reprocessadas pelo `App\Services\Images\PhotoReencoder`, **o mesmo da galeria dos
  espaços sociais**: mudou um, rode os testes dos dois.
- A busca (`ElectricVehicle::scopeSearch`) é a mesma na tela e na API da guarita
  (`GET /api/parking/electric-vehicles`, escopo `portaria`). CPF, telefone e observação não saem
  na API. Mudou o formato, atualize o prompt do Lara Externos.
- A busca por pessoa mostra as motos do título (`PersonSearch::electricVehicles`).

## Cancela da diretoria (API da câmera)

Grupo `api_token`: `POST /api/parking/check`, `GET /api/parking/check/{plate}`,
`GET /api/parking/authorized` (lista para a câmera decidir offline).
`ParkingAuthorizationService::checkPlate`: **frota ativa com placa entra sempre**
(`reason: fleet_vehicle`, sem validade), antes da lista `parking_authorizations` (que confere
`expiration_date`). Na lista offline, a frota recebe validade sintética de
`fleet.gate_validity_years`. Placa sempre normalizada (maiúsculas, só letras/números).
Toda consulta da câmera vai ao canal de log `parking_access` — e o log nunca pode derrubar a
resposta.

## Frota

- `App\Services\FleetService` é o **único** caminho de saída/retorno — usado pela API da
  portaria (`/api/fleet/*`, `FleetApiController`, `api_token`) e pelas telas. Não duplique a
  validação.
- Uma viagem aberta por veículo; hodômetro não volta nem salta acima de `fleet.max_trip_km`
  (recusa com `error` estável; `force: true` grava e marca `odometer_alert`).
- **Km pela API só com os 3 últimos dígitos** (17/11/2026, `fleet.api_odometer_digits`):
  `FleetService::readOdometer()`/`composeOdometer()` compõem o número inteiro a partir da
  última km (saída) ou da km de saída (retorno), com folga de 50 km para trás
  (`fleet.api_odometer_back_km`) para que leitura errada vire aviso. Mais dígitos →
  `odometer_too_many_digits`; veículo sem km → `odometer_no_reference`. As telas seguem com
  o número inteiro (o controller web não passa os dígitos). `0` no `.env` volta a API ao
  número inteiro.
- Horário é o do registro (`registered_at` só para atraso, nunca futuro além de
  `fleet.clock_skew_minutes`). Nada fecha sozinho; aberta há mais de
  `fleet.open_trip_alert_hours` fica destacada.
- Motorista: nome/matrícula/CPF; número que não acha ninguém é erro (`driver_not_found`);
  homônimo grava texto sem vínculo. Funcionários vêm do módulo [Funcionários](Funcion%C3%A1rios.md):
desligado, de férias ou afastado é recusado (`driver_blocked`, 403) e não aparece na busca;
com `FLEET_REQUIRE_EMPLOYEE=true` quem não está no cadastro também (`driver_not_employee`). CPF é
gravado só com dígitos desde 20/10/2026.
- Veículo com viagem não se exclui, só desativa — e desativar tira a liberação da cancela.
- **Correção de km** (17/11/2026): `FleetService::correctTripOdometer()`. O antes e o depois vão
  para `fleet_trip_corrections` (`FleetTripCorrection`, só cria). Recalcula `distance_km` e refaz
  `current_odometer` pela última viagem não cancelada (único caminho que baixa o espelho).
  Viagem cancelada não corrige; em rota, só a saída; retorno < saída é recusado sem `force`.
  Desmarca `odometer_alert`, salvo se não fechar com a viagem vizinha (volta `warnings`).

## Peças

| Arquivo | Papel |
|---|---|
| `app/Http/Controllers/ParkingController.php`, `AccessController.php`, `FtpController.php` | Busca, catracas, foto. |
| `app/Services/ParkingAccessCorrelationService.php` | Externos e carros de aplicativo por leitura. |
| `app/Services/Parking/LikelyDrivers.php` | Percentual dos condutores prováveis. |
| `app/Services/Parking/PersonSearch.php`, `PeriodSearch.php`, `RatchetAccessRepository.php`, `PlateReadings.php` | Buscas por pessoa e por horário. |
| `app/Services/ParkingAuthorizationService.php` | Lista da diretoria + frota na cancela. |
| `app/Services/Parking/ElectricVehicleService.php`, `ElectricVehicleMemberDirectory.php`, `app/Models/Parking/*` | Motos elétricas. |
| `app/Services/FleetService.php`, `app/Models/Fleet/*` | Viagens e veículos. |
| `config/fleet.php`, `config/filesystems.php` (`ftp`, `img_car`) | Limites da frota e FTP das câmeras. |
| `resources/views/parking/*`, `resources/views/fleet/*` | Telas. |

## Testes

`tests/Feature/ParkingCarImageTest.php`, `ParkingAccessCorrelationTest.php`,
`tests/Unit/ParkingLikelyDriversTest.php`,
`ParkingFleetAccessTest.php`, `FleetMileageTest.php`, `FleetApiEndpointsTest.php`,
`tests/Feature/Rebrand/SivScreensTest.php`, `ParkingPersonPeriodSearchTest.php`,
`ParkingSearchValidationTest.php`, `ElectricVehicleTest.php` (motos elétricas). Confira o isolamento SQLite do `phpunit.xml` antes
de rodar e rode só esses arquivos.

Prompts para o app da guarita (Lara Externos): [km com 3 dígitos](../prompts/LaraExternos/frota-km-3-digitos-prompt.md),
[consulta de motos elétricas](../prompts/LaraExternos/motos-eletricas-consulta-prompt.md).
