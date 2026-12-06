<?php

namespace Tests\Feature;

use App\Domain\Communications\Services\CommunicationService;
use App\Domain\Imports\Services\HistoricalAdjustmentService;
use App\Domain\Imports\Services\HistoricalOpeningService;
use App\Jobs\SendCommunication;
use App\Mail\CommunicationMail;
use App\Models\Communication;
use App\Models\CommunicationRecipient;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CommunicationServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'propietario'] as $name) {
            Role::findOrCreate($name, 'web');
        }
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    private function draft(string $kind = 'announcement'): Communication
    {
        return Communication::create([
            'kind' => $kind, 'subject' => 'Aviso', 'body' => '**Hola**',
            'status' => 'draft', 'created_by' => $this->admin->id,
        ]);
    }

    public function test_preview_exact_balances_and_email_fallback_and_publication(): void
    {
        Bus::fake();
        $user = User::factory()->create(['email' => 'principal@example.com']);
        $owner = Propietario::factory()->create(['email' => '', 'user_id' => $user->id]);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => '100.25', 'paid_amount' => '20.10', 'status' => 'partial', 'due_date' => today()->subDay()]);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => '5.01', 'paid_amount' => '0.00', 'status' => 'pending', 'due_date' => today()]);
        $service = app(CommunicationService::class);
        $row = $service->preview([$owner->id], 'payment_reminder')[0];
        $this->assertSame('principal@example.com', $row['email']);
        $this->assertSame('85.16', $row['pending_amount']);
        $this->assertSame('80.15', $row['overdue_amount']);
        $record = $this->draft('payment_reminder');
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        $this->assertSame('pending', $recipient->status);
        $this->assertSame(64, strlen($recipient->token));
        Bus::assertDispatched(SendCommunication::class, 1);
        $this->assertSame('published', $record->fresh()->status);
        $this->assertSame($this->admin->id, $record->fresh()->published_by);
    }

    public function test_invalid_primary_email_does_not_fall_back_and_owner_can_read_without_mail(): void
    {
        Bus::fake();
        $user = User::factory()->create(['email' => 'fallback@example.com']);
        $user->assignRole('propietario');
        $owner = Propietario::factory()->create(['email' => 'invalid', 'user_id' => $user->id]);
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        $this->assertNull($recipient->email);
        $this->assertSame('skipped', $recipient->status);
        $service->markRead($recipient, $user);
        $service->markRead($recipient, $user);
        $this->assertSame(1, $recipient->reads()->count());
        $this->assertTrue($user->can('view', $recipient));
        Bus::assertNotDispatched(SendCommunication::class);
    }

    public function test_pixel_is_indistinguishable_and_only_counts_sent_or_sending(): void
    {
        Bus::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $record = $this->draft();
        app(CommunicationService::class)->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        $invalid = $this->get(route('communications.pixel', str_repeat('a', 64)));
        $pending = $this->get(route('communications.pixel', $recipient->token));
        $this->assertSame($invalid->getContent(), $pending->getContent());
        $pending->assertHeader('Cache-Control', 'max-age=0, no-cache, no-store, private');
        $this->assertSame(0, $recipient->fresh()->open_count);
        $recipient->update(['status' => 'sent', 'sent_at' => now()]);
        $this->get(route('communications.pixel', $recipient->token))->assertOk();
        $this->assertSame(1, $recipient->fresh()->open_count);
        $this->assertNotNull($recipient->fresh()->first_opened_at);
    }

    public function test_opening_abandoned_sending_does_not_postpone_recovery(): void
    {
        Bus::fake();
        $owner = Propietario::factory()->create();
        $record = $this->draft();
        app(CommunicationService::class)->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->sole();
        $startedAt = now()->subMinutes(5)->startOfSecond();
        $recipient->update(['status' => 'sending', 'updated_at' => $startedAt]);

        $this->get(route('communications.pixel', $recipient->token))->assertOk();

        $this->assertSame(1, $recipient->fresh()->open_count);
        $this->assertTrue($recipient->fresh()->updated_at->equalTo($startedAt));
        $this->artisan('communications:recover-jobs')->assertSuccessful();
        $this->assertSame('uncertain', $recipient->fresh()->status);
    }

    public function test_job_recalculates_and_skips_paid_and_sends_only_once(): void
    {
        Bus::fake();
        Mail::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 100, 'paid_amount' => 0, 'status' => 'pending']);
        $record = $this->draft('payment_reminder');
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        PartnerCharge::query()->whereKey($charge->id)->update(['paid_amount' => 100, 'remaining_amount' => 0, 'status' => 'paid']);
        (new SendCommunication($recipient->id))->handle($service);
        $this->assertSame('skipped', $recipient->fresh()->status);
        Mail::assertNothingSent();
        $recipient->refresh()->update(['status' => 'pending']);
        PartnerCharge::query()->whereKey($charge->id)->update(['paid_amount' => 0, 'remaining_amount' => 100, 'status' => 'pending']);
        (new SendCommunication($recipient->id))->handle($service);
        (new SendCommunication($recipient->id))->handle($service);
        Mail::assertSent(CommunicationMail::class, 1);
        $this->assertSame('sent', $recipient->fresh()->status);
    }

    public function test_retry_only_failed_and_other_owner_cannot_read(): void
    {
        Bus::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        $recipient->update(['status' => 'uncertain']);
        $service->retryFailed($record, $this->admin);
        $this->assertSame('uncertain', $recipient->fresh()->status);
        $recipient->update(['status' => 'failed']);
        $service->retryFailed($record, $this->admin);
        $this->assertSame('pending', $recipient->fresh()->status);
        $this->assertSame($this->admin->id, $recipient->fresh()->last_retried_by);
        $this->assertNotNull($recipient->fresh()->last_retried_at);
        $other = User::factory()->create();
        $other->assignRole('propietario');
        $this->assertFalse($other->can('view', $recipient));
        $this->expectException(HttpException::class);
        $service->markRead($recipient, $other);
    }

    public function test_secondary_owner_scope_and_read_are_limited_to_their_owner(): void
    {
        Bus::fake();
        $one = Propietario::factory()->create(['email' => 'one@example.com']);
        $two = Propietario::factory()->create(['email' => 'two@example.com']);
        $secondary = User::factory()->create();
        $secondary->forceFill(['secondary_propietario_id' => $one->id])->save();
        $secondary->assignRole('propietario');
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, [$one->id, $two->id], $this->admin);
        $visible = CommunicationRecipient::visibleTo($secondary)->get();
        $this->assertCount(1, $visible);
        $this->assertSame($one->id, $visible->first()->propietario_id);
        $service->markRead($visible->first(), $secondary);
        $this->assertSame(1, $visible->first()->reads()->count());
        $other = $record->recipients()->where('propietario_id', $two->id)->firstOrFail();
        $this->assertFalse($secondary->can('view', $other));
    }

    public function test_published_content_and_recipient_snapshot_do_not_follow_changes(): void
    {
        Bus::fake();
        $owner = Propietario::factory()->create(['email' => 'original@example.com']);
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $owner->update(['email' => 'new@example.com']);
        $this->assertSame('original@example.com', $record->recipients()->firstOrFail()->email);
        $this->expectException(\DomainException::class);
        $record->fresh()->update(['body' => 'cambiado']);
    }

    public function test_recipient_email_snapshot_cannot_be_edited(): void
    {
        Bus::fake();
        $owner = Propietario::factory()->create(['email' => 'original@example.com']);
        $record = $this->draft();
        app(CommunicationService::class)->publish($record, [$owner->id], $this->admin);
        $this->expectException(\DomainException::class);
        $record->recipients()->firstOrFail()->update(['email' => 'other@example.com']);
    }

    public function test_non_admin_cannot_publish_or_preview(): void
    {
        $user = User::factory()->create();
        $record = $this->draft();
        $this->expectException(HttpException::class);
        app(CommunicationService::class)->publish($record, [], $user);
    }

    public function test_failed_financial_calculation_does_not_send_and_can_retry(): void
    {
        Bus::fake();
        Mail::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 100, 'paid_amount' => 0, 'status' => 'pending']);
        $record = $this->draft('payment_reminder');
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        PartnerCharge::query()->whereKey($charge->id)->update(['paid_amount' => 101]);
        (new SendCommunication($recipient->id))->handle($service);
        $this->assertSame('failed', $recipient->fresh()->status);
        Mail::assertNothingSent();
        $service->retryFailed($record, $this->admin);
        $this->assertSame('pending', $recipient->fresh()->status);
    }

    public function test_ambiguous_mail_failure_is_not_retried(): void
    {
        Bus::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('timeout'));
        (new SendCommunication($recipient->id))->handle($service);
        $this->assertSame('uncertain', $recipient->fresh()->status);
        $service->retryFailed($record, $this->admin);
        $this->assertSame('uncertain', $recipient->fresh()->status);
    }

    public function test_prune_removes_old_tracking_without_deleting_messages_or_retryable_failures(): void
    {
        Bus::fake();
        $one = Propietario::factory()->create(['email' => 'one@example.com']);
        $two = Propietario::factory()->create(['email' => 'two@example.com']);
        $record = $this->draft();
        app(CommunicationService::class)->publish($record, [$one->id, $two->id], $this->admin);
        $first = $record->recipients()->where('propietario_id', $one->id)->firstOrFail();
        $second = $record->recipients()->where('propietario_id', $two->id)->firstOrFail();
        CommunicationRecipient::query()->whereKey($first->id)->update(['status' => 'sent', 'sent_at' => now()->subDays(400), 'open_count' => 3, 'updated_at' => now()]);
        CommunicationRecipient::query()->whereKey($second->id)->update(['status' => 'failed', 'created_at' => now()->subDays(400)]);
        $this->get(route('communications.pixel', $first->token))->assertOk();
        $this->assertSame(3, $first->fresh()->open_count);
        $this->artisan('communications:prune-tracking')->assertSuccessful();
        $this->assertNull($first->fresh()->token);
        $this->assertSame(0, $first->fresh()->open_count);
        $this->assertNotNull($second->fresh()->token);
        $this->assertDatabaseHas('communications', ['id' => $record->id]);
    }

    public function test_production_rejects_mailers_that_may_only_log_messages(): void
    {
        Bus::fake();
        Mail::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        $this->app['env'] = 'production';
        config(['mail.default' => 'failover']);
        (new SendCommunication($recipient->id))->handle($service);
        $this->assertSame('failed', $recipient->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_mail_markdown_disallows_html_and_unsafe_links(): void
    {
        Bus::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $record = $this->draft();
        $record->update(['body' => "<script>alert(1)</script>\n\n[bad](javascript:alert(1)) **hola**"]);
        app(CommunicationService::class)->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->with('communication')->firstOrFail();
        $html = (new CommunicationMail($recipient, ['pending_amount' => '0.00', 'overdue_amount' => '0.00']))->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringContainsString('<strong>hola</strong>', $html);
        $this->assertStringContainsString($recipient->token, $html);
        $this->assertStringContainsString(route('filament.owner.resources.communications.index'), $html);
        $this->assertStringNotContainsString('no confirma la lectura', $html);
    }

    public function test_announcement_is_not_blocked_by_inconsistent_financial_balance(): void
    {
        Bus::fake();
        Mail::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 100, 'paid_amount' => 0, 'status' => 'pending']);
        PartnerCharge::query()->whereKey($charge->id)->update(['paid_amount' => 101]);
        $service = app(CommunicationService::class);
        $this->assertSame('0.00', $service->preview([$owner->id], 'announcement')[0]['pending_amount']);
        $record = $this->draft();
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        (new SendCommunication($recipient->id))->handle($service);
        $this->assertSame('sent', $recipient->fresh()->status);
        Mail::assertSent(CommunicationMail::class, 1);
    }

    public function test_recovery_requeues_pending_and_marks_only_old_sending_uncertain(): void
    {
        Bus::fake();
        $owners = Propietario::factory()->count(3)->create();
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, $owners->modelKeys(), $this->admin);
        $recipients = $record->recipients()->orderBy('id')->get();
        $recipients[0]->update(['status' => 'sending']);
        CommunicationRecipient::query()->whereKey($recipients[0]->id)->update(['updated_at' => now()->subMinutes(3)]);
        $recipients[1]->update(['status' => 'sending']);
        $this->artisan('communications:recover-jobs')->assertSuccessful();
        $this->assertSame('uncertain', $recipients[0]->fresh()->status);
        $this->assertSame('sending', $recipients[1]->fresh()->status);
        $this->assertSame('pending', $recipients[2]->fresh()->status);
        $service->retryFailed($record, $this->admin);
        Bus::assertDispatched(SendCommunication::class, 5);
    }

    public function test_redelivery_never_resends_abandoned_or_concurrent_send(): void
    {
        Bus::fake();
        Mail::fake();
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $record = $this->draft();
        $service = app(CommunicationService::class);
        $service->publish($record, [$owner->id], $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        $recipient->update(['status' => 'sending']);
        $job = new SendCommunication($recipient->id);
        $this->assertTrue($job->failOnTimeout);
        $job->handle($service);
        $this->assertSame('sending', $recipient->fresh()->status);
        CommunicationRecipient::query()->whereKey($recipient->id)->update(['updated_at' => now()->subMinutes(3)]);
        $job->handle($service);
        $this->assertSame('uncertain', $recipient->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_consolidated_debt_excluded_and_historical_credit_settlement_skips_reminder(): void
    {
        Bus::fake();
        Mail::fake();
        Role::findOrCreate('super_admin', 'web');
        $this->admin->assignRole('super_admin');
        $owner = Propietario::factory()->create(['email' => 'test@example.com']);
        $credit = app(HistoricalOpeningService::class)->create($owner, $this->admin, '-80.00', '2020-01-31', ['source' => 'ledger']);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 999, 'status' => 'consolidated']);
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 80, 'paid_amount' => 0, 'status' => 'pending', 'imputation_date' => '2020-02-01']);
        $service = app(CommunicationService::class);
        $this->assertSame('80.00', $service->preview([$owner->id], 'payment_reminder')[0]['pending_amount']);
        $record = $this->draft('payment_reminder');
        $service->publish($record, [$owner->id], $this->admin);
        app(HistoricalAdjustmentService::class)->applyCredit($credit, $charge, '80.00', '2020-02-02', $this->admin);
        $recipient = $record->recipients()->firstOrFail();
        (new SendCommunication($recipient->id))->handle($service);
        $this->assertSame('skipped', $recipient->fresh()->status);
        Mail::assertNothingSent();
    }
}
