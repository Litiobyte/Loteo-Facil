<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\PanelRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserBlockingAndDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super_admin', 'admin', 'propietario'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_only_super_admin_can_delete_users(): void
    {
        $superAdmin = $this->userWithRole('super_admin');
        $admin = $this->userWithRole('admin');
        $propietario = $this->userWithRole('propietario');

        $this->assertTrue($superAdmin->can('delete', $propietario));
        $this->assertTrue($superAdmin->can('delete', $admin));
        $this->assertTrue($superAdmin->can('deleteAny', User::class));
        $this->assertFalse($admin->can('delete', $propietario));
        $this->assertFalse($admin->can('deleteAny', User::class));
        $this->assertFalse($propietario->can('delete', $admin));
    }

    public function test_no_user_can_delete_itself(): void
    {
        $superAdmin = $this->userWithRole('super_admin');

        $this->assertFalse($superAdmin->can('delete', $superAdmin));
    }

    public function test_admin_and_super_admin_can_block_but_only_appropriate_targets(): void
    {
        $superAdmin = $this->userWithRole('super_admin');
        $superAdminB = $this->userWithRole('super_admin');
        $admin = $this->userWithRole('admin');
        $adminB = $this->userWithRole('admin');
        $propietario = $this->userWithRole('propietario');

        // super_admin puede bloquear a admin y propietario, pero no a otro super_admin ni a si mismo.
        $this->assertTrue($superAdmin->can('block', $admin));
        $this->assertTrue($superAdmin->can('block', $propietario));
        $this->assertFalse($superAdmin->can('block', $superAdminB));
        $this->assertFalse($superAdmin->can('block', $superAdmin));

        // admin solo puede bloquear propietarios.
        $this->assertTrue($admin->can('block', $propietario));
        $this->assertFalse($admin->can('block', $adminB));
        $this->assertFalse($admin->can('block', $superAdmin));

        // propietario no puede bloquear a nadie.
        $this->assertFalse($propietario->can('block', $adminB));
    }

    public function test_blocked_user_cannot_access_any_panel(): void
    {
        $adminPanel = app(PanelRegistry::class)->get('admin');
        $ownerPanel = app(PanelRegistry::class)->get('owner');

        $blockedAdmin = $this->userWithRole('admin');
        $blockedAdmin->forceFill(['blocked_at' => now()])->save();

        $blockedPropietario = $this->userWithRole('propietario');
        $blockedPropietario->forceFill(['blocked_at' => now()])->save();

        $this->assertFalse($blockedAdmin->canAccessPanel($adminPanel));
        $this->assertFalse($blockedPropietario->canAccessPanel($ownerPanel));
    }

    public function test_blocked_user_with_active_session_is_logged_out(): void
    {
        $propietario = $this->userWithRole('propietario');

        $this->actingAs($propietario)
            ->get('/propietario')
            ->assertOk();

        $propietario->forceFill(['blocked_at' => now()])->save();

        $this->actingAs($propietario)
            ->get('/propietario')
            ->assertRedirect();

        $this->assertGuest();
    }

    public function test_block_action_toggles_blocked_at(): void
    {
        $propietario = $this->userWithRole('propietario');

        $this->assertFalse($propietario->isBlocked());

        $propietario->forceFill(['blocked_at' => now()])->save();

        $this->assertTrue($propietario->isBlocked());
        $this->assertFalse($propietario->canAccessPanel(app(PanelRegistry::class)->get('owner')));

        $propietario->forceFill(['blocked_at' => null])->save();

        $this->assertFalse($propietario->isBlocked());
        $this->assertTrue($propietario->canAccessPanel(app(PanelRegistry::class)->get('owner')));
    }

    public function test_admin_resource_query_hides_nothing_for_super_admin_but_scopes_admin(): void
    {
        $superAdmin = $this->userWithRole('super_admin');
        $admin = $this->userWithRole('admin');
        $propietario = $this->userWithRole('propietario');

        $this->actingAs($superAdmin);
        $ids = UserResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($admin->id, $ids);
        $this->assertContains($propietario->id, $ids);

        $this->actingAs($admin);
        $ids = UserResource::getEloquentQuery()->pluck('id')->all();
        $this->assertNotContains($admin->id, $ids);
        $this->assertContains($propietario->id, $ids);
    }
}
