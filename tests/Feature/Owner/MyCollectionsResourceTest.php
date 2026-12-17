<?php

namespace Tests\Feature\Owner;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionMethod;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Collections\Services\OwnerCollectionService;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use App\Filament\Owner\Resources\Collections\Pages\CreateCollection;
use App\Filament\Owner\Resources\Collections\Pages\ListMyCollections;
use App\Filament\Owner\Resources\Collections\Pages\ViewCollection;
use App\Models\Collection;
use App\Models\CollectionAllocation;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MyCollectionsResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('propietario', 'web');
        Filament::setCurrentPanel(Filament::getPanel('owner'));
    }

    public function test_create_payment_page_uses_full_width_and_optional_receipt(): void
    {
        [$user] = $this->createOwner();
        $this->actingAs($user);

        $page = Livewire::test(CreateCollection::class);

        $this->assertSame(Width::Full, $page->instance()->getMaxContentWidth());
        $page->assertSee('Comprobante (opcional)');
        $page->assertSee('--col-span-default: 1 / -1;', false);
    }

    public function test_redesigned_payments_show_real_owner_totals_and_filtered_history(): void
    {
        [$user, $owner] = $this->createOwner();
        $partial = Collection::factory()->state(['amount' => 10000])->partiallyApplied()->create(['propietario_id' => $owner->id, 'reference' => 'MI-ABONO', 'collection_method' => CollectionMethod::Transferencia]);
        $full = Collection::factory()->state(['amount' => 5000])->fullyApplied()->create(['propietario_id' => $owner->id, 'reference' => 'MI-PAGO']);
        $pending = Collection::factory()->create(['propietario_id' => $owner->id, 'amount' => 2000]);
        $cancelled = Collection::factory()->cancelled()->create(['propietario_id' => $owner->id, 'amount' => 999999]);
        $other = Collection::factory()->create(['reference' => 'REFERENCIA-PRIVADA']);
        $this->actingAs($user);

        $this->get(MyCollectionsResource::getUrl())->assertOk()
            ->assertSee('Historial de pagos')->assertSee('MI-ABONO')
            ->assertSee('Tus pagos registrados reducen el total por pagar.')->assertDontSee('REFERENCIA-PRIVADA')->assertDontSee('Sin aplicar');

        Livewire::test(ListMyCollections::class)
            ->assertViewHas('paidTotal', 17000.0)
            ->assertViewHas('amountDue', 0)
            ->assertViewHas('availableTotal', 8000.0)
            ->assertViewHas('paymentCount', 4)
            ->assertCanSeeTableRecords([$partial, $full, $pending, $cancelled])
            ->assertCanNotSeeTableRecords([$other])
            ->set('activeTab', 'cancelled')
            ->assertCanSeeTableRecords([$cancelled])
            ->assertCanNotSeeTableRecords([$partial, $full, $pending])
            ->set('activeTab', 'registered')
            ->assertCanSeeTableRecords([$partial, $full, $pending])
            ->assertCanNotSeeTableRecords([$cancelled])
            ->searchTable('MI-ABONO')
            ->assertCanSeeTableRecords([$partial])->assertCanNotSeeTableRecords([$pending])
            ->searchTable('Transferencia')->assertCanSeeTableRecords([$partial]);
    }

    public function test_payment_modal_and_direct_detail_hide_allocations_and_are_scoped(): void
    {
        [$user, $owner] = $this->createOwner();
        $payment = Collection::factory()->create(['propietario_id' => $owner->id, 'amount' => 10000, 'notes' => 'Nota real del pago']);
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 10000, 'description' => 'Cobro de mantención real']);
        CollectionAllocation::factory()->create(['collection_id' => $payment->id, 'partner_charge_id' => $charge->id, 'amount' => 4000]);
        $payment->update(['applied_amount' => 4000, 'status' => CollectionStatus::PartiallyApplied]);
        $other = Collection::factory()->create(['notes' => 'NOTA-PRIVADA']);
        $this->actingAs($user);

        $page = Livewire::test(ListMyCollections::class)
            ->mountTableAction('detail', $payment)
            ->assertSet('mountedActions.0.name', 'detail')
            ->assertSet('mountedActions.0.context.recordKey', (string) $payment->id);
        $modal = $page->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('Nota real del pago', $modal);
        $this->assertStringNotContainsString('Cobro de mantención real', $modal);
        $this->assertStringNotContainsString('Aplicación del pago', $modal);
        $this->assertStringNotContainsString('NOTA-PRIVADA', $modal);
        Livewire::test(ListMyCollections::class)
            ->mountTableAction('detail', $other)->assertDontSee('NOTA-PRIVADA');
        $this->get(MyCollectionsResource::getUrl('view', ['record' => $payment]))
            ->assertOk()->assertSee('Nota real del pago')->assertDontSee('Cobro de mantención real')->assertDontSee('Aplicación del pago');
        $this->assertSame(1, $payment->allocations()->count());
        $this->get(MyCollectionsResource::getUrl('view', ['record' => $other]))->assertNotFound();
    }

    public function test_empty_history_and_payment_without_applications_are_explicit(): void
    {
        [$user, $owner] = $this->createOwner();
        $this->actingAs($user);
        Livewire::test(ListMyCollections::class)->assertSee('Sin pagos registrados')
            ->assertViewHas('paidTotal', 0.0)->assertViewHas('amountDue', 0)->assertViewHas('availableTotal', 0);
        $payment = Collection::factory()->create(['propietario_id' => $owner->id]);
        $page = Livewire::test(ListMyCollections::class)->mountTableAction('detail', $payment)
            ->assertSet('mountedActions.0.name', 'detail');
        $this->assertStringNotContainsString('aplicaciones', $page->instance()->getMountedAction()->getModalContent()->render());
    }

    public function test_csv_is_scoped_filtered_and_neutralizes_spreadsheet_formulas(): void
    {
        [$user, $owner] = $this->createOwner();
        Collection::factory()->state(['amount' => 10000])->partiallyApplied()->create(['propietario_id' => $owner->id, 'reference' => '=MI-FORMULA']);
        Collection::factory()->fullyApplied()->create(['propietario_id' => $owner->id, 'reference' => 'OTRO-PAGO']);
        Collection::factory()->create(['reference' => 'REFERENCIA-PRIVADA']);
        $this->actingAs($user);
        $page = Livewire::test(ListMyCollections::class)->set('activeTab', 'registered')->searchTable('MI-FORMULA');
        $csv = TestResponse::fromBaseResponse($page->instance()->exportCsv())->streamedContent();
        $this->assertStringContainsString("'=MI-FORMULA", $csv);
        $this->assertStringContainsString('10000', $csv);
        $this->assertStringNotContainsString('Aplicado', $csv);
        $this->assertStringNotContainsString('Sin aplicar', $csv);
        $this->assertStringNotContainsString('OTRO-PAGO', $csv);
        $this->assertStringNotContainsString('REFERENCIA-PRIVADA', $csv);
        $page->call('exportCsv')->assertFileDownloaded('mis-pagos.csv');
    }

    public function test_scope_only_returns_authenticated_owner_collections(): void
    {
        [$user, $owner] = $this->createOwner();
        [, $otherOwner] = $this->createOwner();

        Collection::factory()->count(2)->create(['propietario_id' => $owner->id]);
        Collection::factory()->count(3)->create(['propietario_id' => $otherOwner->id]);

        $this->actingAs($user);

        $this->assertSame(2, MyCollectionsResource::getEloquentQuery()->count());
    }

    public function test_scope_returns_empty_query_for_user_without_propietario(): void
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $this->actingAs($user);

        $this->assertSame(0, MyCollectionsResource::getEloquentQuery()->count());
    }

    public function test_owner_can_submit_payments_but_cannot_edit_or_delete_approved_payments(): void
    {
        [$user, $owner] = $this->createOwner();
        $payment = Collection::factory()->create(['propietario_id' => $owner->id]);

        $this->actingAs($user);

        $this->assertTrue(MyCollectionsResource::canCreate());
        $this->assertFalse(MyCollectionsResource::canEdit($payment));
        $this->assertFalse(MyCollectionsResource::canDelete($payment));
    }

    public function test_owner_can_delete_own_pending_and_rejected_payments_from_history(): void
    {
        [$user, $owner] = $this->createOwner();
        $pending = Collection::factory()->submittedByOwner()->create(['propietario_id' => $owner->id]);
        $rejected = Collection::factory()->rejected()->create(['propietario_id' => $owner->id]);
        $this->actingAs($user);

        foreach ([$pending, $rejected] as $payment) {
            $this->assertTrue(MyCollectionsResource::canDelete($payment));
            $this->assertFalse(MyCollectionsResource::canEdit($payment));

            Livewire::test(ListMyCollections::class)
                ->assertTableActionVisible('delete', $payment)
                ->callTableAction('delete', $payment)
                ->assertHasNoErrors();

            $this->assertModelMissing($payment);
        }
    }

    public function test_owner_can_delete_pending_payment_from_detail(): void
    {
        [$user, $owner] = $this->createOwner();
        $payment = Collection::factory()->submittedByOwner()->create(['propietario_id' => $owner->id]);
        $this->actingAs($user);

        Livewire::test(ViewCollection::class, ['record' => $payment->getRouteKey()])
            ->callAction('delete')
            ->assertHasNoErrors()
            ->assertRedirect(MyCollectionsResource::getUrl('index'));

        $this->assertModelMissing($payment);
    }

    public function test_owner_cannot_delete_approved_admin_created_cancelled_or_foreign_payments(): void
    {
        [$user, $owner] = $this->createOwner();
        $approved = Collection::factory()->submittedByOwner()->create(['propietario_id' => $owner->id]);
        $approved->update(['confirmation_status' => CollectionConfirmationStatus::Confirmed]);
        $adminCreated = Collection::factory()->pendingConfirmation()->create(['propietario_id' => $owner->id]);
        $cancelled = Collection::factory()->submittedByOwner()->cancelled()->create(['propietario_id' => $owner->id]);
        $other = Collection::factory()->submittedByOwner()->create();
        $this->actingAs($user);

        foreach ([$approved, $adminCreated, $cancelled, $other] as $payment) {
            $this->assertFalse(MyCollectionsResource::canDelete($payment));

            try {
                app(OwnerCollectionService::class)->delete($payment, $user);
                $this->fail('Se permitió eliminar un pago protegido.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('payment', $exception->errors());
            }

            $this->assertModelExists($payment);
        }

        Livewire::test(ListMyCollections::class)
            ->assertTableActionHidden('delete', $approved)
            ->assertTableActionHidden('delete', $adminCreated)
            ->assertTableActionHidden('delete', $cancelled)
            ->assertCanNotSeeTableRecords([$other]);
        $this->assertModelExists($approved);
        $this->assertModelExists($other);
    }

    public function test_deletion_rechecks_approval_after_confirmation_modal_was_opened(): void
    {
        [$user, $owner] = $this->createOwner();
        $payment = Collection::factory()->submittedByOwner()->create(['propietario_id' => $owner->id]);
        $this->actingAs($user);
        $page = Livewire::test(ListMyCollections::class)->mountTableAction('delete', $payment);

        $payment->update(['confirmation_status' => CollectionConfirmationStatus::Confirmed]);
        $page->callMountedTableAction();

        $this->assertModelExists($payment);
        $this->assertSame(CollectionConfirmationStatus::Confirmed, $payment->fresh()->confirmation_status);
    }

    public function test_service_reloads_payment_before_deleting_and_rejects_applied_payments(): void
    {
        [$user, $owner] = $this->createOwner();
        $payment = Collection::factory()->submittedByOwner()->create(['propietario_id' => $owner->id]);
        $stalePayment = $payment->fresh();
        $payment->update(['confirmation_status' => CollectionConfirmationStatus::Confirmed]);

        try {
            app(OwnerCollectionService::class)->delete($stalePayment, $user);
            $this->fail('Se eliminó un pago aprobado usando un estado anterior.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertModelExists($payment);

        $applied = Collection::factory()->submittedByOwner()->partiallyApplied()->create(['propietario_id' => $owner->id]);
        $this->expectException(ValidationException::class);
        app(OwnerCollectionService::class)->delete($applied, $user);
    }

    public function test_owner_cannot_delete_payment_with_allocations_even_if_totals_are_zero(): void
    {
        [$user, $owner] = $this->createOwner();
        $payment = Collection::factory()->submittedByOwner()->create(['propietario_id' => $owner->id, 'amount' => 10000]);
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 10000]);
        $allocation = CollectionAllocation::factory()->create([
            'collection_id' => $payment->id,
            'partner_charge_id' => $charge->id,
            'amount' => 1000,
        ]);
        $this->actingAs($user);

        $this->assertFalse(MyCollectionsResource::canDelete($payment));

        try {
            app(OwnerCollectionService::class)->delete($payment, $user);
            $this->fail('Se permitió eliminar un pago con aplicaciones.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertModelExists($payment);
        $this->assertModelExists($allocation);
        $this->assertSame('0.00', $charge->fresh()->paid_amount);
    }

    public function test_can_view_only_own_payment(): void
    {
        [$user, $owner] = $this->createOwner();
        [, $otherOwner] = $this->createOwner();

        $own = Collection::factory()->create(['propietario_id' => $owner->id]);
        $other = Collection::factory()->create(['propietario_id' => $otherOwner->id]);

        $this->actingAs($user);

        $this->assertTrue(MyCollectionsResource::canView($own));
        $this->assertFalse(MyCollectionsResource::canView($other));
    }

    public function test_collection_method_label_mapping_is_correct(): void
    {
        $this->assertSame('Efectivo', MyCollectionsResource::paymentMethodLabel(CollectionMethod::Efectivo));
        $this->assertSame('Transferencia', MyCollectionsResource::paymentMethodLabel(CollectionMethod::Transferencia));
        $this->assertSame('Cheque', MyCollectionsResource::paymentMethodLabel(CollectionMethod::Cheque));
        $this->assertSame('Otro', MyCollectionsResource::paymentMethodLabel(CollectionMethod::Otro));
    }

    public function test_status_label_mapping_is_correct(): void
    {
        $this->assertSame('Registrado', MyCollectionsResource::statusLabel(CollectionStatus::PendingApplication));
        $this->assertSame('Registrado', MyCollectionsResource::statusLabel(CollectionStatus::PartiallyApplied));
        $this->assertSame('Registrado', MyCollectionsResource::statusLabel(CollectionStatus::FullyApplied));
        $this->assertSame('Cancelado', MyCollectionsResource::statusLabel(CollectionStatus::Cancelled));
    }

    public function test_status_color_mapping_is_correct(): void
    {
        $this->assertSame('success', MyCollectionsResource::statusColor(CollectionStatus::PendingApplication));
        $this->assertSame('success', MyCollectionsResource::statusColor(CollectionStatus::PartiallyApplied));
        $this->assertSame('success', MyCollectionsResource::statusColor(CollectionStatus::FullyApplied));
        $this->assertSame('danger', MyCollectionsResource::statusColor(CollectionStatus::Cancelled));
    }

    public function test_quick_filter_conditions_last_month_and_year_can_be_applied(): void
    {
        [$user, $owner] = $this->createOwner();

        Collection::factory()->create(['propietario_id' => $owner->id, 'collection_date' => now()->subDays(15)->toDateString()]);
        Collection::factory()->create(['propietario_id' => $owner->id, 'collection_date' => now()->subYears(2)->toDateString()]);

        $this->actingAs($user);

        $lastMonth = MyCollectionsResource::getEloquentQuery()
            ->whereDate('collection_date', '>=', now()->subMonthNoOverflow()->startOfDay()->toDateString())
            ->count();
        $thisYear = MyCollectionsResource::getEloquentQuery()
            ->whereYear('collection_date', now()->year)
            ->count();

        $this->assertSame(1, $lastMonth);
        $this->assertSame(1, $thisYear);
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
}
