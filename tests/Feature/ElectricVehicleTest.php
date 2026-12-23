<?php

namespace Tests\Feature;

use App\Authorization\Permissions as P;
use App\Authorization\UserAccess;
use App\Models\Parking\ElectricVehicle;
use App\Models\Parking\ElectricVehiclePhoto;
use App\Services\Parking\ElectricVehicleMemberDirectory;
use App\Services\Parking\ElectricVehicleService;
use App\Services\Parking\PersonSearch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Feature\Rebrand\Concerns\RendersScreens;
use Tests\TestCase;

/**
 * SIV › Motos Elétricas (14/12/2026). Sem RefreshDatabase: só a migration
 * desta feature, no SQLite :memory: do phpunit.xml. O MultiClubes é o
 * ElectricVehicleMemberDirectory, trocado por um mock, e as fotos vão para um
 * disco falso.
 */
class ElectricVehicleTest extends TestCase
{
    use RendersScreens;

    private const TOKEN = 'token-de-teste';

    protected function setUp(): void
    {
        parent::setUp();

        (require base_path('database/migrations/2026_12_14_140000_create_electric_vehicles_tables.php'))->up();
        Storage::fake(ElectricVehiclePhoto::DISK);
        config(['services.api.token' => self::TOKEN, 'services.api.legacy_enabled' => true]);
    }

    private function multiclubes(?\Throwable $falha = null): void
    {
        $socios = [
            10 => ['id' => 10, 'name' => 'Marina Costa', 'title_code' => '12345', 'document' => '***.982.247-**', 'titular' => true],
            11 => ['id' => 11, 'name' => 'Pedro Costa', 'title_code' => '12345', 'document' => '', 'titular' => false],
            20 => ['id' => 20, 'name' => 'Otávio Lima', 'title_code' => '777', 'document' => '', 'titular' => true],
        ];

        $mock = Mockery::mock(ElectricVehicleMemberDirectory::class);
        if ($falha) {
            $mock->shouldReceive('find', 'search')->andThrow($falha);
        } else {
            $mock->shouldReceive('find')->andReturnUsing(fn (int $id) => $socios[$id] ?? null);
            $mock->shouldReceive('search')->andReturn(array_values($socios));
        }
        $this->app->instance(ElectricVehicleMemberDirectory::class, $mock);
        $this->app->forgetInstance(ElectricVehicleService::class);
    }

    private function secretaria()
    {
        return $this->usuario(new UserAccess([P::SIV_MOTOS_ELETRICAS_CADASTRAR]), 'Sônia Secretaria');
    }

    private function portaria()
    {
        return $this->usuario(new UserAccess([P::SIV_MOTOS_ELETRICAS]), 'Paulo Porteiro');
    }

    private function foto(string $nome = 'moto.jpg', int $w = 2400, int $h = 1800): UploadedFile
    {
        return UploadedFile::fake()->image($nome, $w, $h);
    }

    private function dados(array $extra = []): array
    {
        return array_merge([
            'member_id' => 10,
            'chassis' => 'lx-500 abc.123',
            'brand_model' => 'Voltz EV1',
            'color' => 'Vermelha',
            'notes' => 'Segredo da secretaria',
            'photos' => [$this->foto()],
        ], $extra);
    }

    private function cadastrar(array $extra = []): ElectricVehicle
    {
        $this->multiclubes();
        $this->actingAs($this->secretaria())
            ->postJson(route('electric-vehicles.store'), $this->dados($extra))
            ->assertOk();

        return ElectricVehicle::latest('id')->firstOrFail();
    }

    // ---- Cadastro ----------------------------------------------------------

    public function test_cadastra_com_os_dados_do_multiclubes_e_reduz_as_fotos(): void
    {
        $v = $this->cadastrar([
            'member_name' => 'Nome Forjado', 'title_code' => '999',
            'photos' => [$this->foto(), $this->foto('chassi.png', 400, 300)],
        ]);

        $this->assertSame('Marina Costa', $v->member_name, 'O nome vem do MultiClubes, não do formulário.');
        $this->assertSame('12345', $v->title_code);
        $this->assertTrue($v->member_titular);
        $this->assertSame('LX500ABC123', $v->chassis);
        $this->assertSame('Sônia Secretaria', $v->created_by_name);
        $this->assertSame([1, 2], $v->photos->pluck('position')->all());

        $disk = Storage::disk(ElectricVehiclePhoto::DISK);
        $grande = getimagesizefromstring($disk->get($v->photos[0]->file));
        $this->assertSame([1600, 1200, IMAGETYPE_JPEG], [$grande[0], $grande[1], $grande[2]]);
        $this->assertSame(480, getimagesizefromstring($disk->get($v->photos[0]->thumb))[0]);
        $this->assertSame(400, getimagesizefromstring($disk->get($v->photos[1]->file))[0], 'Foto pequena não é ampliada.');
    }

    public function test_envio_comum_redireciona_para_a_ficha(): void
    {
        $this->multiclubes();

        $this->actingAs($this->secretaria())
            ->post(route('electric-vehicles.store'), $this->dados())
            ->assertRedirect(route('electric-vehicles.show', ElectricVehicle::firstOrFail()))
            ->assertSessionHas('success', 'Moto elétrica cadastrada.');
    }

    public function test_exige_de_uma_a_tres_fotos_de_verdade(): void
    {
        $this->multiclubes();
        $this->actingAs($this->secretaria());

        $casos = [
            [[], 'Inclua pelo menos uma foto do veículo.'],
            [array_fill(0, 4, $this->foto(w: 50, h: 50)), 'São no máximo 3 fotos por veículo.'],
            [[UploadedFile::fake()->create('virus.jpg', 5, 'image/jpeg')], 'A foto não é uma imagem JPG, PNG ou WEBP.'],
        ];

        foreach ($casos as [$fotos, $mensagem]) {
            $this->postJson(route('electric-vehicles.store'), $this->dados(['photos' => $fotos]))
                ->assertUnprocessable()->assertJsonPath('errors.photos.0', $mensagem);
        }

        $this->assertSame(0, ElectricVehicle::count());
        $this->assertSame([], Storage::disk(ElectricVehiclePhoto::DISK)->allFiles());
    }

    public function test_chassi_e_obrigatorio_ou_tem_motivo(): void
    {
        $this->multiclubes();
        $this->actingAs($this->secretaria());

        $this->postJson(route('electric-vehicles.store'), $this->dados(['chassis' => ' - ']))
            ->assertJsonPath('errors.chassis.0', 'Informe a identificação, ou marque "Sem identificação / ilegível".');
        $this->postJson(route('electric-vehicles.store'), $this->dados(['no_chassis' => '1']))
            ->assertJsonValidationErrorFor('no_chassis_reason');
        $this->assertSame(0, ElectricVehicle::count());

        // Marcado, o que sobrou digitado no chassi é descartado; e dois "sem chassi" convivem.
        $semChassi = ['no_chassis' => '1', 'no_chassis_reason' => 'Número raspado'];
        $this->assertNull($this->cadastrar($semChassi)->chassis);
        $this->assertSame('Número raspado', $this->cadastrar($semChassi)->no_chassis_reason);
        $this->assertSame(2, ElectricVehicle::count());
    }

    public function test_chassi_repetido_so_depois_da_baixa(): void
    {
        $primeira = $this->cadastrar();

        $this->postJson(route('electric-vehicles.store'), $this->dados(['member_id' => 20, 'chassis' => 'LX500 ABC 123']))
            ->assertJsonPath('errors.chassis.0', 'Esta identificação já está cadastrada para Marina Costa (matrícula 12345). Se a moto mudou de dono, dê baixa naquele cadastro antes.');

        $this->put(route('electric-vehicles.retire', $primeira), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->put(route('electric-vehicles.retire', $primeira), ['reason' => 'Vendeu a moto'])
            ->assertRedirect(route('electric-vehicles.show', $primeira));
        $primeira->refresh();
        $this->assertFalse($primeira->isActive());
        $this->assertSame('LX500ABC123', $primeira->chassis, 'O histórico guarda o chassi.');

        $segunda = $this->cadastrar(['member_id' => 20]);
        $this->assertSame('Otávio Lima', $segunda->member_name);

        // A primeira não volta enquanto a segunda estiver ativa.
        $this->put(route('electric-vehicles.reactivate', $primeira))->assertSessionHasErrors('chassis');
        $this->assertFalse($primeira->refresh()->isActive());

        $this->put(route('electric-vehicles.retire', $segunda), ['reason' => 'Cadastro errado']);
        $this->put(route('electric-vehicles.reactivate', $primeira))->assertSessionHasNoErrors();
        $this->assertTrue($primeira->refresh()->isActive());
        $this->assertNull($primeira->retired_reason);
    }

    /** Dois envios ao mesmo tempo passam pela conferência: quem segura é o índice. */
    public function test_indice_unico_segura_o_chassi_e_apaga_os_arquivos(): void
    {
        $this->cadastrar();
        $arquivos = Storage::disk(ElectricVehiclePhoto::DISK)->allFiles();

        $gravar = new \ReflectionMethod(ElectricVehicleService::class, 'persist');
        $repetido = new ElectricVehicle([
            'member_id' => 20, 'member_name' => 'X', 'title_code' => '1',
            'chassis' => 'LX500ABC123', 'active_chassis' => 'LX500ABC123',
        ]);

        try {
            $gravar->invoke(app(ElectricVehicleService::class), $repetido, [$this->foto()], []);
            $this->fail('Deveria recusar.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('chassis', $e->errors());
        }

        $this->assertSame(1, ElectricVehicle::count());
        $this->assertSame($arquivos, Storage::disk(ElectricVehiclePhoto::DISK)->allFiles());
    }

    public function test_multiclubes_fora_ou_socio_inativo_nao_grava(): void
    {
        $this->multiclubes(new \RuntimeException('SQL Server fora'));
        $this->actingAs($this->secretaria());

        $this->postJson(route('electric-vehicles.store'), $this->dados())
            ->assertJsonPath('errors.member_id.0', 'O MultiClubes não respondeu. Tente de novo em alguns minutos.');
        $this->getJson(route('electric-vehicles.members', ['term' => '12345']))->assertStatus(503);

        $this->multiclubes();
        $this->postJson(route('electric-vehicles.store'), $this->dados(['member_id' => 99]))
            ->assertJsonPath('errors.member_id.0', 'Sócio não encontrado ou inativo no MultiClubes. Faça a busca de novo.');
        $this->assertSame(0, ElectricVehicle::count());
    }

    // ---- Edição ------------------------------------------------------------

    public function test_edita_sem_multiclubes_e_troca_as_fotos(): void
    {
        $v = $this->cadastrar(['photos' => [$this->foto(), $this->foto()]]);
        [$sai, $fica] = $v->photos;
        $this->multiclubes(new \RuntimeException('SQL Server fora'));

        $this->actingAs($this->secretaria())->putJson(route('electric-vehicles.update', $v), $this->dados([
            'color' => 'Azul', 'photos' => [$this->foto()], 'remove_photos' => [$sai->id],
        ]))->assertOk();

        $v = $v->fresh('photos');
        $this->assertSame('Azul', $v->color);
        $this->assertSame('Sônia Secretaria', $v->updated_by_name);
        $this->assertCount(2, $v->photos);
        $this->assertSame($fica->id, $v->photos[0]->id);

        $disk = Storage::disk(ElectricVehiclePhoto::DISK);
        $disk->assertMissing([$sai->file, $sai->thumb]);
        $disk->assertExists([$fica->file, $fica->thumb]);
    }

    public function test_edicao_nao_deixa_o_cadastro_sem_foto_nem_com_quatro(): void
    {
        $v = $this->cadastrar();
        $foto = $v->photos->first();

        $this->putJson(route('electric-vehicles.update', $v), $this->dados(['photos' => [], 'remove_photos' => [$foto->id]]))
            ->assertJsonPath('errors.photos.0', 'Inclua pelo menos uma foto do veículo.');
        $this->putJson(route('electric-vehicles.update', $v), $this->dados(['photos' => array_fill(0, 3, $this->foto(w: 50, h: 50))]))
            ->assertJsonPath('errors.photos.0', 'São no máximo 3 fotos por veículo.');

        // Foto de outro cadastro na lista de remoção é ignorada.
        $outra = $this->cadastrar(['chassis' => 'OUTRO999']);
        $this->putJson(route('electric-vehicles.update', $v), $this->dados(['photos' => [], 'remove_photos' => [$outra->photos->first()->id]]))->assertOk();
        $this->assertCount(1, $outra->fresh('photos')->photos);
        Storage::disk(ElectricVehiclePhoto::DISK)->assertExists($foto->file);
    }

    public function test_cadastro_com_baixa_nao_edita(): void
    {
        $v = $this->cadastrar();
        $this->put(route('electric-vehicles.retire', $v), ['reason' => 'Vendeu']);

        $this->get(route('electric-vehicles.edit', $v))->assertRedirect(route('electric-vehicles.show', $v));
        $this->putJson(route('electric-vehicles.update', $v), $this->dados())->assertJsonValidationErrorFor('member_id');
    }

    // ---- Busca -------------------------------------------------------------

    public function test_busca_por_matricula_nome_chassi_modelo_e_cor(): void
    {
        $this->cadastrar();
        $this->cadastrar(['member_id' => 20, 'chassis' => 'ZZ9988776', 'brand_model' => 'Shineray', 'color' => 'Preta']);

        $nomes = fn (string $q) => ElectricVehicle::search($q)->orderBy('id')->pluck('member_name')->all();

        foreach (['12345', 'marina', 'costa marina', 'c123', 'LX-500', 'lx 500 abc', 'voltz vermelha'] as $q) {
            $this->assertSame(['Marina Costa'], $nomes($q), $q);
        }
        $this->assertSame(['Otávio Lima'], $nomes('preta'));
        $this->assertSame([], $nomes('1234'), 'Matrícula só inteira: um pedaço traria outra família.');
        $this->assertSame([], $nomes('voltz preta'), 'Todas as palavras precisam casar.');
        $this->assertCount(2, $nomes('%'), 'Curinga sozinho é como busca vazia.');
    }

    // ---- Telas e permissões ------------------------------------------------

    public function test_telas_da_secretaria(): void
    {
        $v = $this->cadastrar();
        $irma = $this->cadastrar(['member_id' => 11, 'chassis' => 'IRMA12345']);

        $this->get(route('electric-vehicles.index'))->assertOk()
            ->assertSee('Marina Costa')->assertSee('LX500ABC123')->assertSee('Nova moto elétrica');
        $this->get(route('electric-vehicles.index', ['q' => 'nada disso']))->assertOk()->assertSee('Nada encontrado para');
        $this->get(route('electric-vehicles.index', ['q' => ['x'], 'status' => ['y']]))->assertOk();
        $this->get(route('electric-vehicles.create'))->assertOk()->assertSee('Sem identificação / ilegível')->assertSee('evForm(', false);
        $this->get(route('electric-vehicles.edit', $v))->assertOk()->assertSee('LX500ABC123');
        $this->get(route('electric-vehicles.show', $v))->assertOk()
            ->assertSee('Segredo da secretaria')->assertSee('Dar baixa')
            ->assertSee('Outras motos elétricas da matrícula 12345')->assertSee($irma->member_name);

        $this->getJson(route('electric-vehicles.members', ['term' => 'costa']))->assertOk()->assertJsonPath('members.0.id', 10);

        $this->put(route('electric-vehicles.retire', $v), ['reason' => 'Vendeu a moto']);
        $this->get(route('electric-vehicles.index'))->assertDontSee('LX500ABC123');
        $this->get(route('electric-vehicles.index', ['status' => 'baixados']))->assertSee('LX500ABC123');
        $this->get(route('electric-vehicles.show', $v))->assertSee('Vendeu a moto')->assertSee('Reativar');
    }

    public function test_portaria_consulta_mas_nao_grava(): void
    {
        $v = $this->cadastrar();
        $foto = $v->photos->first();
        $this->actingAs($this->portaria());

        $this->get(route('electric-vehicles.index'))->assertOk()->assertDontSee('Nova moto elétrica');
        $this->get(route('electric-vehicles.show', $v))->assertOk()->assertDontSee('Dar baixa');
        $this->get(route('electric-vehicles.photo', [$v, $foto]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->get(route('electric-vehicles.create'))->assertForbidden();
        $this->get(route('electric-vehicles.members', ['term' => 'x']))->assertForbidden();
        $this->post(route('electric-vehicles.store'), $this->dados())->assertForbidden();
        $this->put(route('electric-vehicles.update', $v), $this->dados())->assertForbidden();
        $this->put(route('electric-vehicles.retire', $v), ['reason' => 'Vendeu'])->assertForbidden();
        $this->put(route('electric-vehicles.reactivate', $v))->assertForbidden();
    }

    public function test_sem_permissao_nao_ve_nem_a_foto(): void
    {
        $v = $this->cadastrar();
        $this->actingAs($this->usuario(new UserAccess([P::SIV_BUSCA])));

        $this->get(route('electric-vehicles.index'))->assertForbidden();
        $this->get(route('electric-vehicles.show', $v))->assertForbidden();
        $this->get(route('electric-vehicles.photo', [$v, $v->photos->first()]))->assertForbidden();
    }

    public function test_foto_de_outro_cadastro_da_404(): void
    {
        $v = $this->cadastrar();
        $outra = $this->cadastrar(['chassis' => 'OUTRO999']);

        $this->get(route('electric-vehicles.photo', [$v, $outra->photos->first()]))->assertNotFound();
    }

    public function test_busca_por_pessoa_traz_as_motos_do_titulo(): void
    {
        $this->cadastrar();
        $this->cadastrar(['member_id' => 11, 'chassis' => 'IRMA12345']);
        $this->cadastrar(['member_id' => 20, 'chassis' => 'OUTRO999']);

        $pessoa = ['key' => 'socio:11', 'kind' => 'socio', 'label' => 'Sócio', 'name' => 'Pedro Costa', 'ident' => 'Mat. 12345',
            'detail' => null, 'telephone' => null, 'title_code' => '12345'];
        $busca = app(PersonSearch::class);

        $this->assertSame(['Pedro Costa', 'Marina Costa'], $busca->electricVehicles($pessoa)->pluck('member_name')->all(), 'A da própria pessoa primeiro.');
        $this->assertTrue($busca->electricVehicles(['key' => 'terceirizado:11', 'kind' => 'terceirizado'] + $pessoa)->isEmpty());

        // Na tela, só para quem pode ver motos elétricas.
        $mock = Mockery::mock(PersonSearch::class)->makePartial();
        $mock->shouldReceive('candidates')->andReturn(['people' => [$pessoa], 'members_unavailable' => false]);
        $mock->shouldReceive('entries')->andReturn(['entries' => [], 'plates' => [], 'total' => 0, 'truncated' => false]);
        $this->app->instance(PersonSearch::class, $mock);
        $envio = ['term' => 'Pedro', 'from' => '2026-12-01', 'to' => '2026-12-07'];

        $this->actingAs($this->usuario(new UserAccess([P::SIV_BUSCA, P::SIV_MOTOS_ELETRICAS])))
            ->post(route('parking.person'), $envio)->assertOk()->assertSee('IRMA12345');
        $this->actingAs($this->usuario(new UserAccess([P::SIV_BUSCA])))
            ->post(route('parking.person'), $envio)->assertOk()->assertDontSee('IRMA12345');
    }

    // ---- API da guarita ----------------------------------------------------

    public function test_api_da_guarita(): void
    {
        $v = $this->cadastrar();
        $foto = $v->photos->first();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/parking/electric-vehicles?q=marina')->assertUnauthorized();

        $headers = ['Authorization' => 'Bearer ' . self::TOKEN];
        $this->getJson('/api/parking/electric-vehicles?q=a', $headers)->assertStatus(422)->assertJsonPath('error', 'term_required');

        $path = "/api/parking/electric-vehicles/{$v->id}/photos/{$foto->id}";
        $resposta = $this->getJson('/api/parking/electric-vehicles?q=abc123', $headers)->assertOk();
        $this->assertSame([
            'ok' => true,
            'truncated' => false,
            'vehicles' => [[
                'id' => $v->id,
                'title_code' => '12345',
                'member_name' => 'Marina Costa',
                'member_type' => 'titular',
                'chassis' => 'LX500ABC123',
                'brand_model' => 'Voltz EV1',
                'color' => 'Vermelha',
                'photos' => [['id' => $foto->id, 'path' => $path, 'thumb_path' => $path . '?size=thumb']],
            ]],
        ], $resposta->json(), 'A observação e o CPF não vão para a guarita.');

        $this->get($path)->assertUnauthorized();
        $this->get($path . '?size=thumb', $headers)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        // Com baixa, some da busca e a foto também.
        app(ElectricVehicleService::class)->retire($v, 'Vendeu', $this->secretaria());
        $this->getJson('/api/parking/electric-vehicles?q=abc123', $headers)->assertJsonPath('vehicles', []);
        $this->get($path, $headers)->assertNotFound();
    }
}
