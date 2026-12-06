<?php

namespace Tests\Feature;

use App\Filament\Auth\ResetPassword;
use App\Models\CommunitySetting;
use App\Models\User;
use App\Notifications\WelcomeUser;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InvitationExpiryTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'propietario'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        CommunitySetting::current();
    }

    public static function panels(): array
    {
        return [['admin', 'admin'], ['owner', 'propietario']];
    }

    public static function invitationAges(): array
    {
        return [
            'admin after recovery expiry' => ['admin', 'admin', 61, true],
            'owner after recovery expiry' => ['owner', 'propietario', 61, true],
            'admin before 48 hours' => ['admin', 'admin', 2879, true],
            'owner before 48 hours' => ['owner', 'propietario', 2879, true],
            'admin after 48 hours' => ['admin', 'admin', 2881, false],
            'owner after 48 hours' => ['owner', 'propietario', 2881, false],
        ];
    }

    #[DataProvider('invitationAges')]
    public function test_invitation_expiry_is_48_hours(string $panel, string $role, int $minutes, bool $valid): void
    {
        $user = $this->pendingUser($panel, $role);
        $oldPassword = $user->password;
        $token = Password::broker('invitations')->createToken($user);
        $originalBroker = Filament::getAuthPasswordBroker();
        $this->travel($minutes)->minutes();

        $this->submitReset($user, $token, invitation: true);

        $this->assertSame($originalBroker, Filament::getAuthPasswordBroker());
        $this->assertSame(! $valid, $user->fresh()->must_change_password);
        if ($valid) {
            $this->assertTrue(Hash::check('Personal-secure-123', $user->fresh()->password));
            $this->assertFalse(Password::broker('invitations')->tokenExists($user, $token));
            $this->assertNotNull($user->fresh()->remember_token);
        } else {
            $this->assertSame($oldPassword, $user->fresh()->password);
        }
    }

    #[DataProvider('panels')]
    public function test_recovery_still_expires_after_60_minutes_even_with_invitation_marker(string $panel, string $role): void
    {
        $user = $this->pendingUser($panel, $role);
        $oldPassword = $user->password;
        $token = Password::broker('users')->createToken($user);
        $this->assertSame(60, config('auth.passwords.users.expire'));
        $this->travel(61)->minutes();

        $this->submitReset($user, $token, invitation: false);
        $this->submitReset($user, $token, invitation: true);

        $this->assertSame($oldPassword, $user->fresh()->password);
        $this->assertTrue($user->fresh()->must_change_password);
    }

    #[DataProvider('panels')]
    public function test_recovery_success_invalidates_both_brokers(string $panel, string $role): void
    {
        $user = $this->pendingUser($panel, $role);
        $invitationToken = Password::broker('invitations')->createToken($user);
        $recoveryToken = Password::broker('users')->createToken($user);
        $this->travel(59)->minutes();

        $this->submitReset($user, $recoveryToken, invitation: false);

        $this->assertTrue(Hash::check('Personal-secure-123', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertFalse(Password::broker('users')->tokenExists($user, $recoveryToken));
        $this->assertFalse(Password::broker('invitations')->tokenExists($user, $invitationToken));
    }

    #[DataProvider('panels')]
    public function test_invitation_success_invalidates_both_brokers_and_is_single_use(string $panel, string $role): void
    {
        $user = $this->pendingUser($panel, $role);
        $recoveryToken = Password::broker('users')->createToken($user);
        $invitationToken = Password::broker('invitations')->createToken($user);
        $this->assertTrue(Password::broker('users')->tokenExists($user, $recoveryToken));

        $this->submitReset($user, $invitationToken, invitation: true);

        $this->assertTrue(Hash::check('Personal-secure-123', $user->fresh()->password));
        $this->assertFalse(Password::broker('users')->tokenExists($user, $recoveryToken));
        $this->assertFalse(Password::broker('invitations')->tokenExists($user, $invitationToken));
        $passwordAfterReset = $user->fresh()->password;

        $this->submitReset($user, $invitationToken, invitation: true, activeAccount: true);

        $this->assertSame($passwordAfterReset, $user->fresh()->password);
    }

    #[DataProvider('panels')]
    public function test_resending_welcome_replaces_only_the_previous_invitation(string $panel, string $role): void
    {
        $user = $this->pendingUser($panel, $role);
        $recoveryToken = Password::broker('users')->createToken($user);
        $firstMail = (new WelcomeUser)->toMail($user);
        parse_str(parse_url($firstMail->actionUrl, PHP_URL_QUERY), $firstQuery);
        $this->travel(2)->minutes();
        $secondMail = (new WelcomeUser)->toMail($user);
        parse_str(parse_url($secondMail->actionUrl, PHP_URL_QUERY), $secondQuery);

        $this->assertSame($user->email, $secondQuery['email']);
        $this->assertSame('1', (string) $secondQuery['invitation']);
        $this->assertFalse(Password::broker('invitations')->tokenExists($user, $firstQuery['token']));
        $this->assertTrue(Password::broker('invitations')->tokenExists($user, $secondQuery['token']));
        $this->assertTrue(Password::broker('users')->tokenExists($user, $recoveryToken));
        $this->get($secondMail->actionUrl)->assertOk();

        $this->submitReset($user, $secondQuery['token'], invitation: true);

        $this->assertTrue(Hash::check('Personal-secure-123', $user->fresh()->password));
    }

    #[DataProvider('panels')]
    public function test_active_accounts_cannot_use_invitations_but_can_use_recovery(string $panel, string $role): void
    {
        $user = $this->pendingUser($panel, $role);
        $token = Password::broker('invitations')->createToken($user);
        $user->update(['must_change_password' => false]);
        $oldPassword = $user->password;

        $this->submitReset($user, $token, invitation: true, activeAccount: true);

        $this->assertSame($oldPassword, $user->fresh()->password);
        $recoveryToken = Password::broker('users')->createToken($user);

        $this->submitReset($user, $recoveryToken, invitation: false);

        $this->assertTrue(Hash::check('Personal-secure-123', $user->fresh()->password));
        $this->assertFalse(Password::broker('invitations')->tokenExists($user, $token));
    }

    #[DataProvider('panels')]
    public function test_invitation_cannot_be_used_without_marker_or_on_wrong_panel(string $panel, string $role): void
    {
        $user = $this->pendingUser($panel, $role);
        $oldPassword = $user->password;
        $token = Password::broker('invitations')->createToken($user);

        $this->submitReset($user, $token, invitation: false);
        Filament::setCurrentPanel(Filament::getPanel($panel === 'admin' ? 'owner' : 'admin'));
        $this->submitReset($user, $token, invitation: true);

        $this->assertSame($oldPassword, $user->fresh()->password);
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertNull(Filament::getAuthPasswordBroker());
    }

    #[DataProvider('panels')]
    public function test_panel_broker_is_restored_when_validation_throws(string $panel, string $role): void
    {
        $user = $this->pendingUser($panel, $role);
        $token = Password::broker('invitations')->createToken($user);

        Livewire::withQueryParams(['invitation' => 1])
            ->test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'Personal-secure-123', 'passwordConfirmation' => 'different'])
            ->call('resetPassword')
            ->assertHasFormErrors(['password' => 'same']);

        $this->assertNull(Filament::getAuthPasswordBroker());
        $this->assertTrue(Password::broker('invitations')->tokenExists($user, $token));
    }

    private function pendingUser(string $panel, string $role): User
    {
        $user = User::factory()->create(['must_change_password' => true]);
        $user->assignRole($role);
        Filament::setCurrentPanel(Filament::getPanel($panel));

        return $user;
    }

    private function submitReset(User $user, string $token, bool $invitation, bool $activeAccount = false): void
    {
        $component = Livewire::withQueryParams(['invitation' => $invitation ? 1 : 0])
            ->test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'Personal-secure-123', 'passwordConfirmation' => 'Personal-secure-123'])
            ->call('resetPassword');

        if ($activeAccount) {
            $component->assertHasErrors(['email']);
        } else {
            $component->assertHasNoErrors();
        }

        $this->assertNull(Filament::getAuthPasswordBroker());
    }
}
