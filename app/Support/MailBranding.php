<?php

namespace App\Support;

use App\Models\CommunitySetting;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Storage;

class MailBranding
{
    /** @return array{name: string, logo: string, logo_name: string, logo_mime: string} */
    public function data(): array
    {
        $name = CommunitySetting::displayName();
        $path = CommunitySetting::query()->whereKey(1)->value('logo_path');
        $disk = Storage::disk('documents');

        if (is_string($path)
            && preg_match('/\Acommunity-logos\/[a-zA-Z0-9]{40}\.(png|jpg|jpeg|webp)\z/', $path)
            && $disk->exists($path)
            && in_array($mime = $disk->mimeType($path), ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return ['name' => $name, 'logo' => $disk->get($path), 'logo_name' => basename($path), 'logo_mime' => $mime];
        }

        return [
            'name' => $name,
            'logo' => file_get_contents(public_path('branding/logo-full-transparent.png')),
            'logo_name' => 'loteo-facil.png',
            'logo_mime' => 'image/png',
        ];
    }

    public function notification(): MailMessage
    {
        $brand = $this->data();

        return (new MailMessage)
            ->from(config('mail.from.address'), $brand['name'])
            ->view('mail.notification', ['brand' => $brand]);
    }
}
