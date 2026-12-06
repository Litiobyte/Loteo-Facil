<?php

namespace Tests\Feature;

use App\Domain\Balances\Services\CashBalanceService;
use App\Domain\Expenses\Services\ExpenseFundingPaymentService;
use App\Filament\Admin\Resources\ExpenseFundingPayments\ExpenseFundingPaymentResource;
use App\Filament\Admin\Resources\ExpenseFundingPayments\Pages\ListExpenseFundingPayments;
use App\Filament\Admin\Resources\ExpenseFundingPayments\Pages\ViewExpenseFundingPayment;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ViewExpense;
use App\Filament\Admin\Resources\ExpenseResource\RelationManagers\FundingCollectionsRelationManager;
use App\Jobs\PurgeDetachedDocument;
use App\Models\Document;
use App\Models\Documentable;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\User;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DeleteVoidedExpenseFundingPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('admin', 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create()->assignRole('super_admin'));
        Bus::fake([PurgeDetachedDocument::class]);
    }

    public function test_deletion_removes_exclusive_attachments_without_changing_cash_or_expense_totals(): void
    {
        Storage::fake('documents');
        $expense = Expense::factory()->distributed()->create(['amount' => 100000, 'funded_amount' => 0]);
        $service = app(ExpenseFundingPaymentService::class);
        $payment = $service->register($expense, 50000, today()->toDateString(), allowNegativeCash: true);
        $active = $service->register($expense, 10000, today()->toDateString(), allowNegativeCash: true);
        $type = DocumentType::create(['name' => 'Comprobante', 'default_visibility' => 'admin']);
        $type->modules()->create(['module_key' => 'finanzas']);
        $document = Document::create([
            'document_type_id' => $type->id, 'original_name' => 'comprobante.pdf',
            'stored_name' => 'comprobante.pdf', 'disk' => 'documents',
            'file_path' => 'comprobante.pdf', 'mime_type' => 'application/pdf',
            'file_size' => 14, 'uploaded_by' => auth()->id(), 'visibility' => 'admin',
        ]);
        Storage::disk('documents')->put($document->file_path, "%PDF-1.4\nfile");
        $link = Documentable::create([
            'document_id' => $document->id, 'documentable_type' => $payment->getMorphClass(),
            'documentable_id' => $payment->id,
        ]);
        $service->void($payment, 'Error de digitación');
        $before = $expense->fresh()->getAttributes();
        $cashBefore = app(CashBalanceService::class)->getAvailableCash();

        $this->assertTrue($service->delete($payment));

        $this->assertModelMissing($payment);
        $this->assertModelExists($active);
        $this->assertSame($before, $expense->fresh()->getAttributes());
        $this->assertSame($cashBefore, app(CashBalanceService::class)->getAvailableCash());
        $this->assertModelMissing($link);
        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($document->file_path);
        Bus::assertDispatched(PurgeDetachedDocument::class, fn (PurgeDetachedDocument $job): bool => $job->documentId === $document->id && $job->afterCommit === true);
    }

    public function test_super_admin_cannot_delete_active_egress(): void
    {
        $payment = ExpenseFundingPayment::factory()->create();
        $this->assertFalse(ExpenseFundingPaymentResource::canDelete($payment));
        Livewire::test(ListExpenseFundingPayments::class)->assertTableActionHidden('delete', $payment);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Debe anular el egreso antes de eliminarlo.');
        app(ExpenseFundingPaymentService::class)->delete($payment);
    }

    public function test_admin_cannot_delete_even_a_voided_egress(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $this->assertFalse(ExpenseFundingPaymentResource::canDelete($payment));
        Livewire::test(ListExpenseFundingPayments::class)->assertTableActionHidden('delete', $payment);

        $this->expectException(AuthorizationException::class);
        app(ExpenseFundingPaymentService::class)->delete($payment);
    }

    public function test_super_admin_can_delete_voided_egress_from_list(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();

        Livewire::test(ListExpenseFundingPayments::class)
            ->assertTableActionVisible('delete', $payment)
            ->callTableAction('delete', $payment)
            ->assertNotified('Egreso eliminado correctamente');

        $this->assertModelMissing($payment);
    }

    public function test_super_admin_can_delete_voided_egress_from_expense(): void
    {
        $expense = Expense::factory()->distributed()->create();
        $payment = ExpenseFundingPayment::factory()->voided()->create(['expense_id' => $expense->id]);

        Livewire::test(FundingCollectionsRelationManager::class, [
            'ownerRecord' => $expense,
            'pageClass' => ViewExpense::class,
        ])
            ->callTableAction('delete', $payment)
            ->assertNotified('Egreso eliminado correctamente');

        $this->assertModelMissing($payment);
    }

    public function test_super_admin_can_delete_voided_egress_from_detail(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();

        Livewire::test(ViewExpenseFundingPayment::class, ['record' => $payment->id])
            ->callAction('delete')
            ->assertRedirect(ExpenseFundingPaymentResource::getUrl());

        $this->assertModelMissing($payment);
    }

    public function test_permission_is_checked_again_after_action_is_mounted(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $page = Livewire::test(ListExpenseFundingPayments::class)->mountTableAction('delete', $payment);
        auth()->user()->removeRole('super_admin')->assignRole('admin');

        $page->callMountedAction();

        $this->assertModelExists($payment);
    }

    public function test_service_rechecks_persisted_void_status_before_deleting(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        ExpenseFundingPayment::query()->whereKey($payment->id)->update(['is_void' => false]);

        try {
            app(ExpenseFundingPaymentService::class)->delete($payment);
            $this->fail('No se debe eliminar un egreso vigente.');
        } catch (DomainException $exception) {
            $this->assertSame('Debe anular el egreso antes de eliminarlo.', $exception->getMessage());
        }

        $this->assertModelExists($payment);
    }

    public function test_guest_cannot_delete_voided_egress(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        auth()->logout();

        $this->expectException(AuthorizationException::class);
        app(ExpenseFundingPaymentService::class)->delete($payment);
    }

    public function test_shared_attachment_is_preserved_for_the_other_record(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $otherPayment = ExpenseFundingPayment::factory()->create();
        $document = $this->attachDocument($payment);
        $otherLink = Documentable::create([
            'document_id' => $document->id, 'documentable_type' => $otherPayment->getMorphClass(),
            'documentable_id' => $otherPayment->id,
        ]);

        app(ExpenseFundingPaymentService::class)->delete($payment);

        $this->assertModelMissing($payment);
        $this->assertModelExists($document);
        $this->assertFalse($document->fresh()->trashed());
        $this->assertModelExists($otherLink);
        $this->assertSame(1, $document->links()->count());
        Bus::assertNotDispatched(PurgeDetachedDocument::class);
    }

    public function test_attachment_failure_rolls_back_egress_and_attachment_deletion(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $exclusive = $this->attachDocument($payment);
        $shared = $this->attachDocument($payment);
        $shared->update(['visibility' => 'community']);
        $otherPayment = ExpenseFundingPayment::factory()->create();
        Documentable::create([
            'document_id' => $shared->id, 'documentable_type' => $otherPayment->getMorphClass(),
            'documentable_id' => $otherPayment->id,
        ]);

        try {
            app(ExpenseFundingPaymentService::class)->delete($payment);
            $this->fail('Se deben respetar las restricciones documentales.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }

        $this->assertModelExists($payment);
        $this->assertFalse($exclusive->fresh()->trashed());
        $this->assertSame(1, $exclusive->links()->count());
        $this->assertSame(2, $shared->links()->count());
    }

    private function attachDocument(ExpenseFundingPayment $payment): Document
    {
        $type = DocumentType::create(['name' => fake()->unique()->word(), 'default_visibility' => 'admin']);
        $document = Document::create([
            'document_type_id' => $type->id, 'original_name' => 'comprobante.pdf',
            'stored_name' => 'comprobante.pdf', 'disk' => 'documents',
            'file_path' => 'comprobante.pdf', 'mime_type' => 'application/pdf',
            'file_size' => 14, 'uploaded_by' => auth()->id(), 'visibility' => 'admin',
        ]);
        Documentable::create([
            'document_id' => $document->id, 'documentable_type' => $payment->getMorphClass(),
            'documentable_id' => $payment->id,
        ]);

        return $document;
    }
}
