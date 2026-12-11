<?php

namespace Tests\Feature\Owner;

use App\Filament\Owner\Resources\Users\Pages\ManageUsers;
use App\Filament\Owner\Resources\Users\UserResource;
use App\Models\Comuna;
use App\Models\Propietario;
use App\Models\Region;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_table_uses_a_spanish_email_label(): void
    {
        $table = UserResource::table(Table::make($this->createMock(HasTable::class)));

        $this->assertSame('Correo electrónico', $table->getColumn('email')->getLabel());
    }

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('propietario', 'web');
        Filament::setCurrentPanel(Filament::getPanel('owner'));
    }

    public function test_profile_renders_real_data_and_missing_field_shortcuts(): void
    {
        [$user, $owner] = $this->createOwner();
        $owner->update(['telefono' => null, 'direccion' => null, 'region_id' => null, 'comuna_id' => null]);
        Propietario::factory()->create(['nombre' => 'Propietario secreto ajeno']);
        $this->actingAs($user)->get(UserResource::getUrl())
            ->assertOk()->assertSee('Datos del propietario')->assertSee('Usuarios asociados')
            ->assertSee('Datos personales')->assertSee('Información de contacto')
            ->assertSee($owner->nombre)->assertDontSee('Propietario secreto ajeno');

        Livewire::test(ManageUsers::class)
            ->assertViewHas('percentage', 60)
            ->assertViewHas('completed', 6)
            ->assertViewHas('missing', fn (array $missing): bool => array_keys($missing) === ['telefono', 'direccion', 'region_id', 'comuna_id'])
            ->assertSee('href="#profile-telefono"', false)
            ->assertSee('class="op-field op-missing" wire:key="profile-telefono"', false)
            ->assertSee('class="op-field op-missing" wire:key="profile-region_id"', false)
            ->assertSee('<span class="op-todo-icon" aria-hidden="true">!</span>', false)
            ->assertSee('Completar tu información facilita la comunicación')
            ->set('data.telefono', '+56912345678')
            ->assertViewHas('percentage', 70)
            ->assertDontSee('class="op-field op-missing" wire:key="profile-telefono"', false)
            ->assertDontSee('href="#profile-telefono"', false)
            ->assertSee('¡Ya casi terminas!');
    }

    public function test_complete_profile_is_calculated_from_all_ten_real_fields(): void
    {
        [$user, $owner] = $this->createOwner();
        $region = Region::query()->create(['nombre' => 'Región de prueba']);
        $commune = Comuna::query()->create(['nombre' => 'Comuna de prueba', 'region_id' => $region->id]);
        $owner->update(['region_id' => $region->id, 'comuna_id' => $commune->id]);
        $this->actingAs($user);

        Livewire::test(ManageUsers::class)->assertViewHas('percentage', 100)
            ->assertViewHas('missing', [])->assertSee('Tu perfil está completo')
            ->assertSee('¡No tienes datos pendientes!')
            ->assertDontSee('<span class="op-todo-icon"', false)
            ->assertDontSee('class="op-field op-missing"', false);
    }

    public function test_save_persists_only_own_contact_and_personal_data(): void
    {
        [$user, $owner] = $this->createOwner();
        $other = Propietario::factory()->create();
        $before = $other->fresh()->getAttributes();
        $this->actingAs($user);

        Livewire::test(ManageUsers::class)
            ->set('data.nombre', 'Nombre actualizado')
            ->set('data.apellido', 'Apellido actualizado')
            ->set('data.email', 'contacto@example.cl')
            ->set('data.telefono', '+123456789012345')
            ->set('data.rut', '12.345.678-5')
            ->set('data.user_id', $other->user_id)
            ->set('data.id', $other->id)
            ->call('saveProfile')->assertHasNoErrors()->assertSet('saved', true)
            ->assertSee('Tus cambios se guardaron correctamente.');

        $this->assertDatabaseHas('propietarios', [
            'id' => $owner->id, 'user_id' => $user->id, 'nombre' => 'Nombre actualizado',
            'apellido' => 'Apellido actualizado', 'email' => 'contacto@example.cl',
            'telefono' => '+123456789012345', 'rut' => '12345678-5',
        ]);
        $this->assertSame($before, $other->fresh()->getAttributes());
        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertSame($user->name, $user->fresh()->name);
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_fields_are_rejected_without_persisting(string $field, mixed $value): void
    {
        [$user, $owner] = $this->createOwner();
        $before = $owner->fresh()->getAttributes();
        $this->actingAs($user);
        Livewire::test(ManageUsers::class)->set("data.{$field}", $value)
            ->call('saveProfile')->assertHasErrors(["data.{$field}"]);
        $this->assertSame($before, $owner->fresh()->getAttributes());
    }

    public static function invalidFields(): array
    {
        return [
            'blank name' => ['nombre', '   '],
            'bad email' => ['email', 'not-an-email'],
            'bad rut' => ['rut', '12345678-9'],
            'malformed rut' => ['rut', ['invalid']],
            'long phone' => ['telefono', str_repeat('1', 16)],
            'long international phone' => ['telefono', '+'.str_repeat('1', 16)],
            'phone letters' => ['telefono', '123abc'],
            'unknown region' => ['region_id', 999999],
        ];
    }

    public function test_duplicate_identifiers_and_commune_from_another_region_are_rejected(): void
    {
        [$user] = $this->createOwner();
        $other = Propietario::factory()->create(['rut' => '11111111-1']);
        $region = Region::query()->create(['nombre' => 'Primera']);
        $otherRegion = Region::query()->create(['nombre' => 'Segunda']);
        $commune = Comuna::query()->create(['nombre' => 'Ajena', 'region_id' => $otherRegion->id]);
        $this->actingAs($user);

        Livewire::test(ManageUsers::class)->set('data.email', $other->email)
            ->set('data.rut', '11.111.111-1')
            ->set('data.region_id', $region->id)->set('data.comuna_id', $commune->id)
            ->call('saveProfile')->assertHasErrors(['data.email', 'data.rut', 'data.comuna_id']);
    }

    public function test_region_change_resets_commune_and_optional_fields_can_be_cleared(): void
    {
        [$user, $owner] = $this->createOwner();
        $region = Region::query()->create(['nombre' => 'Nueva región']);
        $this->actingAs($user);
        Livewire::test(ManageUsers::class)
            ->set('data.region_id', $region->id)->assertSet('data.comuna_id', null)
            ->set('data.telefono', '')->set('data.profesion', '')
            ->call('saveProfile')->assertHasNoErrors();
        $this->assertNull($owner->fresh()->telefono);
        $this->assertNull($owner->fresh()->profesion);
    }

    public function test_profile_permission_does_not_grant_general_owner_or_user_editing(): void
    {
        [$user, $owner] = $this->createOwner();
        $other = Propietario::factory()->create();
        $this->assertTrue(Gate::forUser($user)->allows('updateProfile', $owner));
        $this->assertFalse(Gate::forUser($user)->allows('updateProfile', $other));
        $this->assertFalse(Gate::forUser($user)->allows('update', $owner));
        $this->assertFalse(Gate::forUser($user)->allows('update', $user));
    }

    public function test_missing_owner_has_clear_empty_state_and_cannot_create_records(): void
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $this->actingAs($user);
        Livewire::test(ManageUsers::class)->assertSee('No tienes un propietario asociado')
            ->assertDontSee('Guardar cambios')->call('saveProfile')->assertForbidden();
        $this->assertDatabaseCount('propietarios', 0);
    }

    public function test_guests_and_other_roles_cannot_access_profile(): void
    {
        $this->get(UserResource::getUrl())->assertRedirect();
        $this->actingAs(User::factory()->create())->get(UserResource::getUrl())->assertForbidden();
        Livewire::test(ManageUsers::class)->assertForbidden();
    }

    public function test_incomplete_profile_shows_warning_badge_in_navigation(): void
    {
        [$user, $owner] = $this->createOwner();
        $this->actingAs($user);

        $this->assertFalse($owner->isProfileComplete());
        $this->assertSame('!', UserResource::getNavigationBadge());
        $this->assertSame('warning', UserResource::getNavigationBadgeColor());
        $this->assertSame('Completa tu información', UserResource::getNavigationBadgeTooltip());

        $view = view('filament.owner.profile-alert-badge')->render();
        $this->assertStringContainsString("badge.textContent = '!'", $view);
        $this->assertStringNotContainsString('badge.remove();', $view);
    }

    public function test_complete_profile_hides_navigation_and_avatar_badges(): void
    {
        [$user, $owner] = $this->createOwner();
        $region = Region::query()->create(['nombre' => 'Región de prueba']);
        $commune = Comuna::query()->create(['nombre' => 'Comuna de prueba', 'region_id' => $region->id]);
        $owner->update(['telefono' => '+56912345678', 'direccion' => 'Calle Falsa 123', 'region_id' => $region->id, 'comuna_id' => $commune->id]);
        $this->actingAs($user);

        $this->assertTrue($owner->isProfileComplete());
        $this->assertNull(UserResource::getNavigationBadge());
        $this->assertNull(UserResource::getNavigationBadgeTooltip());

        $view = view('filament.owner.profile-alert-badge')->render();
        $this->assertStringContainsString('badge.remove();', $view);
        $this->assertStringNotContainsString("badge.textContent = '!'", $view);
    }

    public function test_missing_owner_relation_never_shows_profile_badges(): void
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $this->actingAs($user);

        $this->assertNull(UserResource::getNavigationBadge());

        $view = view('filament.owner.profile-alert-badge')->render();
        $this->assertStringContainsString('badge.remove();', $view);
    }

    public function test_associated_users_tab_lists_only_the_current_owners_accounts(): void
    {
        [$user, $owner] = $this->createOwner();
        $secondary = $this->createSecondary($owner);
        $other = User::factory()->create(['email' => 'ajeno@example.cl']);
        $this->actingAs($secondary);

        Livewire::test(ManageUsers::class)
            ->set('activeTab', 'users')
            ->assertSee($user->email)
            ->assertSee($secondary->email)
            ->assertSee('Cuenta principal')
            ->assertSee('Cuenta secundaria')
            ->assertSee('Cambiar contraseña')
            ->assertDontSee($other->email)
            ->set('activeTab', 'owner')
            ->assertSee('Datos personales');
    }

    #[DataProvider('associatedPasswordAccounts')]
    public function test_any_associated_account_can_change_any_associated_password(bool $secondaryActor, bool $secondaryTarget): void
    {
        [$primary, $owner] = $this->createOwner();
        $secondary = $this->createSecondary($owner);
        $actor = $secondaryActor ? $secondary : $primary;
        $target = $secondaryTarget ? $secondary : $primary;
        $other = User::factory()->create();
        $otherPassword = $other->password;
        $originalEmail = $target->email;
        $originalToken = $target->remember_token;
        $actor->update(['password' => 'current-password']);
        $this->actingAs($actor);

        Livewire::test(ManageUsers::class)
            ->callAction('changePassword', [
                'current_password' => 'current-password',
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ], ['user' => $target->id])
            ->assertHasNoActionErrors()
            ->assertNotified('Contraseña actualizada');

        $target->refresh();
        $this->assertTrue(Hash::check('new-secure-password', $target->password));
        $this->assertSame($originalEmail, $target->email);
        $this->assertNotSame($originalToken, $target->remember_token);
        $this->assertSame(! $actor->is($target), $target->must_change_password);
        $this->assertSame($otherPassword, $other->fresh()->password);
    }

    public static function associatedPasswordAccounts(): array
    {
        return [
            'primary changes own' => [false, false],
            'primary changes secondary' => [false, true],
            'secondary changes primary' => [true, false],
            'secondary changes own' => [true, true],
        ];
    }

    #[DataProvider('invalidPasswords')]
    public function test_password_change_validates_actor_password_strength_and_confirmation(array $data, string $error): void
    {
        [$user, $owner] = $this->createOwner();
        $secondary = $this->createSecondary($owner);
        $before = $secondary->password;
        $user->update(['password' => 'current-password']);
        $this->actingAs($user);

        Livewire::test(ManageUsers::class)
            ->callAction('changePassword', array_replace([
                'current_password' => 'current-password',
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ], $data), ['user' => $secondary->id])
            ->assertHasActionErrors([$error]);

        $this->assertSame($before, $secondary->fresh()->password);
    }

    public static function invalidPasswords(): array
    {
        return [
            'wrong actor password' => [['current_password' => 'incorrect'], 'current_password'],
            'missing actor password' => [['current_password' => ''], 'current_password'],
            'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'mismatch' => [['password_confirmation' => 'different'], 'password'],
            'empty confirmation' => [['password_confirmation' => ''], 'password_confirmation'],
        ];
    }

    public function test_password_action_blocks_unrelated_privileged_and_unlinked_accounts(): void
    {
        [$user, $owner] = $this->createOwner();
        $otherOwner = Propietario::factory()->create();
        $otherOwner->user->assignRole('propietario');
        $privileged = $this->createSecondary($owner);
        Role::findOrCreate('admin', 'web');
        $privileged->assignRole('admin');
        $unlinked = User::factory()->create();
        $unlinked->assignRole('propietario');
        $this->actingAs($user);

        foreach ([$otherOwner->user, $privileged, $unlinked] as $target) {
            $before = $target->password;
            $this->assertFalse(Gate::allows('changeAssociatedPassword', $target));
            Livewire::test(ManageUsers::class)
                ->assertActionHidden('changePassword', ['user' => $target->id])
                ->call('mountAction', 'changePassword', ['user' => $target->id])
                ->assertActionNotMounted('changePassword');
            $this->assertSame($before, $target->fresh()->password);
        }
    }

    public function test_password_change_rechecks_association_after_opening_modal(): void
    {
        [$user, $owner] = $this->createOwner();
        $secondary = $this->createSecondary($owner);
        $before = $secondary->password;
        $user->update(['password' => 'current-password']);
        $this->actingAs($user);

        $page = Livewire::test(ManageUsers::class)
            ->mountAction('changePassword', ['user' => $secondary->id])
            ->fillForm([
                'current_password' => 'current-password',
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ]);

        $secondary->forceFill(['secondary_propietario_id' => null])->save();
        $page->callMountedAction();

        $this->assertSame($before, $secondary->fresh()->password);
    }

    public function test_account_without_owner_cannot_mount_password_action(): void
    {
        [$primary] = $this->createOwner();
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $this->actingAs($user);

        Livewire::test(ManageUsers::class)
            ->assertActionHidden('changePassword', ['user' => $primary->id])
            ->call('mountAction', 'changePassword', ['user' => $primary->id])
            ->assertActionNotMounted('changePassword');
    }

    private function createSecondary(Propietario $owner): User
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $user->forceFill(['secondary_propietario_id' => $owner->id])->save();

        return $user;
    }

    /** @return array{User, Propietario} */
    private function createOwner(): array
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');

        return [$user, Propietario::factory()->create(['user_id' => $user->id, 'rut' => '12345678-5'])];
    }
}
