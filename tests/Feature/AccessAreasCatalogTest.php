<?php

namespace Tests\Feature;

use App\Models\Access\AccessArea;
use App\Models\Concerns\GrantsAccessAreas;
use App\Services\Access\AccessAreas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Catálogo de locais de acesso (24/12/2026): a migration cria Clube e
 * Parque Aquático, o Parque inclui o Clube, e a liberação sem local vale só
 * no Clube. Sem RefreshDatabase: só esta migration no SQLite :memory:.
 */
class AccessAreasCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (require base_path('database/migrations/2026_12_24_100000_create_access_areas_tables.php'))->up();

        Schema::create('access_area_test_grants', function ($table) {
            $table->id();
            $table->timestamps();
        });

        $this->app->forgetScopedInstances();
    }

    public function test_migration_cria_os_dois_locais_e_e_idempotente(): void
    {
        (require base_path('database/migrations/2026_12_24_100000_create_access_areas_tables.php'))->up();

        $this->assertSame(['clube', 'parque_aquatico'], AccessArea::ordered()->pluck('code')->all());
        $this->assertTrue(AccessArea::where('code', 'clube')->value('single_entry'));
        $this->assertFalse(AccessArea::where('code', 'parque_aquatico')->value('single_entry'));
        $this->assertSame(['clube'], AccessArea::where('code', 'parque_aquatico')->first()->includes->pluck('code')->all());
    }

    public function test_fecho_e_local_da_consulta(): void
    {
        $areas = app(AccessAreas::class);

        $this->assertSame(['clube', 'parque_aquatico'], $areas->closure(['parque_aquatico']));
        $this->assertSame(['clube'], $areas->closure([]));
        $this->assertSame(['clube'], $areas->closure(['nao_existe']));
        $this->assertTrue($areas->grants(['parque_aquatico'], 'clube'));
        $this->assertFalse($areas->grants(['clube'], 'parque_aquatico'));
        $this->assertSame('clube', $areas->resolve(null)->code);
        $this->assertSame('parque_aquatico', $areas->resolve('parque_aquatico')->code);
        $this->assertNull($areas->resolve('nao_existe'));
        $this->assertSame('Clube + Parque Aquático', $areas->label(['parque_aquatico']));
    }

    public function test_local_inativo_nao_e_aceito_na_consulta(): void
    {
        AccessArea::where('code', 'parque_aquatico')->update(['active' => false]);
        $this->app->forgetScopedInstances();

        $this->assertNull(app(AccessAreas::class)->resolve('parque_aquatico'));
    }

    public function test_liberacao_sem_local_vale_so_no_clube_e_parque_grava_os_dois(): void
    {
        $grant = AccessAreaTestGrant::create();

        $this->assertSame(['clube'], $grant->grantedAccessAreaCodes());

        $grant->syncAccessAreas(['parque_aquatico']);
        $this->assertSame(['clube', 'parque_aquatico'], $grant->grantedAccessAreaCodes());
        $this->assertSame(2, $grant->accessAreas()->count());

        $grant->syncAccessAreas(['clube']);
        $this->assertSame(['clube'], $grant->grantedAccessAreaCodes());
    }

    public function test_sem_a_tabela_tudo_vale_como_clube(): void
    {
        Schema::drop('access_area_grants');
        Schema::drop('access_area_includes');
        Schema::drop('access_areas');
        $this->app->forgetScopedInstances();

        $areas = app(AccessAreas::class);

        $this->assertFalse($areas->available());
        $this->assertSame(['clube'], $areas->closure(['parque_aquatico']));
        $this->assertSame(['clube'], AccessAreaTestGrant::create()->grantedAccessAreaCodes());
    }
}

class AccessAreaTestGrant extends Model
{
    use GrantsAccessAreas;

    protected $table = 'access_area_test_grants';
}
