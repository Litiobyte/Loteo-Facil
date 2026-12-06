<?php

namespace App\Filament\Auth;

use App\Models\User;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;
use Filament\Facades\Filament;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use SensitiveParameter;

class ResetPassword extends BaseResetPassword
{
    #[Locked]
    public bool $invitation = false;

    #[Unexposed]
    public function mount(?string $email = null, #[SensitiveParameter] ?string $token = null): void
    {
        $this->invitation = request()->boolean('invitation');

        parent::mount($email, $token);
    }

    #[Exposed]
    public function resetPassword(): ?PasswordResetResponse
    {
        if (! $this->invitation) {
            return parent::resetPassword();
        }

        $panel = Filament::getCurrentOrDefaultPanel();
        $originalBroker = $panel->getAuthPasswordBroker();

        try {
            $panel->authPasswordBroker('invitations');

            return parent::resetPassword();
        } finally {
            $panel->authPasswordBroker($originalBroker);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $credentials = parent::getCredentialsFromFormData($data);

        if ($this->invitation) {
            $user = Password::broker('invitations')->getUser($credentials);

            if ($user instanceof User && ! $user->must_change_password) {
                throw ValidationException::withMessages([
                    'email' => __(Password::INVALID_TOKEN),
                ]);
            }
        }

        return $credentials;
    }
}
