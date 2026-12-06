<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;

class ClearInitialPasswordRequirement
{
    public function handle(PasswordReset $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        if ($event->user->must_change_password) {
            $event->user->forceFill(['must_change_password' => false])->save();
        }

        Password::broker('users')->deleteToken($event->user);
        Password::broker('invitations')->deleteToken($event->user);
    }
}
