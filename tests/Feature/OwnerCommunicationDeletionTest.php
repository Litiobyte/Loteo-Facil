<?php

namespace Tests\Feature;

use App\Domain\Communications\Services\CommunicationService;
use App\Filament\Resources\Propietarios\Pages\ListPropietarios;
use App\Jobs\SendCommunication;
use App\Models\Communication;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OwnerCommunicationDeletionTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        Bus::fake();
        Mail::fake();
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function publishTo(array $owners): Communication
    {
        $communication = Communication::query()->create([
            'kind' => 'announcement', 'subject' => 'Comunicado', 'body' => 'Información general',
            'created_by' => $this->admin->id, 'status' => 'draft',
        ]);
        app(CommunicationService::class)->publish($communication, array_map(fn (Propietario $owner): int => $owner->id, $owners), $this->admin);

        return $communication;
    }

    public function test_admin_can_delete_owner_and_only_their_communication_history_is_removed(): void
    {
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $other = Propietario::factory()->create();
        $communication = $this->publishTo([$owner, $other]);
        $recipient = $communication->recipients()->where('propietario_id', $owner->id)->sole();
        $otherRecipient = $communication->recipients()->where('propietario_id', $other->id)->sole();
        $recipient->update(['status' => 'sent', 'sent_at' => now(), 'open_count' => 3, 'first_opened_at' => now()]);
        app(CommunicationService::class)->markRead($recipient, $owner->user);

        Livewire::test(ListPropietarios::class)
            ->callTableAction('delete', $owner)
            ->assertHasNoTableActionErrors();

        $this->assertModelMissing($owner);
        $this->assertModelMissing($recipient);
        $this->assertDatabaseMissing('communication_reads', ['recipient_id' => $recipient->id]);
        $this->assertModelExists($owner->user);
        $this->assertModelExists($communication);
        $this->assertModelExists($other);
        $this->assertModelExists($otherRecipient);
        $this->get(route('communications.pixel', $recipient->token))->assertOk();
        $this->assertDatabaseMissing('communication_recipients', ['id' => $recipient->id]);
    }

    public function test_queued_send_for_deleted_owner_does_not_send_or_fail(): void
    {
        $owner = Propietario::factory()->create();
        $communication = $this->publishTo([$owner]);
        $recipient = $communication->recipients()->sole();
        $job = new SendCommunication($recipient->id);
        $owner->delete();

        $job->handle(app(CommunicationService::class));

        Mail::assertNothingSent();
        $this->assertModelMissing($recipient);
    }

    public function test_bulk_delete_removes_selected_recipients_without_deleting_shared_communication(): void
    {
        $owners = Propietario::factory()->count(2)->create();
        $communication = $this->publishTo($owners->all());
        Livewire::test(ListPropietarios::class)
            ->callTableBulkAction('delete', $owners)
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame(0, $communication->recipients()->count());
        $this->assertModelExists($communication);
        foreach ($owners as $owner) {
            $this->assertModelMissing($owner);
            $this->assertModelExists($owner->user);
        }
    }

    public function test_financial_restriction_still_blocks_deletion_without_removing_communication_history(): void
    {
        $owner = Propietario::factory()->create();
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id]);
        $communication = $this->publishTo([$owner]);
        $recipient = $communication->recipients()->sole();
        $blocked = false;
        try {
            DB::transaction(fn () => $owner->delete());
        } catch (QueryException) {
            $blocked = true;
        }

        $this->assertTrue($blocked);
        $this->assertModelExists($owner);
        $this->assertModelExists($charge);
        $this->assertModelExists($recipient);
    }

    public function test_owner_cannot_delete_owners_from_admin_panel(): void
    {
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $this->publishTo([$owner]);
        $this->actingAs($owner->user);

        Livewire::test(ListPropietarios::class)->assertForbidden();
        $this->assertModelExists($owner);
    }

    public function test_migration_round_trip_preserves_existing_recipients_and_reads(): void
    {
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $communication = $this->publishTo([$owner]);
        $recipient = $communication->recipients()->sole();
        app(CommunicationService::class)->markRead($recipient, $owner->user);
        $migration = require database_path('migrations/2026_12_06_021714_allow_owner_deletion_with_communication_recipients.php');

        $migration->down();
        $this->assertModelExists($recipient);
        $this->assertSame(1, $recipient->reads()->count());
        $blocked = false;
        try {
            DB::transaction(fn () => $owner->delete());
        } catch (QueryException) {
            $blocked = true;
        }
        $this->assertTrue($blocked);

        $migration->up();
        $this->assertModelExists($recipient);
        $this->assertSame(1, $recipient->reads()->count());
        $owner->delete();
        $this->assertModelMissing($recipient);
        $this->assertDatabaseMissing('communication_reads', ['recipient_id' => $recipient->id]);
    }
}
