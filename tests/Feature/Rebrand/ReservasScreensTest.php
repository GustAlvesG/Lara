<?php

namespace Tests\Feature\Rebrand;

use App\Authorization\Permissions as P;
use App\Authorization\UserAccess;
use App\Models\Place;
use App\Models\PlaceGroup;
use App\Models\Schedule;
use App\Models\SchedulePayment;
use App\Models\Status;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Tests\Feature\Rebrand\Concerns\RendersScreens;
use Tests\TestCase;

/**
 * Reservas repaginado. A agenda continua listando os horários de cada local
 * para a reserva ser feita direto (marcar livres, achar o sócio, confirmar);
 * listas de agendamentos e pagamentos com busca no servidor; modalidades em
 * cartões com busca na página.
 *
 * Models não salvos, sem banco; usuário mock.
 */
class ReservasScreensTest extends TestCase
{
    use RendersScreens;

    private function recepcao()
    {
        return $this->usuario(new UserAccess([P::RESERVAS_AGENDAMENTOS, P::RESERVAS_PAGAMENTOS, P::RESERVAS_CONFIGURAR]));
    }

    private function miolo(string $html): string
    {
        $inicio = strpos($html, '<main');
        $fim = strpos($html, '<footer');

        return substr($html, (int) $inicio, $fim === false ? null : $fim - (int) $inicio);
    }

    /** Um local como o SchedulesService entrega: um horário de cada estado. */
    private function agenda(): array
    {
        $slot = fn (string $start, string $end, array $extra = []) => array_merge(['start_time' => $start, 'end_time' => $end], $extra);

        return [
            'Tênis' => [[
                'id' => 7, 'name' => 'Quadra 1', 'price' => 80, 'image' => null, 'group' => ['id' => 3],
                'time_options' => [
                    $slot('07:00', '08:00', ['past_date' => true]),
                    $slot('08:00', '09:00', ['in_progress' => true, 'price' => 40, 'price_factor' => 0.5, 'remaining_minutes' => 30]),
                    $slot('09:00', '10:00'),
                    $slot('10:00', '11:00', ['colides' => ['id' => 55, 'created_at' => now()->toDateTimeString()], 'colided_member' => ['name' => 'Ana Sócia', 'title' => '123'], 'colided_status_id' => 1]),
                    $slot('11:00', '12:00', ['colides' => ['id' => 56, 'created_at' => now()->subMinutes(4)->toDateTimeString()], 'colided_member' => ['name' => 'Bruno Sócio', 'title' => '456'], 'colided_status_id' => 3]),
                    $slot('12:00', '13:00', ['excluded_by_rule' => ['name' => 'Manutenção']]),
                ],
            ]],
        ];
    }

    public function test_agenda_mantem_a_lista_de_horarios_para_reservar(): void
    {
        $html = $this->tela($this->recepcao(), 'schedule.index', [], 'location.index', [
            'modalities' => $this->agenda(), 'date' => Carbon::today()->toDateString(),
        ]);

        // Horário livre é botão que marca o checkbox enviado no POST.
        $this->assertStringContainsString("toggleSlot(this, '7', '09:00')", $html);
        $this->assertStringContainsString('name="selected_slots[]"', $html);
        $this->assertStringContainsString('aria-pressed="false"', $html);
        // Em andamento mostra o valor proporcional.
        $this->assertStringContainsString('resta 30 min', $html);
        $this->assertStringContainsString('(50%)', $html);
        // Ocupado leva ao agendamento; pendente mostra a espera.
        $this->assertStringContainsString(route('schedule.show', ['id' => 55]), $html);
        $this->assertStringContainsString('Pendente ·', $html);
        $this->assertStringContainsString('Manutenção', $html);
        $this->assertStringContainsString('Já passou', $html);
        // O formulário da reserva continua o mesmo.
        $this->assertStringContainsString('action="' . route('schedule.store.web') . '"', $html);
        $this->assertStringContainsString('id="member-search-7"', $html);
        $this->assertStringContainsString('id="submit-btn-7"', $html);
        // O cartão do local não corta a lista de sócios encontrados.
        $this->assertDoesNotMatchRegularExpression('#class="court-card[^"]*overflow-hidden#', $html);
        $this->assertMatchesRegularExpression('#id="form-container-7" class="[^"]*relative z-20#', $html);
        // Preço vem do local do formulário (antes saía do último local do laço).
        $this->assertStringContainsString('data-price="80"', $html);
        $this->assertStringContainsString('form.dataset.price', $html);
        // Busca na página, sem placeholder externo nem paleta antiga.
        $this->assertStringContainsString('laraSearch(', $html);
        $this->assertStringContainsString('id="agenda"', $html);
        $this->assertStringNotContainsString('placehold.co', $html);
        $this->assertDoesNotMatchRegularExpression('#\b(?:bg|text|border)-(?:gray|indigo|green|yellow)-\d{2,3}\b#', $this->miolo($html));

        // Identidade de Reservas (11/11/2026): a capa da quadra com a ocupação do
        // dia (2 reservados de 4 reserváveis) e a faixa de ocupação do local.
        $this->assertStringContainsString('res-court', $html);
        $this->assertStringContainsString('aria-valuenow="50" aria-label="Ocupação do dia"', $html);
        $this->assertStringContainsString('2/6 reservados', $html);
        $this->assertStringContainsString('<span data-s="warn" title="11:00 – 12:00"></span>', $html);
        $this->assertStringContainsString('onclick="generatePDFTable(', $html);
    }

    public function test_lista_de_agendamentos_busca_socio_com_filtros(): void
    {
        $place = (new Place)->forceFill(['id' => 7, 'name' => 'Quadra 1']);
        $place->setRelation('group', (new PlaceGroup)->forceFill(['id' => 3, 'name' => 'Tênis']));
        $schedule = (new Schedule)->forceFill([
            'id' => 90, 'status_id' => 3, 'price' => 80,
            'start_schedule' => '2026-10-01 09:00:00', 'end_schedule' => '2026-10-01 10:00:00',
        ]);
        $schedule->setRelation('place', $place);
        $schedule->setRelation('member', null);
        $schedule->setRelation('status', null);

        $html = $this->tela($this->recepcao(), 'schedule.list', [], 'location.schedule.index', [
            'schedules' => new LengthAwarePaginator([$schedule], 1, 25, 1, ['path' => route('schedule.list')]),
            'places' => collect([$place]),
            'statuses' => collect([(new Status)->forceFill(['id' => 3, 'portuguese' => 'Pendente'])]),
        ], ['member' => 'ana', 'status_id' => '3']);

        $this->assertStringContainsString('name="member"', $html);
        $this->assertStringContainsString('value="ana"', $html);
        $this->assertMatchesRegularExpression('#<option value="3"\s+selected#', $html);
        $this->assertStringContainsString('Limpar', $html);
        $this->assertStringContainsString(route('schedule.show', 90), $html);
        $this->assertStringContainsString('bg-warn-soft', $html);
    }

    public function test_pagamentos_com_busca_e_metodo_por_extenso(): void
    {
        $payment = (new SchedulePayment)->forceFill([
            'id' => 12, 'status_id' => 1, 'payment_method' => 'credit_card', 'paid_amount' => 80, 'refunded_amount' => 0,
            'paid_at' => '2026-10-01 09:30:00',
        ]);
        $payment->setRelation('schedules', collect());
        $payment->setRelation('status', (new Status)->forceFill(['id' => 1, 'portuguese' => 'Pago']));

        $html = $this->tela($this->recepcao(), 'payment.index', [], 'payments.index', [
            'payments' => new LengthAwarePaginator([$payment], 1, 25, 1, ['path' => route('payment.index')]),
            'statuses' => collect(),
        ]);

        $this->assertStringContainsString('name="member"', $html);
        $this->assertStringContainsString('name="payment_method"', $html);
        $this->assertStringContainsString('Cartão de crédito', $html);
        $this->assertStringContainsString(route('payment.show', 12), $html);

        // Período (pagamento ou horário), extração e a coluna do local/horário.
        $this->assertStringContainsString('name="date_from"', $html);
        $this->assertStringContainsString('name="date_to"', $html);
        $this->assertStringContainsString('name="period_by"', $html);
        $this->assertStringContainsString(route('payment.export'), $html);
        $this->assertStringContainsString('Local e horário', $html);
    }

    public function test_modalidades_em_cartoes_com_busca(): void
    {
        $group = (new PlaceGroup)->forceFill(['id' => 3, 'name' => 'Tênis', 'category' => 'esporte', 'image_horizontal' => null]);
        $group->setRelation('places', collect([['price' => 80], ['price' => 60]]));

        $html = $this->tela($this->recepcao(), 'place-group.index', [], 'location.placeGroup.index', [
            'groups' => collect([$group]),
        ]);

        $this->assertStringContainsString('id="modalidades"', $html);
        $this->assertStringContainsString('a partir de R$ 60,00', $html);
        $this->assertStringContainsString(route('place-group.show', 3), $html);
        $this->assertStringNotContainsString('placehold.co', $html);
        $this->assertStringNotContainsString('pagination.js', $html);
        // Aba própria no menu de Reservas, não só o botão da agenda.
        $this->assertStringContainsString('Locais e Grupos', $html);
    }

    public function test_aba_locais_e_grupos_so_para_quem_configura(): void
    {
        $semConfigurar = $this->usuario(new UserAccess([P::RESERVAS_AGENDAMENTOS]));

        $html = $this->tela($semConfigurar, 'schedule.list', [], 'location.schedule.index', [
            'schedules' => new LengthAwarePaginator([], 0, 25),
            'places' => collect(),
            'statuses' => collect(),
        ]);

        $this->assertStringNotContainsString('Locais e Grupos', $html);
    }

    /** O texto do Alpine vai em JSON (acento como \\u00ea, barra como \\/): volta ao que o navegador lê. */
    private function semEscape(string $html): string
    {
        // Js::from põe o JSON dentro de uma string JS: as barras vêm repetidas.
        $html = preg_replace_callback('/\\\\+u([0-9a-fA-F]{4})/', fn ($m) => mb_chr(hexdec($m[1]), 'UTF-8'), $html);

        return preg_replace('#\\\\+/#', '/', $html);
    }

    /** Regra de locação de exemplo, sem banco (23/12/2026). */
    private function regra(array $extra = []): \App\Models\ScheduleRules
    {
        $rule = (new \App\Models\ScheduleRules)->forceFill(array_merge([
            'id' => 41, 'name' => 'Torneio de Natal', 'type' => 'exclude',
            'start_date' => '2026-12-24', 'end_date' => '2026-12-26', 'start_time' => '18:00:00', 'end_time' => '22:00:00',
        ], $extra));
        $rule->setRelation('weekdays', collect([(new \App\Models\Weekday)->forceFill(['id' => 1]), (new \App\Models\Weekday)->forceFill(['id' => 7])]));
        $rule->setRelation('places', collect([(new Place)->forceFill(['id' => 7, 'name' => 'Quadra 1', 'place_group_id' => 3])]));

        return $rule;
    }

    private function grupoComQuadras(): PlaceGroup
    {
        $group = (new PlaceGroup)->forceFill(['id' => 3, 'name' => 'Tênis']);
        $group->setRelation('places', collect([
            (new Place)->forceFill(['id' => 7, 'name' => 'Quadra 1', 'status_id' => 1, 'contactor_id' => 2]),
            (new Place)->forceFill(['id' => 8, 'name' => 'Saibro', 'status_id' => 1, 'contactor_id' => null]),
        ]));

        return $group;
    }

    public function test_nova_regra_pergunta_da_luz_a_quem_pode(): void
    {
        $group = $this->grupoComQuadras();
        $dados = ['group' => $group, 'rule' => null, 'places' => $group->places, 'contactors' => collect([2 => 'Tênis 1 e 2']), 'canLights' => true];

        $html = $this->semEscape($this->miolo($this->tela($this->recepcao(), 'place-group.createScheduleRule', ['id' => 3], 'location.rule.create', $dados)));

        $this->assertStringContainsString('Nova regra de locação', $html);
        $this->assertStringContainsString('Bloquear horários', $html);
        $this->assertStringContainsString('Acender as luzes durante o bloqueio?', $html);
        // A luz pode passar do bloqueio: acender antes e apagar depois.
        $this->assertStringContainsString('Mesmo horário do bloqueio', $html);
        $this->assertStringContainsString('Estender a luz', $html);
        $this->assertStringContainsString('Acender antes do início', $html);
        $this->assertStringContainsString('Apagar depois do fim', $html);
        $this->assertStringContainsString('ruleForm(', $html);
        $this->assertStringContainsString('Tênis 1 e 2', $html);
        $this->assertStringContainsString(route('schedule-rules.store'), $html);
        // Nada do formulário antigo (x-crud.create, Bootstrap).
        $this->assertStringNotContainsString('col-10', $html);
        $this->assertStringNotContainsString('Grupos de Espaços', $html);
    }

    public function test_editar_regra_com_luz_sem_permissao_de_luz(): void
    {
        $group = $this->grupoComQuadras();
        $rule = $this->regra();
        $override = (new \App\Models\HomeAssistantOverride)->forceFill(['name' => 'Bloqueio: Torneio de Natal', 'is_active' => true]);
        $override->setRelation('windows', collect([(new \App\Models\HomeAssistantOverrideWindow)->forceFill(['turn_on_at' => '17:30', 'turn_off_at' => '23:00'])]));
        $rule->setRelation('lightingOverride', $override);
        $dados = ['group' => $group, 'rule' => $rule, 'places' => $group->places, 'contactors' => collect([2 => 'Tênis 1 e 2']), 'canLights' => false];

        $html = $this->semEscape($this->miolo($this->tela($this->recepcao(), 'place-group.editScheduleRule', ['id' => 41], 'location.rule.edit', $dados)));

        $this->assertStringContainsString('Torneio de Natal', $html);
        $this->assertStringContainsString('Salvar alterações', $html);
        $this->assertStringContainsString('17:30 às 23:00', $html);
        $this->assertStringContainsString(route('place-group.updateScheduleRule', 41), $html);
    }

    public function test_lista_de_regras_com_luz_e_encerradas_recolhidas(): void
    {
        Carbon::setTestNow('2026-12-23 10:00:00');
        $comLuz = $this->regra();
        $override = (new \App\Models\HomeAssistantOverride)->forceFill(['name' => 'Bloqueio: Torneio de Natal', 'is_active' => true]);
        $override->setRelation('windows', collect([(new \App\Models\HomeAssistantOverrideWindow)->forceFill(['turn_on_at' => '18:00:00', 'turn_off_at' => '22:00:00'])]));
        $comLuz->setRelation('lightingOverride', $override);
        $antiga = $this->regra(['id' => 42, 'name' => 'Reforma do saibro', 'start_date' => '2026-01-10', 'end_date' => '2026-02-10', 'start_time' => null, 'end_time' => null]);
        $antiga->setRelation('lightingOverride', null);

        $html = $this->semEscape((string) $this->view('location.placeGroup.partials.place-group-rules', [
            'item' => (new PlaceGroup)->forceFill(['id' => 3]),
            'rules' => collect([$antiga, $comLuz]),
        ]));
        Carbon::setTestNow();

        $this->assertStringContainsString('Bloqueio', $html);
        $this->assertStringContainsString('Agendada', $html);
        $this->assertStringContainsString('Luz 18:00–22:00', $html);
        $this->assertStringContainsString('Sáb e dom', $html);
        $this->assertStringContainsString('Encerradas (1)', $html);
        $this->assertStringContainsString('O dia inteiro', $html);
        $this->assertStringContainsString('agendamento de luz dela no Home Assistant também sai', $html);
    }

    public function test_cartao_de_regra_no_formulario_do_local(): void
    {
        // filterRules entrega `places` como array de arrays, não como coleção.
        $rule = $this->regra();
        $rule->places = [['id' => 7, 'name' => 'Quadra 1'], ['id' => 8, 'name' => 'Saibro']];

        $html = (string) $this->view('location.placeGroup.partials.rule-card', [
            'rule' => $rule, 'checkbox' => true, 'place' => (new Place)->forceFill(['id' => 8]),
        ]);

        $this->assertStringContainsString('Quadra 1 e Saibro', $html);
        $this->assertStringContainsString('Vale para este local', $html);
        $this->assertMatchesRegularExpression('/value="41"\s+checked/', $html);
        $this->assertStringNotContainsString('Editar', $html);
    }
}

