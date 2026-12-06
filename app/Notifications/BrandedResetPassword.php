<?php

namespace App\Notifications;

use App\Support\MailBranding;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class BrandedResetPassword extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        return app(MailBranding::class)->notification()
            ->subject('Recuperar contraseña')
            ->greeting('Hola '.$notifiable->name)
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', $this->resetUrl($notifiable))
            ->line('Este enlace caduca en '.config('auth.passwords.users.expire').' minutos y solo se puede utilizar una vez.')
            ->line('Si no solicitaste este cambio, puedes ignorar este mensaje.');
    }
}
