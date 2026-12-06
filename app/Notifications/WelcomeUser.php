<?php

namespace App\Notifications;

use App\Models\CommunitySetting;
use App\Models\User;
use App\Support\MailBranding;
use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

class WelcomeUser extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /**
     * @return array<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->must_change_password
            && $notifiable->hasAnyRole(['super_admin', 'admin', 'propietario']);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $panel = Filament::getPanel($notifiable->hasAnyRole(['super_admin', 'admin']) ? 'admin' : 'owner');
        $broker = Password::broker('invitations');
        $token = $broker->createToken($notifiable);

        return app(MailBranding::class)->notification()
            ->subject('Bienvenido a '.CommunitySetting::displayName())
            ->greeting('Hola '.$notifiable->name)
            ->line('Tu cuenta está lista. Establece tu contraseña personal para ingresar al portal.')
            ->action('Establecer contraseña', $panel->getResetPasswordUrl($token, $notifiable, ['invitation' => 1]))
            ->line('Este enlace caduca en 48 horas y solo se puede utilizar una vez.')
            ->line('Si no esperabas esta invitación, puedes ignorar este mensaje.');
    }
}
