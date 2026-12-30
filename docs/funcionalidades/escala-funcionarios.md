# Escala de funcionários

Desde 21/12/2026. Faz parte do módulo **Funcionários** (menu Funcionários › **Escalas** e
› **Regras da Escala**). Guia de quem usa: [docs/guias/funcionarios.md](../guias/funcionarios.md).

## O que é

O setor monta a escala de trabalho do mês dos seus funcionários: um turno por dia; dia sem turno é
folga. Enquanto o setor monta, o Lara confere as regras da jornada e marca o dia com problema.
**Bloqueio** impede publicar. **Aviso** deixa publicar, desde que alguém escreva a justificativa.
Desde 23/12/2026 o setor **não publica**: ele **envia ao RH**, e a escala só é publicada quando o RH
**aprova** (ou volta ao setor, se o RH **devolver** com o motivo).
Desde 28/12/2026 o envio **avisa o RH** e a resposta **volta a quem enviou**, no sino e num
**pop-up** dentro do Lara (veja "Avisos da aprovação" no passo 5).
Aprovar congela uma **versão** (com PDF para o mural). Desde 21/12/2026 a publicação **não avisa**
os funcionários (desligado "por enquanto", `WorkScheduleService::NOTIFY_ON_PUBLISH = false`). Mudar a escala depois gera a versão seguinte, com motivo. As anteriores ficam como estavam.

Quem monta é **o próprio setor**, não o RH. O RH lança férias e afastamentos na ficha do
funcionário, e a escala só **avisa** quando alguém é escalado nesses dias.

## Base legal e decisões

A regra mudou em 16/12/2026 com a **Emenda Constitucional 141/2026**, que acabou com a escala 6x1:
42 horas por semana até 15/12/2027 e 40 horas depois, com 2 dias de repouso por semana. As 8h24
diárias vêm da liminar do STF nas ADIs 8041/8042: sem norma coletiva, permitem 5 dias × 8h24 =
42h até 15/12/2027. Essa liminar ainda espera o referendo do Plenário. Por isso **os limites ficam numa
tabela com data de vigência** (`work_schedule_rules`, tela Regras da Escala), e não no código:
uma decisão nova vira uma linha nova.

O escopo foi reduzido pelo usuário em 21/12/2026:

| Decisão | Como ficou |
|---|---|
| Modelos de trabalho | Só **5x2** e **12x36**, no cadastro do funcionário (`employees.work_model`). |
| Sexo | **Masculino** ou **feminino** no cadastro (`employees.sex`). Funcionária: **2 domingos de folga no mês do calendário**. |
| Semana | As 42h são contadas de **segunda a domingo**. Só para o 5x2: a 12x36 não passa pela trava semanal e não ganha aviso de média mensal. |
| Limite diário | **8h24 de trabalho + 1h de intervalo**. O intervalo não é marcado na escala: o cálculo desconta sozinho. |
| Compensação semanal (21/12/2026) | **Por setor**, marcada pelo RH em Regras da Escala (`sectors.work_schedule_compensation`), porque depende de acordo assinado; o próprio setor não marca. No setor marcado, o dia do 5x2 pode passar do limite em até **2h extras** (`work_schedule_rules.compensation_extra_minutes`, com a vigência da regra; 8h24 + 2h = 10h24). A semana continua no limite semanal. Exemplo: 4 dias de 8h30 e 1 de 8h00 = 42h. Os dias de compensação **se marcam na grade** (pincel Compensação, ajuste da saída sobre o turno), sem cadastrar turno especial. |
| Compensação por funcionário (30/12/2026) | Exceção para quando só parte do setor tem o acordo (o administrativo do Comercial: 08:00–17:30 = 8h30). O RH marca na ficha (`employees.work_schedule_compensation`), sem marcar o setor. Vale o acordo do setor **ou** o da pessoa (`ScheduleContext::compensates`); extra do dia e limite da semana são os mesmos. Só para o 5x2. |
| Intervalo por setor (23/12/2026) | Cada setor pode ter **intervalo próprio** (ex.: 1h num, 1h30 noutro), marcado pelo RH em Regras da Escala (`sectors.work_schedule_break_minutes`; nulo = o da regra). Para não furar as outras regras, fica entre o intervalo da regra (o mínimo, `work_schedule_rules.break_minutes`) e o máximo da CLT art. 71 (`Limits::BREAK_MAX`, 2h); os limites do dia e da semana não mudam — com 1h30, o dia de 8h24 vai de 07:00 a 16:54. Dia de outra escala (semana que vira o mês, outro setor) conta com o intervalo do setor dela. |
| Método manual (22/12/2026) | Além de pintar turnos, a gestão pode **digitar a entrada e a saída** de cada dia (folha por funcionário). O intervalo continua descontado sozinho; as travas e os totais são os mesmos, porque partem dos horários. Não precisa de turno cadastrado. |
| Férias e afastamento | Só **avisam**. |
| Máximo de folgas (28/12/2026; **só avisa** desde 29/12/2026) | No 5x2, folga a menos na semana de segunda a domingo bloqueia; folga **a mais** que a da regra (3 ou mais) só **avisa** e pede a justificativa no envio. Só se confere a semana com **pelo menos um dia de trabalho marcado**: o setor pode preencher só a última semana de dezembro para montar janeiro. Não contam como folga a mais: férias e afastamento, dia fora do contrato, feriado sem trabalho, **folga concedida pelo clube** e os dias do mês vizinho enquanto o funcionário não tem nada marcado nele. |
| Folga concedida pelo clube (29/12/2026) | O RH cadastra em Regras da Escala dias específicos (ex.: sexta 01/01/2027) que, para quem está **de folga** neles, não entram no máximo de folgas da semana. Vale para todos os setores. Diferente do feriado, trabalhar nesse dia não gera aviso. No **mínimo** de folgas o dia continua valendo como folga. |
| Cargo de confiança (28/12/2026) | `employees.trust_position`, marcado pelo RH: horário livre, **fica de fora das escalas** e dispensa o modelo de trabalho. |
| Limite de horas por setor (28/12/2026) | Cada setor pode ter limite do dia e da semana **menor** que o da regra (`sectors.work_schedule_daily_minutes`, `work_schedule_weekly_minutes`), marcado pelo RH em Regras da Escala. Nulo = o da regra. Nunca acima dela: se uma regra nova baixar o limite, vale o menor dos dois (`Limits::withSectorHours`). A compensação soma o extra sobre o limite do setor. Vale para o 5x2, como os da regra. |
| Rascunhos (28/12/2026) | A escala guarda vários rascunhos com nome, do setor inteiro, além da grade em uso. |
| Menores e estagiários | Fora do escopo: não há regra para eles. |
| Aprovação do RH (23/12/2026) | O setor monta e **envia ao RH**; só a aprovação do RH publica. Enviada, a grade **trava para todos** (nem o RH edita: ele devolve). O RH **aprova** (vira a versão) ou **devolve com motivo** (obrigatório); quem enviou pode **retirar o envio** para mexer. Toda versão passa pelo RH, inclusive a alteração de escala já publicada — a versão anterior continua valendo até a nova ser aprovada. Na aprovação o Lara confere de novo: se a escala passou a ter bloqueio (regra, cadastro ou escala vizinha mudou), não aprova. Sem notificação por enquanto: o RH vê a fila no alto da tela Escalas. |

## As travas

Ficam em `App\Services\WorkSchedule\Rules\*`. A lista está em `ScheduleValidator::rules()` e é
a mesma para a conferência na tela e para a publicação.

| Código | Gravidade | Regra | Vale para |
|---|---|---|---|
| `profile_work_model`, `profile_sex` | Bloqueio | Quem tem dia marcado precisa ter modelo de trabalho e sexo no cadastro. | Todos |
| `not_employed` | Bloqueio | Dia antes da admissão, a partir da rescisão, ou cadastro excluído. | Todos |
| `other_schedule` | Bloqueio | O mesmo dia já marcado na escala de outro setor. | Todos |
| `daily_limit` | Bloqueio | Trabalho do dia acima do limite vigente (8h24). Com compensação semanal (do setor ou da pessoa), acima do limite + o extra da regra (10h24). Sem a marca, se o dia caberia na compensação, a mensagem sugere pedir ao RH. | 5x2 |
| `weekly_limit` | Bloqueio | Trabalho de segunda a domingo acima do limite vigente (42h). O turno conta na semana do dia em que começa. | 5x2 |
| `weekly_rest` | Bloqueio | Menos folgas na semana de segunda a domingo do que a regra pede (2). Folga é o dia inteiro sem trabalho: o turno da noite ocupa também o dia seguinte. | 5x2 |
| `weekly_rest_max` | Aviso | Mais folgas na semana de segunda a domingo do que a regra pede (`WeeklyRestMaxRule`; bloqueava em 28/12/2026 e só avisa desde 29/12/2026; o que não conta está em "Máximo de folgas" acima). Só acusa se há folga em dia desta escala e se a semana tem ao menos um dia marcado; mês em branco não acusa nada. | 5x2 |
| `shift_length` | Bloqueio | Plantão com mais de 12h de permanência. | 12x36 |
| `rest_between` | Bloqueio | Descanso entre o fim de um turno e o começo do seguinte: menos de 11h no 5x2 (CLT art. 66) ou de 36h no 12x36. | Todos |
| `overlap` | Bloqueio | Turnos que se sobrepõem. | Todos |
| `consecutive_days` | Bloqueio | Mais de 6 dias seguidos de trabalho (`Limits::MAX_CONSECUTIVE_DAYS`; o teto da CLT — OJ 410 do TST. Em 23/12/2026 foi 5 por algumas horas e voltou a 6 no mesmo dia, a pedido do clube). A sequência atravessa a semana e o mês: as 2 folgas de cada semana (`weekly_rest`) não bastam se ficarem em pontas opostas (ex.: folga seg/ter numa semana e sáb/dom na seguinte dá 10 dias seguidos). | Todos |
| `female_sundays` | Bloqueio | Funcionária com menos de 2 domingos de folga no mês. | Todos |
| `absence` | Aviso | Escalado em férias ou afastamento lançado pelo RH. | Todos |
| `holiday` | Aviso | Trabalho em feriado cadastrado (pagar em dobro ou dar folga compensatória). O 12x36 não avisa: o feriado já é compensado (CLT art. 59-A). | 5x2 |

**Intervalo descontado sozinho** (`WorkTime`, CLT art. 71): acima de 6h de permanência, desconta o
intervalo da regra vigente (1h); de 4h a 6h, 15 minutos; até 4h, nada. Um turno 07:00–16:24 tem
8h24 de trabalho.

**Borda do mês.** A semana, os dias seguidos e o descanso entre turnos atravessam o mês. Por isso o
`ScheduleContextBuilder` carrega também os dias das **outras escalas** do funcionário, 14 dias
para cada lado, inclusive de outro setor. Mês vizinho ainda sem escala conta como folga para o mínimo e fica fora da conta do máximo. Quando ele
for montado, a semana que atravessa é conferida de novo na escala dele. Só os dias desta escala são
destacados. Exemplo: janeiro/2027 começa numa sexta, então a 1ª semana (28/12 a 03/01) soma 28 a
31/12 da escala de dezembro com 01 a 03/01. Vale o **rascunho** da escala vizinha (`work_schedule_entries`),
não a última versão publicada.

Na grade (desde 21/12/2026), antes do dia 1 e depois do último dia, aparecem **só para leitura** os
dias do mês vizinho que fecham a primeira e a última semana, com o turno que o funcionário tem em
qualquer escala (o title traz horário, horas, mês, setor e a semana). Vêm de
`WorkScheduleController::edgeDays()`/`edgeEntries()`. As células não têm `data-e`/`data-d`, então o
pincel, o teclado e o salvamento não as alcançam. O PDF continua só com os dias do mês.

**Vigência.** O limite do dia segue a regra vigente no dia. O da semana segue a regra vigente no
domingo que fecha a semana.

## Fluxo

1. **Regras da Escala** (`funcionarios.escala.regras`): limites com vigência, feriados e folgas concedidas pelo clube. A
   migration já traz 16/12/2026 (42h, 8h24, 1h, 2 folgas) e 16/12/2027 (40h, 8h, 1h, 2 folgas).
2. **Turnos** (`funcionarios.escala.editar`): cada setor cadastra os seus turnos (nome, sigla,
   entrada, saída). Saída antes da entrada = o turno passa da meia-noite. Turno com mais de 13h de
   permanência é recusado. Turno já usado não se exclui, fica inativo. Mudar o horário do turno não
   mexe nos dias já marcados, porque a escala copia os horários para o dia.
3. **Escalas** › mês › **Montar** (`funcionarios.escala.editar`): cria a escala do setor no mês
   (uma por setor e mês).
4. Grade funcionário × dia, um quadro de pintar (desde 21/12/2026; antes era um select por dia).
   O estado mora no navegador (`show.blade.php`): pincel de turno (clique, arrasto, Shift+clique
   no trecho, teclado com setas, 1–9 e 0), desfazer/refazer, ações da linha (repetir a 1ª semana,
   copiar de outro funcionário, limpar) e **Preencher com padrão** para vários funcionários de uma
   vez: `POST …/padrao` com `employee_ids[]` e `Accept: application/json` **não grava**; o
   `WorkScheduleService::previewPattern` devolve `{shift_id, dates: {employee_id: [Y-m-d]}}`, já
   sem férias, afastamento e fora do contrato, e a tela põe na grade. Cada mudança agenda o
   **salvamento automático** (~1 s): `PUT …` com `Accept: application/json` grava pelo `saveGrid` e
   devolve a conferência (`ValidationResult::toArray`), os totais (`totals[employee_id]` com
   `minutes`, `days`, `label`), `status`, `status_label` e `saved_at`. Sem JSON, as duas rotas
   continuam com o comportamento antigo (redirect; `employee_id` grava o padrão de um só).
   **Filtros** (21/12/2026): por função (`employees.position`, várias, incluindo "Sem função") e por
   modalidade (`work_model`). Só no navegador: escondem `tr[data-row]` pelos atributos
   `data-position`/`data-model`, sem rota nova nem mudança na conferência. O rodapé "Trabalhando no
   dia" conta só as linhas visíveis (`window.wsCover`), marcar todos/padrão em lote alcançam só as
   visíveis (o evento `ws:filtered` desmarca as escondidas) e as setas pulam as escondidas. O filtro
   fica no `localStorage` (`ws-filter-<sector_id>`). Vale também para quem só visualiza.
   **Busca por nome ou matrícula** (28/12/2026): campo digitado `#ws-f-text` na barra de filtros.
   Compara com `data-search` da linha (nome + `employee_code`), sem acento e sem caixa; cada palavra
   digitada precisa aparecer ("maria 0123"). Soma com função e modalidade, entra em "Limpar filtros"
   (Esc também limpa) e **não** vai para o `localStorage`: vale só enquanto a tela está aberta.
   **Visualizar, largura e rolagem** (28/12/2026): o botão **Visualizar** abre a versão publicada
   mais recente (`work-schedules.versions.show`) numa nova guia — na lista de Escalas, ao lado de
   "Abrir" (o `index` carrega `versions` só com `id`/`version`), e na tela da escala no alto e no fim
   (`data-ws-view`). Só aparece se houver versão publicada. A célula da grade ficou mais estreita e há o
   modo **Siglas** (`#ws-density`, classe `.ws-compact` no `#ws-wrap`, a sigla em `.ws-k`, guardado em
   `localStorage['ws-density']`). A grade não tem mais rolagem vertical própria (`.ws-wrap` só rola na
   horizontal), para a roda do mouse rolar a página; o cabeçalho desce junto abaixo da barra do Lara
   (`--ws-head-y`, a partir de `--split-top`) e o rodapé fica preso embaixo da tela (`--ws-foot-y`).
   A tela da versão (`partials/readonly-grid`) mostra **Por semana** (as mesmas semanas segunda a
   domingo do PDF, `weeks()`, com total da semana) e **Mês inteiro** num botão
   (`localStorage['ws-version-mode']`).
   **Semana recolhível e domingo numerado** (28/12/2026): toda célula de dia da grade (cabeçalho,
   linhas, rodapé e mês vizinho) leva `data-wk` = a segunda da semana; o cabeçalho "Sem."
   (`th[data-wk-head]`, botão `data-wk-toggle`) recolhe/abre a semana por uma regra CSS gerada
   (`#ws-grid [data-wk="…"] { display: none }`), deixando o total da semana. Só desenho, guardado em
   `localStorage['ws-collapsed-<schedule_id>']`. O editor usa `window.wsWeekHidden(d)` para as setas,
   o Shift+clique (não pinta dia recolhido) e o tab stop, e `window.wsOpenWeeksOf(datas)` ao clicar
   num item da conferência. Os domingos mostram a ordem no mês (`intdiv(dia - 1, 7) + 1` → "1º Dom")
   na grade, na tela da versão e no PDF.
   **Compensação marcada na grade** (21/12/2026): o pincel **Compensação** (tecla C) não troca o
   turno; põe no dia de trabalho um ajuste da saída em minutos ("mais tarde" ou "mais cedo" + `HH:MM`,
   ex.: +6 em 4 dias e −24 em 1). Na grade o valor do dia vira `"<shift_id>@<ajuste>"` (`"12@6"`,
   `"12@-24"`); o `saveGrid` aceita os dois formatos (`WorkScheduleService::parseCell`), recusa ajuste
   acima de `COMPENSATION_INPUT_MAX` (240 min, só sanidade da entrada) e ajuste que apaga o turno, e
   grava `end_time` = saída do turno + ajuste e `compensation_minutes` = ajuste. Até onde o dia pode ir
   continua com a `DailyLimitRule` (o acordo do setor). O dia mostra o selo (`+6`, `−24`).
   **Método manual** (22/12/2026): o botão **Digitar horários** (na barra: de quem está marcado ou,
   sem ninguém marcado, dos visíveis; no ⋯ da linha: daquele funcionário) abre a folha
   `<dialog id="ws-sheet">`, um dia por linha com **Entrada** e **Saída** (`input type="time"`) e,
   depois de cada domingo, o total da semana de segunda a domingo (com os dias do mês vizinho de
   `edgeEntries`) e as folgas. Dia completo vai para a grade na hora como `"HH:MM-HH:MM"`; as duas
   vazias = folga; digitou a entrada, a folha **sugere a saída** (`suggestOut`, só JS, também no
   "Preencher esses dias"): o turno ativo do setor com a mesma entrada que cabe no modelo (5x2 até
   `dailyCap`; 12x36 acima do limite do dia), senão 5x2 = `daily` + intervalo e 12x36 =
   `Limits::SHIFT_MAX_12X36`. A saída sugerida fica em cinza (`is-suggested`) e acompanha a
   entrada até alguém digitar a saída; o botão **Folga** da linha (e "Folga nesses dias" no alto)
   grava `''`. No alto, `#ws-sheet-issues` lista os bloqueios e avisos do funcionário vindos da
   última conferência (`apply` dispara `ws:validated` com `issues`; `scheduleSave` dispara
   `ws:dirty` e a folha mostra "Conferindo…"); o dia em `issue.dates` ganha `is-blocked`/`is-warned`.
   Na grade e na tela da versão a folga aparece escrita (`.ws-off`), não como quadrado vazio; igual ao horário do turno que já estava, o turno fica. "Preencher esses dias" põe
   um horário nos dias da semana escolhidos (deixa de folga férias e afastamento). O `saveGrid`
   reconhece o formato em `WorkScheduleService::parseManual` (recusa hora que não existe e entrada
   igual à saída; saída antes da entrada = passa da meia-noite) e grava `work_shift_id` nulo com os
   horários digitados. Na grade o dia mostra o horário com um **✎** no canto (classe `is-manual`); o pincel de turno troca, a
   compensação não se aplica (o horário já é o exato). As contas da folha (`minutesOf`, mesma régua
   do `WorkTime`) são prévia: decide a conferência do servidor. Sem turno cadastrado a grade já é
   editável (`$editable = $canEdit`). Snapshot, PDF, versão e Minha escala já usam os horários
   (código do turno vazio). A tela da versão (`partials/readonly-grid`) mostra em cada dia entrada e
   saída, uma sobre a outra, nunca a sigla do turno (22/12/2026); a sigla fica no `title`.
   A grade de montagem também (`.ws-t`, letra miúda; a cor diz o turno) e, depois de cada domingo,
   tem a coluna **Sem.** (`.ws-wk`, `data-week="func|segunda"`): horas da semana de segunda a
   domingo, com o mês vizinho (`$edgeEntries`); vermelha no 5x2 acima de `weeklyMinutes`. O
   servidor desenha a primeira vez e o `drawWeeks` refaz a cada mudança (prévia; decide a conferência).
   **Limpar a escala (N)** na barra deixa de folga o mês inteiro de quem está marcado na caixa ao
   lado do nome (com confirmação; entra no desfazer e no salvamento automático).
   **PDF** (21/12/2026; quatro formatos desde 30/12/2026, `?formato=`, `ScheduleSheet::FORMATS`; ausente ou
   desconhecido = `semanal`). A casca é `pdf.blade.php` (CSS, cabeçalho `pdf/top`) e cada formato tem o seu arquivo:
   - `semanal` (padrão, o do mural): A4 em pé, uma tabela por **semana de segunda a domingo** (a mesma das regras; dia de
     fora do mês fica cinza), entrada em cima e saída embaixo, "comp. ±X" no dia ajustado. Até 24 pessoas a semana não se
     parte entre páginas; acima disso cada semana começa em folha nova;
   - `mes`: A4 deitado, um dia por coluna, cor pelo turno e a linha **Trabalhando no dia**;
   - `individual`: um calendário por funcionário, com linha de ciência e sem número de página;
   - `turno`: uma linha por horário (`ScheduleSheet::shifts`; digitado igual ao turno entra na linha dele, compensação
     aparece como "(até HH:MM)"), mais Folga e Férias e afastamento; nome curto, inteiro quando dois ficariam iguais.

   O arquivo leva o formato no nome (`…-v1-mes.pdf`; o semanal, sem sufixo) e o rodapé, a escala e a versão (`pdfFooter`).
   A prévia tem os mesmos quatro formatos (`partials/preview-picker`).
   **Nenhum formato leva total por pessoa** (30/12/2026): no mural, folga a mais ou a menos vira intriga. Dias, horas, folgas
   e domingos trabalhados ficam só na tela: na versão (`partials/month-totals`) e na coluna **Mês** da grade
   (`ScheduleSheet::totals`), e só para o **coordenador do setor** da escala e o **RH** (`funcionarios.escala.aprovar`;
   o acesso total também alcança), por `ScheduleAccess::seesTotals`. Quem só monta não vê os totais do mês, não os recebe
   na resposta do salvamento e, na versão, não vê as colunas de horas Semana e Mês. A coluna **Sem.** da grade de montagem
   continua para todos: é ela que mostra o limite da semana.
   **Dia sem trabalho** (30/12/2026): a versão guarda em `snapshot.day_status` por que o dia não é folga — `vacation`
   (Férias), `leave` (Afastado, nunca o motivo) ou `out` (fora do contrato, "—"), por `EmployeeProfile::dayStatus`. Vale
   para o PDF, a tela da versão, Minha escala e os totais (não conta como folga). Versão anterior a 30/12/2026 não tem o
   dado: esses dias seguem como folga, e os totais avisam. `entries[].shift` guarda o nome do turno (antes, só a sigla).
   `GET …/versoes/{v}/pdf?funcionarios[]=…` tira
   só de quem foi escolhido (arquivo `…-parcial.pdf`); id que não está na versão é ignorado e, se não
   sobrar ninguém, volta com erro. O botão **PDF** (`partials/pdf-picker.blade.php`, na escala e na
   versão) abre os formatos e a lista com **Todos** ou **Só alguns**; na escala, já vem com quem está marcado na
   grade (`window.wsCheckedIds`).
   `POST …/validar` (confere sem gravar) continua disponível. Dias fora do contrato não se pintam;
   férias e afastamento se pintam (só avisam), mas repetir, copiar e padrão os deixam de folga.
   **Rascunhos** (28/12/2026, `partials/drafts`, tabela `work_schedule_drafts`): a grade em uso continua em
   `work_schedule_entries`, com o salvamento automático; o rascunho é uma **cópia com nome** dela, com os
   horários como estavam (mudar o turno depois não mexe nele). Rotas `work-schedules.drafts.*`
   (`funcionarios.escala.editar` + setor): guardar (`saveDraft`, até `WorkScheduleDraft::MAX_PER_SCHEDULE` = 20),
   abrir na grade (`loadDraft`), atualizar com a grade de agora (`updateDraft`) e excluir (`deleteDraft`). Abrir
   **troca** a grade; a que estava vira a cópia automática (`is_backup`, uma por escala), a não ser que esteja
   vazia ou já guardada igual. Quem não está mais na escala fica de fora, e turno excluído vira horário
   digitado. Com a escala no RH, nenhuma das ações vale. A tela espera o salvamento terminar antes de enviar
   (`whenSaved`).
   **Prévia em PDF** (28/12/2026, `GET …/{schedule}/previa`, `work-schedules.preview`, quem alcança o setor): a
   grade gravada no mesmo `pdf.blade.php` da versão, aberta no navegador (`WorkScheduleService::preview`, não
   grava nada), no formato escolhido no menu (`?formato=`, `partials/preview-picker`), com a tarja "PRÉVIA — escala ainda não publicada" e o total de bloqueios e avisos. Abre mesmo com
   bloqueio e também enquanto está com o RH. Publicada e sem mudança, o botão some: vale a versão.
5. **Enviar ao RH** (`funcionarios.escala.publicar`, `POST …/{schedule}/enviar`,
   `WorkScheduleService::submit`): não envia com bloqueio. Com aviso, exige a justificativa. Se a
   escala já foi publicada, exige o motivo da alteração. Sem mudança desde a última versão, não envia.
   Status vira `pending`, grava `submitted_by/at`, `submit_justification` e `submit_change_reason`
   e apaga a devolução anterior. Enquanto `pending`, `saveGrid` e `applyPattern` recusam
   ("A escala está com o RH para aprovação. Retire o envio para alterar.") e a tela abre só para
   leitura (`canEdit` falso no controller). **Retirar o envio** (`…/retirar`, mesma permissão,
   `recall`) volta a `draft`/`changed`.
   **Aprovar** (`funcionarios.escala.aprovar`, `…/aprovar`, `approve`): confere de novo; com
   bloqueio, ou aviso sem justificativa no envio, recusa ("Devolva ao setor…"). Senão cria
   `work_schedule_versions` com o snapshot, `submitted_by/at` de quem enviou e `published_by/at` de
   quem aprovou. **Devolver** (`…/devolver`, `returnToSector`): motivo obrigatório; volta a
   `draft`/`changed` com `returned_by/at` e `return_reason`, que a tela mostra no alto até o próximo
   envio (`WorkSchedule::isReturned()`; na lista, selo "Devolvida pelo RH"). A tela **Escalas**
   mostra a quem aprova a fila "Aguardando a aprovação do RH", de qualquer mês. O aviso no sino
   aos usuários de mesma matrícula (`WorkSchedulePublished`) está **desligado** desde 21/12/2026
   (`WorkScheduleService::NOTIFY_ON_PUBLISH`); o código continua pronto para religar.
   **Avisos da aprovação** (28/12/2026, `App\Services\WorkSchedule\WorkScheduleNotifier`, chamado
   pelo `WorkScheduleService`; notificação `App\Notifications\WorkScheduleReview`, canal `database`):
   - `submit` avisa quem tem `funcionarios.escala.aprovar` por setor ou individualmente
     (`AccessResolver::holderIds` — o acesso total não conta) **e** alcança o setor da escala
     (`ScheduleAccess::reaches`). Título "Escala para aprovar", com quem enviou.
   - `approve` e `returnToSector` avisam **quem enviou** (`submitted_by`, lido antes de limpar):
     "Escala aprovada pelo RH" (com quem aprovou e a versão) ou "Escala devolvida pelo RH" (com
     quem devolveu e o motivo).
   - Respondida (por qualquer um do RH) ou retirada (`recall`), os avisos "para aprovar" daquela
     escala ainda não lidos viram lidos: saem do sino e do pop-up.
   - Quem fez a movimentação não é avisado dela. Falha no aviso só registra no log; a escala já
     está gravada.
   - O data leva `popup: true` e `popup_action` ("Abrir a escala"): o `notifications.unreadJson`
     devolve em `popups` as não lidas com essa marca (não só as novas — quem estava fora vê ao
     entrar), e o layout (`layouts/app.blade.php`) abre uma janela dentro do Lara, uma de cada
     vez, mesmo sem a permissão de notificação do navegador. **Abrir** marca como lida
     (`notifications.markRead`) e leva à escala; **Depois** (ou Esc) só fecha — o navegador
     guarda o id em `localStorage` `lara-popups-dismissed` e não reabre; ela fica no sino. O
     mecanismo é genérico: outra notificação que deva abrir a janela só precisa de `popup: true`.
   - Com `popup: true`, o aviso também vai por **push no computador** (Chrome/Edge em segundo
     plano, sem janela do Lara aberta) para quem ligou "Receber avisos no computador" no sino —
     ver `docs/funcionalidades/notificacoes-push.md`.
6. **Minha escala** (`/minha-escala`, sem permissão): o funcionário vê os próprios dias na última
   versão publicada, nunca o rascunho. Era aberta pela notificação; com ela desligada, só pelo
   endereço (não há item no menu).

Situação da escala (`work_schedules.status`): `draft` (nunca publicada), `pending` (enviada ao RH,
"Aguardando o RH", desde 23/12/2026), `published` (o rascunho é igual à última versão) e `changed`
(publicada e alterada depois). Devolvida não é status: é `draft`/`changed` com `return_reason`.

## Quem alcança o quê

| Permissão | O que libera |
|---|---|
| `funcionarios.escala.editar` | Turnos, montar, conferir, aplicar padrão e salvar, nos **próprios setores**. |
| `funcionarios.escala.publicar` | **Enviar ao RH** e retirar o envio, nos **próprios setores** (o nome ficou de antes de 23/12/2026, quando o setor publicava sozinho). |
| `funcionarios.escala.aprovar` | **Aprovar** (publicar) ou **devolver** as escalas enviadas, dos setores que alcança (23/12/2026; para o RH, junto com `todas`). |
| `funcionarios.escala.todas` | Alcançar **todos** os setores (para o RH). Montar, enviar ou aprovar continua pedindo as de cima. |
| `funcionarios.escala.regras` | Limites com vigência, feriados e folgas concedidas pelo clube. |

O item de menu **Escalas** pede `acessar-escalas` (qualquer uma das cinco, `Permissions::ANY_OF`).
A régua de setor fica em `App\Services\WorkSchedule\ScheduleAccess`: cada um alcança os setores em
que está (`User::sectorIds()`). As rotas conferem a permissão da ação, e o controller confere o
setor. Setores de acesso total (Gerência, Diretoria, TI) têm `todas`.

## Banco

| Tabela | O que guarda |
|---|---|
| `employees.work_model`, `employees.sex` | `5x2`/`12x36` e `M`/`F`. Nulos no legado: a ficha exige; a planilha aceita em branco (não apaga). |
| `work_schedule_rules` | `valid_from` (única), `weekly_minutes`, `daily_minutes`, `break_minutes`, `rest_days_per_week`, `compensation_extra_minutes` (padrão 120), `notes`. Minutos. |
| `sectors.work_schedule_break_minutes` | Intervalo do setor em minutos (nulo = o da regra). Gravado só em `PUT /funcionarios/escalas/regras/intervalo` (`work-schedules.rules.breaks.update`, permissão `funcionarios.escala.regras`), como `H:MM`, entre `break_minutes` da regra vigente e `Limits::BREAK_MAX`; igual ao da regra grava nulo. Lido pelo `ScheduleContextBuilder` → `ScheduleContext::$sectorBreakMinutes` → `limitsOn()` (`Limits::withSectorBreak`, nunca abaixo da regra). `ruleLimitsOn()` dá a regra crua, usada para os dias de outras escalas (cada um com o intervalo do setor dele) e nos dias do mês vizinho da grade. A tela de Turnos e a folha "Digitar horários" usam o mesmo intervalo. Versão publicada não muda. |
| `sectors.work_schedule_daily_minutes`, `work_schedule_weekly_minutes` | Limite de horas do setor em minutos (28/12/2026; nulo = o da regra). Gravados só em `PUT /funcionarios/escalas/regras/horas` (`work-schedules.rules.hours.update`, permissão `funcionarios.escala.regras`), como `H:MM`, de 1h ao da regra vigente; igual ao da regra grava nulo. Lidos por `ScheduleContext::limitsOn()`. Versão publicada não muda. |
| `employees.work_schedule_compensation` | Compensação semanal só da pessoa (30/12/2026, padrão falso), gravada na ficha (`funcionarios.gerenciar`; fora da planilha). `EmployeeProfile::$weeklyCompensation` → `ScheduleContext::compensates()` → `Limits::dailyCap()`. Na tela, `compensates`/`compCap` do `$boot` e o **comp.** ao lado do nome. |
| `employees.trust_position` | Cargo de confiança (28/12/2026, padrão falso). `Employee::scopeOnSchedules()` tira a pessoa de `WorkSchedule::employees()` (grade, conferência, padrão, versão). Dias já marcados ficam no banco e voltam se a marca sair; em mês já encerrado, quem trabalhou nele continua na escala. |
| `work_schedule_drafts` | Rascunhos guardados (28/12/2026): `name`, `entries` (JSON com `employee_id`, `date`, `shift_id`, `start`, `end`, `compensation`), `is_backup`, `created_by`, `updated_by`. |
| `sectors.work_schedule_compensation` | Setor com acordo de compensação semanal (boolean, padrão falso). Gravado só em `PUT /funcionarios/escalas/regras/compensacao` (`work-schedules.rules.compensation.update`, permissão `funcionarios.escala.regras`). Lido pelo `ScheduleContextBuilder` → `ScheduleContext::$weeklyCompensation` → `Limits::dailyCap()`. Vale na hora para os rascunhos; versão publicada não muda. |
| `holidays` | `date` (única), `name`. É o primeiro calendário de feriados do Lara. O `App\Support\BusinessDays` continua sem usá-lo. |
| `granted_days_off` | Folgas concedidas pelo clube (29/12/2026): `date` (única), `name`. Gravada só em `POST`/`DELETE /funcionarios/escalas/regras/folgas-concedidas` (`work-schedules.rules.days-off.store`/`.destroy`, permissão `funcionarios.escala.regras`). Lida pelo `ScheduleContextBuilder` → `ScheduleContext::$grantedDaysOff` → `isRestFree()`. Vale na hora para os rascunhos; versão publicada não muda. Na grade, ponto verde no dia. |
| `work_shifts` | Turnos do setor: `code` (sigla de até 4), `start_time`/`end_time` (`HH:MM`), `active`. |
| `work_schedules` | Uma por `sector_id` + `month` (1º dia do mês). `status`, `current_version`. Envio ao RH (23/12/2026): `submitted_by/at`, `submit_justification`, `submit_change_reason` (só enquanto `pending`); última devolução: `returned_by/at`, `return_reason` (some no envio seguinte). |
| `work_schedule_entries` | Dia de trabalho do rascunho: `employee_id`, `date`, `work_shift_id`, horários copiados. Dia sem linha = folga. `work_shift_id` nulo = horário digitado (método manual, 22/12/2026). `compensation_minutes` (21/12/2026, padrão 0): ajuste da saída do dia marcado como compensação; `end_time` já vem ajustado. O snapshot da versão leva `compensation` em cada dia. |
| `work_schedule_versions` | Publicações congeladas: `snapshot` (JSON com funcionários, dias, horas e avisos aceitos), `justification`, `change_reason`, `published_by/at` (quem aprovou), `submitted_by/at` (quem enviou; nulo nas versões de antes de 23/12/2026). Nunca editadas. |

Migrations: `2026_12_21_100000_add_work_model_and_sex_to_employees`,
`2026_12_21_100100_create_work_schedule_tables` (idempotente, índices com nome curto),
`2026_12_21_100200_add_weekly_compensation_to_work_schedules` (idempotente),
`2026_12_21_100300_add_compensation_to_work_schedule_entries` (idempotente),
`2026_12_23_100000_add_break_minutes_to_sectors` (idempotente),
`2026_12_23_100200_add_approval_to_work_schedules` (idempotente),
`2026_12_28_130000_add_trust_position_to_employees`, `2026_12_28_130100_add_hour_limits_to_sectors` `2026_12_28_130200_create_work_schedule_drafts_table` e `2026_12_29_100000_create_granted_days_off_table` (idempotentes),
`2026_12_30_100000_add_weekly_compensation_to_employees` (idempotente).

## Implantação

1. `php artisan migrate` (cria as tabelas e as duas regras da EC 141/2026).
2. `PermissionCatalogSeeder` cria as 5 permissões (os scripts de deploy já rodam).
3. `route:cache` e `npm run build` (os scripts de deploy já rodam).
4. Na tela **Setores**: dar `funcionarios.escala.editar` e `funcionarios.escala.publicar` aos
   setores que montam a própria escala (ou só aos coordenadores), e `funcionarios.escala.todas`,
   `funcionarios.escala.aprovar` e `funcionarios.escala.regras` ao RH. Sem ninguém com `aprovar`,
   nenhuma escala é publicada.
5. O RH completa o **modelo de trabalho** e o **sexo** dos funcionários, de vários de uma vez em
   **Funcionários › Completar modelo e sexo** (`/funcionarios/completar`), pela ficha ou pela
   planilha. Sem isso, a escala de quem não tem esses dados não publica.
6. Cadastrar os feriados do ano e as folgas concedidas pelo clube em **Regras da Escala** (a folga num dia
   não cadastrado conta como folga a mais e avisa).
7. Desde 28/12/2026: marcar **Cargo de confiança** em quem tem horário livre, para a pessoa sair da escala.
8. Desde 30/12/2026: marcar **Compensação semanal** na ficha de quem tem o acordo num setor que não compensa.

## Referência técnica

- Motor, puro e sem banco: `App\Services\WorkSchedule\{ScheduleValidator, ValidationResult, Issue, ScheduleContext, EmployeeProfile, WorkedShift, Limits, WorkTime, PatternGenerator, Fmt}` e `Rules\*`
- Banco: `ScheduleContextBuilder` (monta o contexto), `WorkScheduleService` (**único caminho de gravação**: `open`, `saveGrid`, `applyPattern`, `saveDraft`, `updateDraft`, `loadDraft`, `deleteDraft`, `submit`, `recall`, `approve`, `returnToSector`), `ScheduleAccess`
- Models: `App\Models\WorkSchedule\{WorkSchedule, WorkScheduleEntry, WorkScheduleDraft, WorkScheduleVersion, WorkShift, WorkScheduleRule, Holiday, GrantedDayOff}`
- Controllers: `App\Http\Controllers\WorkSchedule\{WorkScheduleController, WorkShiftController, WorkScheduleRuleController, MyWorkScheduleController}`
- Telas: `resources/views/work-schedules/*` (o PDF usa `pdf.blade.php` e `pdf/*.blade.php`, com CSS próprio para o dompdf; contas em `App\Services\WorkSchedule\ScheduleSheet`)
- Notificação: `App\Notifications\WorkSchedulePublished` (canal `database`, como os avisos) — desligada desde 21/12/2026 por `WorkScheduleService::NOTIFY_ON_PUBLISH`
- Avisos da aprovação (28/12/2026): `App\Services\WorkSchedule\WorkScheduleNotifier` + `App\Notifications\WorkScheduleReview` (sino + pop-up do layout, `popups` em `NotificationController::unreadJson`)
- Rotas: `work-schedules.*` em `/funcionarios/escalas`, registradas **antes** do grupo `employees.*` (lá `/{employee}` casaria "escalas"), e `work-schedules.mine` em `/minha-escala`
- Testes: `tests/Unit/WorkSchedule/ScheduleRulesTest.php` (as travas), `tests/Unit/WorkSchedule/ScheduleSheetTest.php` (contas do PDF e totais) e `tests/Feature/Employees/WorkScheduleModuleTest.php` (telas, régua de setor, envio e aprovação do RH, avisos e pop-up da aprovação, PDF, Minha escala)

**Regra nova:** classe em `Rules\`, linha em `ScheduleValidator::rules()`, teste em
`ScheduleRulesTest`, linha na tabela "As travas" acima e no guia. **Número novo** (limite, prazo):
coluna em `work_schedule_rules` ou constante documentada em `Limits`, nunca um número solto numa regra.
