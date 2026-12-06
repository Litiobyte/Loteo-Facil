<?php

namespace Tests\Feature;

use App\Domain\Maps\Services\MapPersistenceService;
use App\Domain\Users\Services\UserRoleAssignmentService;
use App\Models\ExpenseCategory;
use App\Models\Lote;
use App\Models\Propietario;
use App\Models\User;
use Database\Seeders\CleanInstallSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InitialDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_clean_install_creates_roles_and_allows_assigning_admin_without_demo_data(): void
    {
        $this->seed(CleanInstallSeeder::class);
        $this->seed(CleanInstallSeeder::class);

        foreach (['super_admin', 'admin', 'propietario'] as $role) {
            $this->assertDatabaseHas('roles', ['name' => $role, 'guard_name' => 'web']);
        }

        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('lotes', 0);
        $this->assertDatabaseCount('propietarios', 0);
        $this->assertDatabaseCount('expenses', 0);

        $actor = User::query()->where('email', 'superadmin@loteofacil.cl')->sole();
        $target = User::factory()->create();

        app(UserRoleAssignmentService::class)->assignRole($actor, $target, 'admin');

        $this->assertTrue($target->fresh()->hasRole('admin', 'web'));
    }

    public function test_seeders_generate_lote_prefix_60_lotes_and_45_propietarios(): void
    {
        $this->seed(DatabaseSeeder::class);

        $lotes = Lote::query()->orderBy('id')->get();

        $this->assertCount(60, $lotes);
        $this->assertSame('LOTE 0', $lotes->first()->codigo);
        $this->assertSame('LOTE 59', $lotes->last()->codigo);
        $propietariosConRol = Propietario::query()
            ->whereHas('user.roles', fn ($query) => $query->where('name', 'propietario'))
            ->count();

        // 45 del seeder + 1 propietario demo de DatabaseSeeder (propietario@loteofacil.cl)
        $this->assertSame(46, $propietariosConRol);
        $this->assertDatabaseCount('expenses', 12);
        $this->assertDatabaseHas('expenses', [
            'title' => 'Honorarios contables mayo',
            'expense_category_id' => ExpenseCategory::query()->where('name', 'Contabilidad')->sole()->id,
        ]);

        app(MapPersistenceService::class)->ensureDefaultLayers(1);

        $this->assertDatabaseHas('map_layers', ['etapa_id' => 1, 'slug' => 'rio', 'is_public' => true]);
    }
}
