<?php

namespace Tests\Feature;

use App\Mail\CommunicationMail;
use App\Models\Communication;
use App\Models\CommunicationRecipient;
use App\Models\CommunitySetting;
use App\Models\Propietario;
use App\Models\User;
use App\Notifications\BrandedResetPassword;
use App\Notifications\WelcomeUser;
use App\Support\MailBranding;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MailBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_welcome_uses_community_name_colors_and_embedded_private_logo_without_login(): void
    {
        Storage::fake('documents');
        $path = UploadedFile::fake()->image('logo.png')->store('community-logos', 'documents');
        CommunitySetting::current()->update(['community_name' => 'Comunidad Los Aromos', 'logo_path' => $path]);
        $user = User::factory()->create(['must_change_password' => true]);
        Role::findOrCreate('propietario', 'web');
        $user->assignRole('propietario');

        $mail = (new WelcomeUser)->toMail($user);
        $html = (string) $mail->render();
        $this->assertSame([config('mail.from.address'), 'Comunidad Los Aromos'], $mail->from);
        $this->assertSame('Bienvenido a Comunidad Los Aromos', $mail->subject);
        $this->assertStringContainsString('48 horas', $html);
        $this->assertStringContainsString('#1e6432', $html);
        $this->assertStringContainsString('#0b2e57', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringNotContainsString('/community/logo', $html);
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($document);
        $header = $xpath->query('//td[img]')->item(0);
        $this->assertNotNull($header);
        $this->assertSame('', trim($header->textContent));
        $this->assertStringNotContainsString('Plataforma Loteo Fácil', $html);
        $this->assertStringContainsString('Comunidad Los Aromos', $xpath->query('//td[contains(@style, "border-top:1px")]')->item(0)->textContent);
        $this->assertSame(Storage::disk('documents')->get($path), app(MailBranding::class)->data()['logo']);
    }

    public function test_missing_invalid_or_deleted_community_logo_falls_back_to_loteo_facil(): void
    {
        Storage::fake('documents');
        foreach ([null, '../secret.png', 'community-logos/'.str_repeat('a', 40).'.png'] as $path) {
            CommunitySetting::current()->update(['community_name' => '', 'logo_path' => $path]);
            $brand = app(MailBranding::class)->data();
            $this->assertSame('Loteo Fácil', $brand['name']);
            $this->assertSame('loteo-facil.png', $brand['logo_name']);
            $this->assertSame(file_get_contents(public_path('branding/logo-full-transparent.png')), $brand['logo']);
        }
    }

    public function test_communication_from_and_inline_logo_are_present_in_actual_mime_message(): void
    {
        CommunitySetting::current()->update(['community_name' => 'Comunidad Robles', 'logo_path' => null]);
        $admin = User::factory()->create();
        $owner = Propietario::factory()->create();
        $communication = Communication::query()->create([
            'kind' => 'announcement', 'subject' => 'Asamblea', 'body' => '**Bienvenidos**',
            'status' => 'draft', 'created_by' => $admin->id,
        ]);
        $recipient = CommunicationRecipient::query()->create([
            'communication_id' => $communication->id, 'propietario_id' => $owner->id,
            'email' => 'destino@example.test', 'status' => 'pending', 'token' => str_repeat('b', 64),
        ]);
        $sent = Mail::mailer('array')->to($recipient->email)->send(new CommunicationMail($recipient, [
            'pending_amount' => '0.00', 'overdue_amount' => '0.00',
        ]));
        $email = $sent->getSymfonySentMessage()->getOriginalMessage();
        $this->assertSame('Comunidad Robles', $email->getFrom()[0]->getName());
        $this->assertSame(config('mail.from.address'), $email->getFrom()[0]->getAddress());
        $this->assertStringContainsString('Comunidad Robles', $email->getHtmlBody());
        $this->assertStringContainsString('#1e6432', $email->getHtmlBody());
        $this->assertStringContainsString('/communications/open/', $email->getHtmlBody());
        $this->assertStringNotContainsString('Este correo incluye un píxel', $email->getHtmlBody());
        $this->assertStringNotContainsString('Plataforma Loteo Fácil', $email->getHtmlBody());
        $this->assertCount(1, $email->getAttachments());
        $this->assertSame('inline', $email->getAttachments()[0]->getDisposition());
    }

    public function test_invalid_image_content_uses_default_logo_and_community_name_is_escaped(): void
    {
        Storage::fake('documents');
        $path = 'community-logos/'.str_repeat('c', 40).'.png';
        Storage::disk('documents')->put($path, '<script>not an image</script>');
        CommunitySetting::current()->update(['community_name' => '<script>alert(1)</script>', 'logo_path' => $path]);
        $brand = app(MailBranding::class)->data();
        $this->assertSame('loteo-facil.png', $brand['logo_name']);

        $mail = app(MailBranding::class)->notification()->greeting('Hola');
        $html = (string) $mail->render();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_password_recovery_uses_same_brand_and_keeps_sixty_minute_message(): void
    {
        CommunitySetting::current()->update(['community_name' => 'Comunidad Robles', 'logo_path' => null]);
        $user = User::factory()->create();
        $notification = app(ResetPassword::class, ['token' => 'token']);
        $this->assertInstanceOf(BrandedResetPassword::class, $notification);
        $notification->url = 'https://example.test/reset?token=token';
        $mail = $notification->toMail($user);

        $this->assertSame([config('mail.from.address'), 'Comunidad Robles'], $mail->from);
        $this->assertStringContainsString('60 minutos', (string) $mail->render());
        $this->assertStringContainsString('#1e6432', (string) $mail->render());
    }
}
