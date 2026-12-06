<?php

namespace Tests\Feature;

use App\Domain\Imports\Services\OwnerImportAccountService;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\CommunitySetting;
use App\Models\Propietario;
use App\Models\User;
use App\Notifications\BrandedResetPassword as ResetPasswordNotification;
use App\Notifications\WelcomeUser;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthenticationRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        foreach (['super_admin', 'admin', 'propietario'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        CommunitySetting::current();
    }

    public static function panels(): array
    {
        return [['admin', 'admin'], ['owner', 'propietario']];
    }

    #[DataProvider('panels')]
    public function test_recovery_is_available_and_sends_to_account_email(string $panel, string $role): void
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $owner = Propietario::factory()->create(['user_id' => $user->id, 'email' => 'profile@example.test']);
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel($panel));

        $this->get(Filament::getRequestPasswordResetUrl())->assertOk();
        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request')
            ->assertHasNoErrors()
            ->assertNotified('Solicitud recibida')
            ->assertSet('data.email', null);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user, $panel): bool {
            $this->assertStringContainsString($panel === 'admin' ? '/admin/' : '/propietario/', $notification->url);
            $this->assertStringContainsString(urlencode($user->email), $notification->url);

            return true;
        });
        Notification::assertCount(1);
        $this->assertNotSame($owner->email, $user->email);
    }

    public function test_unknown_and_wrong_panel_requests_have_same_response(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('owner'));

        foreach (['absent@example.test', $user->email] as $email) {
            Livewire::test(RequestPasswordReset::class)
                ->fillForm(['email' => $email])
                ->call('request')
                ->assertHasNoErrors()
                ->assertNotified('Solicitud recibida')
                ->assertSet('data.email', null);
        }
        Notification::assertNothingSent();
    }

    public function test_repeated_recovery_is_throttled_without_disclosing_account_existence(): void
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        Notification::fake();
        Filament::setCurrentPanel(Filament::getPanel('owner'));

        for ($attempt = 0; $attempt < 2; $attempt++) {
            Livewire::test(RequestPasswordReset::class)
                ->fillForm(['email' => $user->email])
                ->call('request')
                ->assertHasNoErrors()
                ->assertNotified('Solicitud recibida')
                ->assertSet('data.email', null);
        }

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    }

    #[DataProvider('panels')]
    public function test_reset_clears_initial_password_flag_and_token_is_single_use(string $panel, string $role): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $user->assignRole($role);
        Filament::setCurrentPanel(Filament::getPanel($panel));
        $token = Password::broker()->createToken($user);

        Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'Personal-secure-123', 'passwordConfirmation' => 'Personal-secure-123'])
            ->call('resetPassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('Personal-secure-123', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_expired_or_invalid_token_does_not_change_password_or_flag(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $user->assignRole('propietario');
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $oldPassword = $user->password;
        $token = Password::broker()->createToken($user);
        $this->travel(61)->minutes();

        Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'Personal-secure-123', 'passwordConfirmation' => 'Personal-secure-123'])
            ->call('resetPassword');

        $this->assertSame($oldPassword, $user->fresh()->password);
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_valid_token_cannot_reset_account_through_wrong_panel(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $user->assignRole('admin');
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $oldPassword = $user->password;
        $token = Password::broker()->createToken($user);

        Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'Personal-secure-123', 'passwordConfirmation' => 'Personal-secure-123'])
            ->call('resetPassword');

        $this->assertSame($oldPassword, $user->fresh()->password);
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_new_ui_account_is_invited_after_role_and_association_are_saved(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $owner = Propietario::factory()->create();
        Notification::fake();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageUsers::class)->callAction('create', [
            'name' => 'Nueva cuenta',
            'email' => 'new@example.test',
            'password' => 'Temporary-secure-123',
            'role' => 'propietario',
            'secondary_propietario_id' => $owner->id,
        ])->assertHasNoActionErrors();

        $user = User::where('email', 'new@example.test')->firstOrFail();
        Notification::assertSentTo($user, WelcomeUser::class, function (WelcomeUser $notification) use ($user, $owner): bool {
            $this->assertTrue($user->hasRole('propietario'));
            $this->assertSame($owner->id, $user->secondary_propietario_id);
            $this->assertTrue($notification->afterCommit);

            return true;
        });
    }

    public function test_import_new_account_is_invited_but_factories_and_existing_accounts_are_not(): void
    {
        $existing = User::factory()->create();
        Notification::fake();
        User::factory()->count(3)->create();
        $existing->update(['name' => 'Actualizado']);
        Notification::assertNothingSent();

        [$user, $owner] = app(OwnerImportAccountService::class)->createAccount([
            'rut' => '12345678-5',
            'nombre' => 'Ana',
            'apellido' => 'Pérez',
            'email' => 'ana@example.test',
        ]);
        Notification::assertSentTo($user, WelcomeUser::class);
        Notification::assertCount(1);
        $this->assertSame($user->id, $owner->user_id);
    }

    public function test_welcome_is_sent_only_after_commit_and_discarded_on_rollback(): void
    {
        $user = User::factory()->create(['must_change_password' => true]);
        Event::fake([NotificationSent::class]);

        DB::beginTransaction();
        $user->sendWelcomeNotification();
        $user->assignRole('propietario');
        Event::assertNotDispatched(NotificationSent::class);
        DB::commit();
        Event::assertDispatchedTimes(NotificationSent::class, 1);

        DB::beginTransaction();
        $user->sendWelcomeNotification();
        DB::rollBack();
        Event::assertDispatchedTimes(NotificationSent::class, 1);
    }

    #[DataProvider('panels')]
    public function test_welcome_contains_temporary_set_password_link_not_plain_password(string $panel, string $role): void
    {
        $user = User::factory()->create(['must_change_password' => true, 'password' => 'Do-not-email-this']);
        $user->assignRole($role);
        $notification = new WelcomeUser;
        $mail = $notification->toMail($user);
        $this->assertStringContainsString($panel === 'admin' ? '/admin/' : '/propietario/', $mail->actionUrl);
        parse_str(parse_url($mail->actionUrl, PHP_URL_QUERY), $query);
        $this->assertSame($user->email, $query['email']);
        $this->assertTrue(Password::broker('invitations')->tokenExists($user, $query['token']));
        $this->assertStringNotContainsString('Do-not-email-this', (string) $mail->render());
        $this->assertStringContainsString('48 horas', (string) $mail->render());
    }

    public function test_admin_can_resend_only_pending_invitations_they_can_manage(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $pending = User::factory()->create(['must_change_password' => true]);
        $pending->assignRole('propietario');
        $active = User::factory()->create();
        $active->assignRole('propietario');
        Notification::fake();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ManageUsers::class)
            ->assertTableActionHidden('resendInvitation', $active)
            ->callTableAction('resendInvitation', $pending)
            ->assertHasNoActionErrors();
        Notification::assertSentTo($pending, WelcomeUser::class);
        Notification::assertNotSentTo($active, WelcomeUser::class);
    }
}
