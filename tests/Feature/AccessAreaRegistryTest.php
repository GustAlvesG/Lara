<?php

namespace Tests\Feature;

use App\Authorization\Permissions as P;
use App\Authorization\UserAccess;
use App\Models\Access\AccessArea;
use App\Services\Access\AccessAreas;
use App\Services\Access\AccessAreaWriter;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Rebrand\Concerns\RendersScreens;
use Tests\TestCase;

/**
 * Externos › Locais de Acesso (24/12/2026): cadastro de locais pela tela.
 * Código nasce do nome e não muda, o Clube é a base (sempre ativo, entrada
 * única, não inclui nada) e "inclui" não fecha ciclo. Sem RefreshDatabase:
 * só a migration dos locais no SQLite :memory:.
 */
class AccessAreaRegistryTest extends TestCase
{
    use RendersScreens;

    private AccessAreaWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();

        (require base_path('database/migrations/2026_12_24_100000_create_access_areas_tables.php'))->up();
        $this->app->forgetScopedInstances();
        $this->writer = app(AccessAreaWriter::class);
    }

    private function messageOf(callable $fn): string
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first();
        }

        $this->fail('Esperava ValidationException.');
    }

    public function test_cria_local_com_codigo_do_nome_e_entra_no_catalogo(): void
    {
        $area = $this->writer->create(['name' => '  Academia   Nova ', 'single_entry' => true, 'includes' => ['clube']]);

        $this->assertSame('academia_nova', $area->code);
        $this->assertSame('Academia Nova', $area->name);
        $this->assertSame(3, $area->sort_order);
        $this->assertTrue($area->single_entry);
        $this->assertSame(['clube'], $area->includes->pluck('code')->all());

        $this->app->forgetScopedInstances();
        $areas = app(AccessAreas::class);
        $this->assertContains('academia_nova', array_column($areas->options(), 'code'));
        $this->assertTrue($areas->grants(['academia_nova'], 'clube'));
        $this->assertFalse($areas->grants(['parque_aquatico'], 'academia_nova'));

        // Mesmo slug, outro nome: código ganha sufixo.
        $this->assertSame('academia_nova_2', $this->writer->create(['name' => 'Academia-Nova'])->code);
    }

    public function test_nome_repetido_e_recusado(): void
    {
        $this->assertSame('Já existe um local com este nome.', $this->messageOf(fn () => $this->writer->create(['name' => 'parque aquático'])));
    }

    public function test_inclusao_nao_fecha_ciclo_nem_inclui_a_si(): void
    {
        $sauna = $this->writer->create(['name' => 'Sauna', 'includes' => ['parque_aquatico']]);
        $parque = AccessArea::where('code', 'parque_aquatico')->first();

        $this->assertSame(
            'Sauna já inclui Parque Aquático: os dois não podem incluir um ao outro.',
            $this->messageOf(fn () => $this->writer->update($parque, ['name' => 'Parque Aquático', 'active' => true, 'includes' => ['clube', 'sauna']])),
        );
        $this->assertSame('Um local não pode incluir a si mesmo.', $this->messageOf(fn () => $this->writer->update($sauna, ['name' => 'Sauna', 'active' => true, 'includes' => ['sauna']])));

        // Fecho transitivo: Sauna → Parque → Clube.
        $this->app->forgetScopedInstances();
        $this->assertSame(['clube', 'parque_aquatico', 'sauna'], app(AccessAreas::class)->closure(['sauna']));
    }

    public function test_clube_so_muda_nome_e_ordem(): void
    {
        $clube = AccessArea::where('code', 'clube')->first();

        $this->writer->update($clube, ['name' => 'Clube (portaria principal)', 'sort_order' => 0, 'active' => false, 'single_entry' => false, 'includes' => ['parque_aquatico']]);
        $clube->refresh();

        $this->assertSame('Clube (portaria principal)', $clube->name);
        $this->assertSame('clube', $clube->code);
        $this->assertTrue($clube->active);
        $this->assertTrue($clube->single_entry);
        $this->assertSame([], $clube->includes()->pluck('code')->all());
    }

    public function test_desativado_some_das_opcoes_e_da_consulta(): void
    {
        $parque = AccessArea::where('code', 'parque_aquatico')->first();
        $this->writer->update($parque, ['name' => 'Parque Aquático', 'active' => false, 'includes' => ['clube']]);
        $this->app->forgetScopedInstances();

        $this->assertSame(['clube'], array_column(app(AccessAreas::class)->options(), 'code'));
        $this->assertNull(app(AccessAreas::class)->resolve('parque_aquatico'));
    }

    public function test_telas_de_lista_e_formulario(): void
    {
        $user = $this->usuario(new UserAccess([P::EXTERNOS_LOCAIS]));

        $html = $this->tela($user, 'company.access-areas.index', [], 'companies.access-areas.index', [
            'areas' => AccessArea::with('includes')->ordered()->get(),
            'grants' => collect(),
            'includesLabel' => fn (AccessArea $a) => $a->code === 'parque_aquatico' ? 'Clube' : '',
        ]);
        $this->assertStringContainsString('Parque Aquático', $html);
        $this->assertStringContainsString('Entra e sai', $html);
        $this->assertStringContainsString(route('company.access-areas.create'), $html);

        $parque = AccessArea::where('code', 'parque_aquatico')->first();
        $form = $this->tela($user, 'company.access-areas.edit', [$parque], 'companies.access-areas.form', [
            'area' => $parque,
            'others' => AccessArea::whereKeyNot($parque->id)->ordered()->get(),
            'selected' => ['clube'],
        ]);
        $this->assertStringContainsString('name="includes[]" value="clube"', $form);
        $this->assertStringContainsString('name="active"', $form);

        $clube = AccessArea::where('code', 'clube')->first();
        $form = $this->tela($user, 'company.access-areas.edit', [$clube], 'companies.access-areas.form', [
            'area' => $clube, 'others' => collect(), 'selected' => [],
        ]);
        $this->assertStringContainsString('O Clube é a base de todos os locais', $form);
        $this->assertStringNotContainsString('name="single_entry"', $form);
    }
}
