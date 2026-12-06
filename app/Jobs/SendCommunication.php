<?php

namespace App\Jobs;

use App\Domain\Communications\Services\CommunicationService;
use App\Mail\CommunicationMail;
use App\Models\CommunicationRecipient;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class SendCommunication implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $recipientId) {}

    /**
     * Execute the job.
     */
    public function handle(CommunicationService $service): void
    {
        $lock = Cache::lock('communications-rate-lock', 5);
        if (! $lock->get()) {
            $this->release(2);

            return;
        }
        try {
            $allowed = RateLimiter::attempt('communications-send', max(1, (int) config('communications.rate_per_minute')), fn () => true, 60);
        } finally {
            $lock->release();
        }
        if (! $allowed) {
            $this->release(60);

            return;
        }

        CommunicationRecipient::query()->whereKey($this->recipientId)->where('status', 'sending')
            ->where('updated_at', '<=', now()->subSeconds($this->timeout + 30))
            ->update(['status' => 'uncertain', 'error' => 'El envío quedó sin confirmación.']);
        $claimed = CommunicationRecipient::query()->whereKey($this->recipientId)->where('status', 'pending')
            ->update(['status' => 'sending', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $recipient = CommunicationRecipient::query()->with(['communication', 'propietario'])->find($this->recipientId);
        if ($recipient === null || $recipient->propietario === null) {
            return;
        }
        if (app()->environment('production') && ! $this->isDeliveryMailer((string) config('mail.default'))) {
            $recipient->update(['status' => 'failed', 'error' => 'El transporte de correo no garantiza entrega en producción.']);

            return;
        }
        try {
            $balance = $recipient->communication->kind === 'payment_reminder'
                ? $service->balance($recipient->propietario)
                : ['pending_amount' => '0.00', 'overdue_amount' => '0.00'];
            if ($recipient->communication->kind === 'payment_reminder' && ! BigDecimal::of($balance['pending_amount'])->isPositive()) {
                $recipient->update(['status' => 'skipped']);

                return;
            }
        } catch (Throwable $exception) {
            $recipient->update(['status' => 'failed', 'error' => 'No se pudo calcular el saldo.']);
            report($exception);

            return;
        }

        try {
            Mail::to($recipient->email)->send(new CommunicationMail($recipient, $balance));
            $recipient->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        } catch (Throwable $exception) {
            $recipient->update(['status' => 'uncertain', 'error' => 'Resultado de envío desconocido; revisar antes de reenviar.']);
            report($exception);
        }
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDay();
    }

    public function failed(?Throwable $exception): void
    {
        CommunicationRecipient::query()->whereKey($this->recipientId)->where('status', 'sending')
            ->update(['status' => 'uncertain', 'error' => 'El proceso de envío terminó sin confirmación.']);
    }

    private function isDeliveryMailer(string $name, array $visited = []): bool
    {
        if (in_array($name, $visited, true)) {
            return false;
        }
        $visited[] = $name;
        $mailer = config("mail.mailers.{$name}");
        if (! is_array($mailer)) {
            return false;
        }
        $transport = $mailer['transport'] ?? null;
        if (in_array($transport, ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)) {
            return true;
        }
        if (! in_array($transport, ['failover', 'roundrobin'], true) || empty($mailer['mailers'])) {
            return false;
        }
        foreach ($mailer['mailers'] as $child) {
            if (! $this->isDeliveryMailer($child, $visited)) {
                return false;
            }
        }

        return true;
    }
}
