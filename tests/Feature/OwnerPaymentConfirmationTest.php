<?php

namespace Tests\Feature;

use App\Domain\Balances\Services\PartnerBalanceService;
use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Collections\Services\CollectionApplicationService;
use App\Filament\Admin\Resources\CollectionResource\Pages\ListCollections;
use App\Filament\Owner\Resources\Collections\Pages\CreateCollection;
use App\Models\AccountingPeriod;
use App\Models\Collection;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Propietario;
use App\Models\User;
use DomainException;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OwnerPaymentConfirmationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('propietario', 'web');
        Storage::fake('documents');
    }

    public function test_owner_submits_a_payment_pending_confirmation_with_receipt(): void
    {
        [$user, $owner] = $this->createOwner();
        $type = $this->receiptType('owner');

        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $this->actingAs($user);

        Livewire::test(CreateCollection::class)->fillForm([
            'collection_date' => today()->toDateString(),
            'collection_method' => 'transferencia',
            'amount' => 15000,
            'reference' => 'TRX-123',
            'receipt' => UploadedFile::fake()->createWithContent('pago.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->call('create')->assertHasNoFormErrors();

        $payment = Collection::query()->sole();
        $this->assertSame($owner->id, $payment->propietario_id);
        $this->assertSame(CollectionConfirmationStatus::Pending, $payment->confirmation_status);
        $this->assertTrue($payment->submitted_by_owner);
        $this->assertSame(CollectionStatus::PendingApplication, $payment->status);
        $this->assertSame('15000.00', $payment->amount);
        $this->assertSame($user->id, $payment->created_by);
        $this->assertSame(1, Document::query()->count());
        $this->assertDatabaseHas('documentables', [
            'documentable_type' => $payment->getMorphClass(),
            'documentable_id' => $payment->id,
        ]);
    }

    public function test_owner_submission_does_not_require_a_receipt(): void
    {
        [$user, $owner] = $this->createOwner();

        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $this->actingAs($user);

        Livewire::test(CreateCollection::class)->fillForm([
            'collection_date' => today()->toDateString(),
            'collection_method' => 'transferencia',
            'amount' => 15000,
        ])->call('create')->assertHasNoFormErrors();

        $payment = Collection::query()->sole();
        $this->assertSame($owner->id, $payment->propietario_id);
        $this->assertSame(CollectionConfirmationStatus::Pending, $payment->confirmation_status);
        $this->assertSame(0, Document::query()->count());
    }

    public function test_create_payment_page_uses_full_width(): void
    {
        [$user] = $this->createOwner();

        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $this->actingAs($user);

        $this->assertSame(Width::Full, Livewire::test(CreateCollection::class)->instance()->getMaxContentWidth());
    }

    public function test_owner_submission_is_blocked_in_a_closed_period(): void
    {
        [$user] = $this->createOwner();
        $type = $this->receiptType('owner');

        AccountingPeriod::factory()->closed()->create([
            'year' => now()->year,
            'month' => now()->month,
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $this->actingAs($user);

        Livewire::test(CreateCollection::class)->fillForm([
            'collection_date' => today()->toDateString(),
            'collection_method' => 'transferencia',
            'amount' => 15000,
            'receipt' => UploadedFile::fake()->createWithContent('pago.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->call('create')->assertHasFormErrors(['collection_date']);

        $this->assertSame(0, Collection::query()->count());
    }

    public function test_pending_payments_are_excluded_from_balances_and_cannot_be_applied(): void
    {
        [, $owner] = $this->createOwner();

        Collection::factory()->create([
            'propietario_id' => $owner->id,
            'amount' => 500,
            'applied_amount' => 0,
            'unapplied_amount' => 500,
        ]);

        $pending = Collection::factory()->submittedByOwner()->create([
            'propietario_id' => $owner->id,
            'amount' => 1000,
            'applied_amount' => 0,
            'unapplied_amount' => 1000,
        ]);

        $this->assertSame(500.0, app(PartnerBalanceService::class)->getTotalCollections($owner));

        $this->expectException(DomainException::class);
        app(CollectionApplicationService::class)->applyCollectionAutomatically($pending);
    }

    public function test_admin_confirms_a_pending_payment(): void
    {
        $this->actingAs($this->createAdmin());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $pending = Collection::factory()->submittedByOwner()->create([
            'amount' => 1000,
            'applied_amount' => 0,
            'unapplied_amount' => 1000,
        ]);

        Livewire::test(ListCollections::class)
            ->callTableAction('confirm_payment', $pending)
            ->assertHasNoTableActionErrors();

        $pending->refresh();
        $this->assertSame(CollectionConfirmationStatus::Confirmed, $pending->confirmation_status);
        $this->assertNull($pending->rejection_reason);
        $this->assertNotNull($pending->reviewed_by);
        $this->assertNotNull($pending->reviewed_at);
    }

    public function test_admin_rejects_a_pending_payment_with_a_reason_and_rejection_is_final(): void
    {
        $this->actingAs($this->createAdmin());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $pending = Collection::factory()->submittedByOwner()->create([
            'amount' => 1000,
            'applied_amount' => 0,
            'unapplied_amount' => 1000,
        ]);

        Livewire::test(ListCollections::class)
            ->callTableAction('reject_payment', $pending, ['rejection_reason' => 'Comprobante ilegible'])
            ->assertHasNoTableActionErrors();

        $pending->refresh();
        $this->assertSame(CollectionConfirmationStatus::Rejected, $pending->confirmation_status);
        $this->assertSame('Comprobante ilegible', $pending->rejection_reason);

        $this->expectException(DomainException::class);
        $pending->update(['notes' => 'Intento de reapertura']);
    }

    /**
     * @return array{0: User, 1: Propietario}
     */
    private function createOwner(): array
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $owner = Propietario::factory()->create(['user_id' => $user->id]);

        return [$user, $owner];
    }

    private function createAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function receiptType(string $visibility = 'owner'): DocumentType
    {
        $type = DocumentType::create(['name' => 'Comprobante de pago', 'default_visibility' => $visibility]);
        $type->modules()->create(['module_key' => 'finanzas']);

        return $type;
    }
}
