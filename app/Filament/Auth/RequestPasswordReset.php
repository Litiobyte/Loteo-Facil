<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    protected function getFailureNotification(string $status): ?Notification
    {
        $this->form->fill();

        return $this->getSentNotification(Password::RESET_LINK_SENT);
    }

    protected function getSentNotification(string $status): ?Notification
    {
        return Notification::make()
            ->title('Solicitud recibida')
            ->body('Si el correo corresponde a una cuenta con acceso a este portal, recibirás un enlace para establecer tu contraseña.')
            ->success();
    }
}
