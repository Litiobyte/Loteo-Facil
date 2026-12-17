<?php

namespace Tests\Feature\Owner;

use App\Filament\Owner\Pages\Dashboard;
use App\Filament\Owner\Pages\EstadoDeCuenta;
use App\Filament\Owner\Resources\Cobros\MisCobrosResource;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PanelNavigationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('ownerPages')]
    public function test_owner_pages_do_not_render_manual_breadcrumbs(string $page, string $title, string $breadcrumb): void
    {
        Role::findOrCreate('propietario', 'web');
        $user = User::factory()->create();
        $user->assignRole('propietario');
        Propietario::factory()->create(['user_id' => $user->id]);
        Filament::setCurrentPanel(Filament::getPanel('owner'));

        $this->actingAs($user)->get($page::getUrl())
            ->assertOk()
            ->assertSee($title)
            ->assertDontSee($breadcrumb)
            ->assertDontSee('fi-breadcrumbs', escape: false);
    }

    public static function ownerPages(): array
    {
        return [
            'mi comunidad' => [Dashboard::class, 'Mi comunidad', 'Inicio / Mi comunidad'],
            'estado de cuenta' => [EstadoDeCuenta::class, 'Mi estado de cuenta', 'Mi comunidad / Finanzas / Estado de cuenta'],
            'mis cobros' => [MisCobrosResource::class, 'Mis cobros', 'Mi comunidad › Finanzas › Mis cobros'],
            'mis pagos' => [MyCollectionsResource::class, 'Mis pagos', 'Mi comunidad / Finanzas / Mis pagos'],
        ];
    }

    public function test_breadcrumbs_are_disabled_for_the_owner_panel(): void
    {
        $this->assertFalse(Filament::getPanel('owner')->hasBreadcrumbs());
    }

    public function test_breadcrumbs_remain_enabled_for_the_admin_panel(): void
    {
        $this->assertTrue(Filament::getPanel('admin')->hasBreadcrumbs());
    }
}
