<?php

namespace Tests\Feature;

use App\Domain\Communications\Services\CommunicationService;
use App\Filament\Admin\Resources\CommunicationResource;
use App\Filament\Admin\Resources\CommunicationResource\Pages\ManageCommunications;
use App\Filament\Admin\Resources\CommunicationResource\Pages\ViewCommunication;
use App\Filament\Owner\Resources\CommunicationResource\Pages\ListCommunications;
use App\Models\Communication;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CommunicationUiTest extends TestCase
{
    use RefreshDatabase;

    private function loginAsRole(string $role, string $panel): User
    {
        Role::findOrCreate($role, 'web');
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel($panel));

        return $user;
    }

    public function test_admin_can_create_edit_preview_and_publish_a_communication(): void
    {
        Queue::fake();
        $admin = $this->loginAsRole('admin', 'admin');
        $owner = Propietario::factory()->create(['email' => 'contact@example.org']);

        Livewire::test(ManageCommunications::class)
            ->callAction('create', data: [
                'kind' => 'announcement', 'subject' => 'Asamblea', 'body' => '**Invitación** a asamblea.',
            ])
            ->assertHasNoActionErrors();
        $communication = Communication::query()->sole();
        $this->assertSame($admin->id, $communication->created_by);
        $this->assertSame('draft', $communication->status);

        Livewire::test(ManageCommunications::class)
            ->callTableAction('edit', $communication, data: [
                'kind' => 'announcement', 'subject' => 'Asamblea general', 'body' => '**Invitación** actualizada.',
            ])
            ->assertHasNoTableActionErrors();

        $preview = app(CommunicationService::class)->preview([$owner->id], 'announcement');
        $this->assertSame('contact@example.org', $preview[0]['email']);
        $this->assertStringContainsString('contact@example.org', view('filament.communications.preview', [
            'communication' => $communication->fresh(), 'rows' => $preview,
        ])->render());

        Livewire::test(ManageCommunications::class)
            ->mountTableAction('publish', $communication)
            ->fillForm(['owner_ids' => [$owner->id], 'all_owners' => false])
            ->assertMountedActionModalSee('contact@example.org');

        Livewire::test(ManageCommunications::class)
            ->callTableAction('publish', $communication, data: ['owner_ids' => [$owner->id], 'all_owners' => false])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Comunicación publicada; correos en cola');

        $this->assertSame('published', $communication->fresh()->status);
        $this->assertSame('contact@example.org', $communication->recipients()->sole()->email);
        Livewire::test(ManageCommunications::class)
            ->assertTableActionHidden('edit', $communication->fresh())
            ->assertTableActionHidden('publish', $communication->fresh());
        Livewire::test(ViewCommunication::class, ['record' => $communication->id])->assertOk();
    }

    public function test_owner_only_sees_own_published_messages_and_read_is_per_user(): void
    {
        Queue::fake();
        $admin = $this->loginAsRole('admin', 'admin');
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $communication = Communication::query()->create([
            'kind' => 'announcement', 'subject' => 'Aviso privado', 'body' => '**Solo destinatarios**',
            'status' => 'draft', 'created_by' => $admin->id,
        ]);
        app(CommunicationService::class)->publish($communication, [$owner->id, $other->id], $admin);
        $ownRecipient = $communication->recipients()->where('propietario_id', $owner->id)->sole();
        $otherRecipient = $communication->recipients()->where('propietario_id', $other->id)->sole();

        $primary = $this->loginAsRole('propietario', 'owner');
        $owner->update(['user_id' => $primary->id]);
        Livewire::test(ListCommunications::class)
            ->assertCanSeeTableRecords([$ownRecipient])
            ->assertCanNotSeeTableRecords([$otherRecipient])
            ->callTableAction('read', $ownRecipient)
            ->assertHasNoTableActionErrors();
        $this->assertTrue($ownRecipient->reads()->where('user_id', $primary->id)->exists());

        $secondary = $this->loginAsRole('propietario', 'owner');
        $secondary->forceFill(['secondary_propietario_id' => $owner->id])->save();
        Livewire::test(ListCommunications::class)->assertCanSeeTableRecords([$ownRecipient]);
        $this->assertFalse($ownRecipient->reads()->where('user_id', $secondary->id)->exists());
    }

    public function test_owner_cannot_open_admin_communications(): void
    {
        $this->loginAsRole('propietario', 'admin');
        Livewire::test(ManageCommunications::class)->assertForbidden();
    }

    public function test_empty_selection_does_not_mean_everyone(): void
    {
        Propietario::factory()->count(2)->create();
        $this->assertSame([], CommunicationResource::selectedOwnerIds([]));
        $this->assertCount(2, CommunicationResource::selectedOwnerIds(['all_owners' => true]));
    }
}
