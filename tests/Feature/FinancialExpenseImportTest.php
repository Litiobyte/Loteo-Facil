<?php

namespace Tests\Feature;

use App\Domain\Accounting\Services\MonthlyClosingService;
use App\Domain\Balances\Services\PartnerBalanceService;
use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Collections\Services\CollectionApplicationService;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ChargeGenerationService;
use App\Domain\Expenses\Services\ExpenseDistributionReversalService;
use App\Domain\Imports\Services\FinancialExpenseImportService;
use App\Domain\Imports\Services\FinancialImportService;
use App\Domain\Imports\Services\HistoricalOpeningService;
use App\Domain\Statements\Services\PartnerStatementService;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Admin\Resources\ExpenseResource\Pages\EditExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Models\Collection;
use App\Models\DataImport;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\HistoricalAdjustment;
use App\Models\HistoricalExternalIdentity;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FinancialExpenseImportTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Propietario $owner;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super_admin', 'web');
        $this->actor = User::factory()->create();
        $this->actor->assignRole('super_admin');
        $this->owner = Propietario::factory()->create();
        $this->category = ExpenseCategory::factory()->create();
    }

    private function row(array $overrides = []): array
    {
        return array_replace([
            'source' => 'ledger', 'movement_type' => 'expense', 'external_id' => 'E1',
            'title' => 'Gasto histórico', 'expense_category_id' => $this->category->id,
            'expense_date' => '2020-01-10', 'due_date' => '2020-02-10',
            'amount' => '100,00', 'distribution_type' => 'equal_by_partner', 'mode' => 'register_only',
        ], $overrides);
    }

    private function batch(array $rows): DataImport
    {
        $batch = DataImport::query()->create([
            'type' => 'financial', 'community_setting_id' => 1, 'user_id' => $this->actor->id,
            'original_name' => 'expenses.csv', 'path' => 'unused', 'headers' => [], 'status' => 'preview', 'total' => count($rows),
        ]);
        foreach ($rows as $index => $row) {
            $batch->rows()->create(['number' => $index + 2, 'raw' => [], 'data' => $row]);
        }

        return $batch;
    }

    public function test_register_only_has_no_charges_cash_or_recurrence(): void
    {
        $result = app(FinancialImportService::class)->execute($this->batch([$this->row(['is_recurring' => true])]), $this->actor);
        $this->assertTrue($result['committed']);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('partner_charges', 0);
        $this->assertDatabaseCount('collections', 0);
        $this->assertFalse(Expense::query()->firstOrFail()->is_recurring);
    }

    public function test_orphaned_expense_identity_is_reused_and_reimport_remains_idempotent(): void
    {
        $service = app(FinancialImportService::class);
        $data = $this->row();
        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $identity = HistoricalExternalIdentity::query()->sole();
        $oldId = $identity->identifiable_id;
        DB::table('expenses')->where('id', $oldId)->delete();

        $result = $service->execute($this->batch([$data]), $this->actor);
        $this->assertTrue($result['committed']);
        $this->assertSame('created', $result['rows'][0]['status']);
        $this->assertStringContainsString('reparado', $result['rows'][0]['message']);
        $this->assertNotEquals($oldId, $identity->fresh()->identifiable_id);
        $this->assertSame(Expense::query()->sole()->id, (int) $identity->fresh()->identifiable_id);
        $this->assertDatabaseCount('historical_external_identities', 1);
        $this->assertSame('skipped', $service->execute($this->batch([$data]), $this->actor)['rows'][0]['status']);
        $this->assertDatabaseCount('expenses', 1);

        $result = $service->execute($this->batch([$this->row(['amount' => '101'])]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertSame('conflict', $result['rows'][0]['status']);
        $this->assertSame('100.00', Expense::query()->sole()->amount);
    }

    public function test_legacy_orphaned_explicit_charge_identities_are_repaired_atomically(): void
    {
        $service = app(FinancialImportService::class);
        $data = $this->row(['mode' => 'explicit', 'charges' => [
            ['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100'],
        ]]);
        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $identities = HistoricalExternalIdentity::query()->orderBy('id')->get();
        DB::table('partner_charges')->delete();
        DB::table('expenses')->delete();

        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $this->assertSame($identities->modelKeys(), HistoricalExternalIdentity::query()->orderBy('id')->get()->modelKeys());
        foreach (HistoricalExternalIdentity::query()->get() as $identity) {
            $this->assertNotNull($identity->identifiable);
        }
        $this->assertSame('skipped', $service->execute($this->batch([$data]), $this->actor)['rows'][0]['status']);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('partner_charges', 1);
    }

    public function test_orphan_repair_rolls_back_if_a_later_row_conflicts(): void
    {
        $service = app(FinancialImportService::class);
        $data = $this->row(['mode' => 'explicit', 'charges' => [
            ['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100'],
        ]]);
        $this->assertTrue($service->execute($this->batch([$data, $this->row(['external_id' => 'E2'])]), $this->actor)['committed']);
        $identity = HistoricalExternalIdentity::query()->where('external_id', 'E1')->sole();
        $chargeIdentity = HistoricalExternalIdentity::query()->where('external_id', 'C1')->sole();
        $oldId = $identity->identifiable_id;
        $oldChargeId = $chargeIdentity->identifiable_id;
        DB::table('partner_charges')->delete();
        DB::table('expenses')->where('id', $oldId)->delete();

        $result = $service->execute($this->batch([$data, $this->row(['external_id' => 'E2', 'amount' => '101'])]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertSame(['failed', 'conflict'], array_column($result['rows'], 'status'));
        $this->assertEquals($oldId, $identity->fresh()->identifiable_id);
        $this->assertEquals($oldChargeId, $chargeIdentity->fresh()->identifiable_id);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('partner_charges', 0);
        $this->assertDatabaseCount('historical_external_identities', 3);
    }

    public function test_orphan_repair_never_takes_an_existing_charge_identity(): void
    {
        $service = app(FinancialImportService::class);
        $data = $this->row(['mode' => 'explicit', 'charges' => [
            ['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100'],
        ]]);
        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $expenseIdentity = HistoricalExternalIdentity::query()->where('movement_type', 'expense')->sole();
        $chargeIdentity = HistoricalExternalIdentity::query()->where('movement_type', 'expense_charge')->sole();
        $other = Expense::factory()->create();
        DB::table('partner_charges')->update(['expense_id' => $other->id]);
        DB::table('expenses')->where('id', $expenseIdentity->identifiable_id)->delete();
        $oldChargeId = $chargeIdentity->identifiable_id;

        $result = $service->execute($this->batch([$data]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertSame('conflict', $result['rows'][0]['status']);
        $this->assertEquals($oldChargeId, $chargeIdentity->fresh()->identifiable_id);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('partner_charges', 1);
    }

    public function test_incompatible_identity_type_is_not_repaired(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $identity = HistoricalExternalIdentity::query()->sole();
        $identity->update(['identifiable_type' => (new PartnerCharge)->getMorphClass()]);

        $result = $service->execute($this->batch([$this->row()]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertSame('conflict', $result['rows'][0]['status']);
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_orphan_repair_is_blocked_by_closed_expense_period(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $identity = HistoricalExternalIdentity::query()->sole();
        DB::table('expenses')->delete();
        app(MonthlyClosingService::class)->closePeriod(2020, 1);

        $result = $service->execute($this->batch([$this->row()]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertStringContainsString('cerrado', $result['rows'][0]['message']);
        $this->assertModelExists($identity);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_orphan_repair_is_blocked_by_closed_charge_period(): void
    {
        $service = app(FinancialImportService::class);
        $data = $this->row(['mode' => 'explicit', 'charges' => [
            ['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100'],
        ]]);
        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        DB::table('partner_charges')->delete();
        DB::table('expenses')->delete();
        app(MonthlyClosingService::class)->closePeriod(2020, 2);

        $result = $service->execute($this->batch([$data]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertStringContainsString('cerrado', $result['rows'][0]['message']);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('partner_charges', 0);
        $this->assertDatabaseCount('historical_external_identities', 2);
    }

    public function test_normal_deletion_cleans_identity_and_allows_reimport(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $this->assertTrue(Expense::query()->sole()->delete());
        $this->assertDatabaseCount('historical_external_identities', 0);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('historical_external_identities', 1);
    }

    public function test_normal_deletion_preserves_expense_and_identity_in_closed_period(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        app(MonthlyClosingService::class)->closePeriod(2020, 1);
        try {
            Expense::query()->sole()->delete();
            $this->fail('Se debe proteger el período cerrado.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('cerrado', $exception->getMessage());
        }
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('historical_external_identities', 1);
    }

    public function test_deletion_failure_rolls_back_expense_and_identity(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $event = 'eloquent.deleted: '.Expense::class;
        Event::listen($event, function (): void {
            throw new DomainException('Fallo posterior a la eliminación.');
        });
        try {
            Expense::query()->sole()->delete();
            $this->fail('Se esperaba el fallo de eliminación.');
        } catch (DomainException $exception) {
            $this->assertSame('Fallo posterior a la eliminación.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('historical_external_identities', 1);
    }

    public function test_deletion_cannot_cascade_imported_charges(): void
    {
        $data = $this->row(['mode' => 'explicit', 'charges' => [
            ['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100'],
        ]]);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$data]), $this->actor)['committed']);
        try {
            Expense::query()->sole()->delete();
            $this->fail('No debe eliminar cobros importados.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('sin cobros', $exception->getMessage());
        }
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('partner_charges', 1);
        $this->assertDatabaseCount('historical_external_identities', 2);
    }

    public function test_existing_expense_hidden_by_a_scope_is_not_recreated(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $identity = HistoricalExternalIdentity::query()->sole();
        $scopes = Expense::getAllGlobalScopes();
        Expense::addGlobalScope('hidden', fn (Builder $query) => $query->whereRaw('1 = 0'));
        try {
            $result = $service->execute($this->batch([$this->row()]), $this->actor);
            $this->assertFalse($result['committed']);
            $this->assertSame('conflict', $result['rows'][0]['status']);
        } finally {
            Expense::setAllGlobalScopes($scopes);
        }
        $this->assertSame(Expense::query()->sole()->id, (int) $identity->fresh()->identifiable_id);
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_duplicate_orphan_identity_in_same_batch_is_rejected_without_repair(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $identity = HistoricalExternalIdentity::query()->sole();
        $oldId = $identity->identifiable_id;
        DB::table('expenses')->delete();
        $result = $service->execute($this->batch([$this->row(), $this->row()]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertEquals($oldId, $identity->fresh()->identifiable_id);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('historical_external_identities', 1);
    }

    public function test_generated_charge_identities_can_be_repaired_without_duplicate_charges(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $service = app(FinancialImportService::class);
        $data = $this->row(['mode' => 'distribute', 'distribuir_con_datos_actuales' => 'sí']);
        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $snapshot = PartnerCharge::query()->sole()->distribution_snapshot;
        DB::table('partner_charges')->delete();
        DB::table('expenses')->delete();

        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $snapshot['expense_id'] = Expense::query()->sole()->id;
        $this->assertSame($snapshot, PartnerCharge::query()->sole()->distribution_snapshot);
        $this->assertSame('skipped', $service->execute($this->batch([$data]), $this->actor)['rows'][0]['status']);
        $this->assertDatabaseCount('partner_charges', 1);
        $this->assertDatabaseCount('historical_external_identities', 2);
    }

    public function test_repair_requires_super_admin(): void
    {
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $identity = HistoricalExternalIdentity::query()->sole();
        DB::table('expenses')->delete();
        $this->expectException(HttpException::class);
        app(FinancialExpenseImportService::class)->recreateIfOrphaned($identity, $this->row(), User::factory()->create(), '1');
    }

    public function test_category_is_resolved_by_flexible_name(): void
    {
        $accounting = ExpenseCategory::factory()->create(['name' => 'Contabilidad', 'is_active' => true]);
        ExpenseCategory::factory()->create(['name' => 'Mantención', 'is_active' => true]);
        $data = $this->row(['expense_category_id' => 'contador']);
        $result = app(FinancialImportService::class)->execute($this->batch([$data]), $this->actor);
        $this->assertTrue($result['committed']);
        $this->assertSame($accounting->id, Expense::query()->firstOrFail()->expense_category_id);
    }

    public function test_unknown_category_fails_listing_available_names(): void
    {
        ExpenseCategory::factory()->create(['name' => 'Contabilidad', 'is_active' => true]);
        try {
            app(FinancialExpenseImportService::class)->normalize($this->row(['expense_category_id' => 'Categoría inexistente']));
            $this->fail('Se esperaba DomainException.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('no reconocida', $exception->getMessage());
            $this->assertStringContainsString('Contabilidad', $exception->getMessage());
        }
    }

    public function test_explicit_charges_are_exact_idempotent_and_historical(): void
    {
        $data = $this->row(['mode' => 'explicit', 'charges' => [['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '75,50']]]);
        $service = app(FinancialImportService::class);
        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $charge = PartnerCharge::query()->firstOrFail();
        $this->assertSame('75.50', $charge->amount);
        $this->assertSame('0.00', $charge->paid_amount);
        $this->assertSame('2020-02-10', $charge->imputation_date->toDateString());
        $timeline = app(PartnerStatementService::class)->getMovementTimeline($this->owner, Carbon::parse('2020-02-01'), Carbon::parse('2020-02-29'));
        $this->assertSame('2020-02-10', $timeline->first()['date']->toDateString());
        $this->assertSame('skipped', $service->execute($this->batch([$data]), $this->actor)['rows'][0]['status']);
        $changed = $data;
        $changed['amount'] = '101,00';
        $result = $service->execute($this->batch([$changed]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertSame('conflict', $result['rows'][0]['status']);
        $this->assertDatabaseCount('partner_charges', 1);
    }

    public function test_distribution_requires_confirmation_and_preserves_snapshot(): void
    {
        $service = app(FinancialImportService::class);
        $data = $this->row(['mode' => 'distribute']);
        $result = $service->execute($this->batch([$data]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertStringContainsString('cobros explícitos', $result['rows'][0]['message']);
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $data['distribuir_con_datos_actuales'] = 'sí';
        $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed']);
        $charge = PartnerCharge::query()->firstOrFail();
        $this->assertNotEmpty($charge->distribution_snapshot);
        $this->assertSame('2020-02-10', $charge->imputation_date->toDateString());
        $this->assertSame('skipped', $service->execute($this->batch([$data]), $this->actor)['rows'][0]['status']);
        $this->assertDatabaseCount('partner_charges', 1);
    }

    public function test_distribution_confirmation_accepts_truthy_synonyms(): void
    {
        $service = app(FinancialImportService::class);
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        foreach (['true', 'TRUE', 'verdadero', '1', 'yes', 'on', 'si', 'sí'] as $confirmation) {
            $data = $this->row([
                'mode' => 'distribute',
                'distribuir_con_datos_actuales' => $confirmation,
                'external_id' => 'E-'.$confirmation,
            ]);
            $this->assertTrue($service->execute($this->batch([$data]), $this->actor)['committed'], $confirmation);
        }
    }

    public function test_closed_expense_or_charge_period_rejects_batch(): void
    {
        app(MonthlyClosingService::class)->closePeriod(2020, 2);
        $result = app(FinancialImportService::class)->execute($this->batch([
            $this->row(), $this->row(['external_id' => 'E2', 'mode' => 'explicit', 'charges' => [['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100']]]),
        ]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('historical_external_identities', 0);
    }

    public function test_duplicate_charge_identity_rolls_back_batch_and_persists_conflict(): void
    {
        $service = app(FinancialImportService::class);
        $first = $this->row(['mode' => 'explicit', 'charges' => [['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100']]]);
        $this->assertTrue($service->execute($this->batch([$first]), $this->actor)['committed']);
        $batch = $this->batch([$this->row(['external_id' => 'E2']), array_replace($first, ['external_id' => 'E3'])]);
        $result = $service->execute($batch, $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertSame(['failed', 'conflict'], array_column($result['rows'], 'status'));
        $this->assertSame(['failed', 'conflict'], $batch->rows()->orderBy('number')->pluck('result')->all());
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('partner_charges', 1);
        $this->assertDatabaseCount('historical_external_identities', 2);
    }

    public function test_imported_charge_status_follows_partial_and_exact_applications(): void
    {
        $data = $this->row(['mode' => 'explicit', 'charges' => [['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100']]]);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$data]), $this->actor)['committed']);
        $charge = PartnerCharge::query()->firstOrFail();
        $this->assertSame(ChargeStatus::Pending, $charge->status);
        $payment = Collection::factory()->create(['propietario_id' => $this->owner->id, 'amount' => 40, 'applied_amount' => 0, 'unapplied_amount' => 40]);
        app(CollectionApplicationService::class)->applyCollectionAutomatically($payment);
        $this->assertSame(ChargeStatus::Partial, $charge->fresh()->status);
        $payment = Collection::factory()->create(['propietario_id' => $this->owner->id, 'amount' => 60, 'applied_amount' => 0, 'unapplied_amount' => 60]);
        app(CollectionApplicationService::class)->applyCollectionAutomatically($payment);
        $this->assertSame(ChargeStatus::Paid, $charge->fresh()->status);
    }

    public function test_closed_expense_date_and_excess_charges_are_rejected(): void
    {
        app(MonthlyClosingService::class)->closePeriod(2020, 1);
        $service = app(FinancialImportService::class);
        $result = $service->execute($this->batch([$this->row()]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertStringContainsString('cerrado', $result['rows'][0]['message']);
        $result = $service->execute($this->batch([$this->row(['expense_date' => '2020-03-01', 'due_date' => null, 'mode' => 'explicit', 'charges' => [['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '101']]])]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertStringContainsString('exceden', $result['rows'][0]['message']);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_opening_cutoff_prevents_backdated_charges_and_rolls_back_expense(): void
    {
        app(HistoricalOpeningService::class)->create($this->owner, $this->actor, '50.00', '2020-02-10', ['source' => 'opening']);
        $data = $this->row(['mode' => 'explicit', 'charges' => [['external_id' => 'C1', 'propietario_id' => $this->owner->id, 'amount' => '100']]]);
        $result = app(FinancialImportService::class)->execute($this->batch([$data]), $this->actor);
        $this->assertFalse($result['committed']);
        $this->assertStringContainsString('corte', $result['rows'][0]['message']);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('historical_external_identities', 0);
    }

    public function test_non_super_admin_cannot_import_expenses(): void
    {
        $this->expectException(HttpException::class);
        app(FinancialImportService::class)->execute($this->batch([$this->row()]), User::factory()->create());
    }

    public function test_direct_expense_service_requires_super_admin(): void
    {
        $this->expectException(HttpException::class);
        app(FinancialExpenseImportService::class)->create($this->row(), User::factory()->create(), '1');
    }

    public function test_closing_never_distributes_register_only_expense_over_debit_or_credit_openings(): void
    {
        $creditOwner = Propietario::factory()->create();
        foreach ([$this->owner, $creditOwner] as $owner) {
            $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
            $owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        }
        $openings = app(HistoricalOpeningService::class);
        $openings->create($this->owner, $this->actor, '50.00', '2020-03-01', ['source' => 'opening']);
        $openings->create($creditOwner, $this->actor, '-30.00', '2020-03-01', ['source' => 'opening']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);

        app(MonthlyClosingService::class)->closePeriod(2020, 4, $this->actor->id);
        $expense = Expense::query()->firstOrFail();
        $this->assertTrue($expense->historical_distribution_blocked);
        $this->assertSame(0, $expense->charges()->count());
        $this->assertSame(50.0, app(PartnerBalanceService::class)->getPendingBalance($this->owner));
        $this->assertSame(30.0, app(PartnerBalanceService::class)->getCreditBalance($creditOwner));
        $this->assertSame('2020-03-01', PartnerCharge::query()->where('charge_type', 'opening_balance')->firstOrFail()->imputation_date->toDateString());
        $this->assertSame('2020-03-01', HistoricalAdjustment::query()->where('propietario_id', $creditOwner->id)->firstOrFail()->effective_date->toDateString());
    }

    public function test_later_distribution_requires_confirmation_and_creates_charge_identity(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $data = $this->row();
        $importer = app(FinancialImportService::class);
        $this->assertTrue($importer->execute($this->batch([$data]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();
        try {
            app(ChargeGenerationService::class)->generateChargesFromExpense($expense);
            $this->fail('El generador ordinario debe rechazar el gasto histórico.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('explícita', $exception->getMessage());
        }
        try {
            $expense->update(['amount' => '101.00']);
            $this->fail('El gasto histórico no puede modificarse por la vía ordinaria.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('operación histórica', $exception->getMessage());
        }
        $expense->refresh();
        try {
            app(FinancialExpenseImportService::class)->distributeRegisteredExpense($expense, $this->actor, false);
            $this->fail('Se requiere confirmación.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Confirme', $exception->getMessage());
        }
        app(FinancialExpenseImportService::class)->distributeRegisteredExpense($expense, $this->actor, true);
        $this->assertTrue($expense->fresh()->historical_distribution_blocked);
        $charge = $expense->charges()->firstOrFail();
        $this->assertSame('2020-02-10', $charge->imputation_date->toDateString());
        $this->assertNotEmpty($charge->distribution_snapshot);
        $this->assertDatabaseHas('historical_external_identities', ['movement_type' => 'expense_charge', 'identifiable_id' => $charge->id]);
        $this->assertSame('skipped', $importer->execute($this->batch([$data]), $this->actor)['rows'][0]['status']);
    }

    public function test_later_distribution_rejects_opening_cutoff_and_closed_charge_period(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        app(HistoricalOpeningService::class)->create($this->owner, $this->actor, '50.00', '2020-03-01', ['source' => 'opening']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();
        try {
            app(FinancialExpenseImportService::class)->distributeRegisteredExpense($expense, $this->actor, true);
            $this->fail('El corte de apertura debe impedir la distribución.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('corte', $exception->getMessage());
        }
        $this->assertTrue($expense->fresh()->historical_distribution_blocked);
        $this->assertSame(0, $expense->charges()->count());
        app(MonthlyClosingService::class)->closePeriod(2020, 2);
        $this->expectException(DomainException::class);
        app(FinancialExpenseImportService::class)->distributeRegisteredExpense($expense, $this->actor, true);
    }

    public function test_distribution_reversal_cycle_keeps_evidence_valid_and_allows_redistribution(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();

        $distribute = fn () => app(FinancialExpenseImportService::class)->distributeRegisteredExpense($expense, $this->actor, true);
        $reverse = fn () => app(ExpenseDistributionReversalService::class)->reverseDistribution($expense, $this->actor->id, true);

        $distribute();
        $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
        $firstChargeId = $expense->charges()->firstOrFail()->id;

        $reverse();
        $this->assertSame(ExpenseStatus::Registered, $expense->fresh()->status);
        $this->assertDatabaseMissing('partner_charges', ['id' => $firstChargeId]);
        $this->assertSame(0, HistoricalExternalIdentity::query()->where('movement_type', 'expense_charge')->count());
        $evidence = json_decode((string) $expense->fresh()->notes, true);
        $this->assertIsArray($evidence);
        $this->assertSame('register_only', $evidence['mode']);
        $this->assertCount(1, $evidence['reversal_audit']);
        $this->assertStringContainsString('Corrección histórica auditada', $evidence['reversal_audit'][0]);

        $distribute();
        $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
        $this->assertSame(1, $expense->fresh()->charges()->count());
        $this->assertNotSame($firstChargeId, $expense->charges()->firstOrFail()->id);
        $this->assertSame(1, HistoricalExternalIdentity::query()->where('movement_type', 'expense_charge')->count());

        $reverse();
        $evidence = json_decode((string) $expense->fresh()->notes, true);
        $this->assertIsArray($evidence);
        $this->assertCount(2, $evidence['reversal_audit']);

        $distribute();
        $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
        $this->assertSame(1, $expense->fresh()->charges()->count());
        $this->assertTrue($expense->fresh()->historical_distribution_blocked);
    }

    public function test_legacy_concatenated_audit_notes_are_tolerated_and_healed(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();
        Expense::query()->whereKey($expense->id)->update([
            'notes' => $expense->notes."\nCorrección histórica auditada el 2026-12-11 18:50:53 por usuario 1; cobros retirados: 1, 2, 3.",
        ]);
        $expense->refresh();
        $this->assertNull(json_decode((string) $expense->notes, true));

        app(FinancialExpenseImportService::class)->distributeRegisteredExpense($expense, $this->actor, true);

        $notes = json_decode((string) $expense->fresh()->notes, true);
        $this->assertIsArray($notes);
        $this->assertSame('register_only', $notes['mode']);
        $this->assertArrayHasKey('subsequent_distribution', $notes);
        $this->assertSame(1, $expense->fresh()->charges()->count());
    }

    public function test_ui_distribute_action_uses_authorized_path_for_blocked_expense(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $importer = app(FinancialImportService::class);
        $this->assertTrue($importer->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();
        $this->assertTrue($expense->historical_distribution_blocked);

        $this->actingAs($this->actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListExpenses::class)
            ->callTableAction('distribute_expense', $expense)
            ->assertHasNoTableActionErrors();

        $this->assertTrue($expense->fresh()->historical_distribution_blocked);
        $charge = $expense->charges()->firstOrFail();
        $this->assertSame('2020-02-10', $charge->imputation_date->toDateString());
        $this->assertNotEmpty($charge->distribution_snapshot);
    }

    public function test_ui_bulk_distribution_distributes_imported_historical_expense_for_super_admin(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $historical = Expense::query()->firstOrFail();
        $this->assertTrue($historical->historical_distribution_blocked);
        $ordinary = Expense::factory()->registered()->create([
            'distribution_type' => 'equal_by_partner',
        ]);

        $this->actingAs($this->actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListExpenses::class)
            ->callTableBulkAction('distribute_selected_expenses', [$historical, $ordinary])
            ->assertHasNoTableActionErrors()
            ->assertNotified('2 gastos distribuidos; 0 omitidos');

        $this->assertSame(ExpenseStatus::Distributed, $historical->fresh()->status);
        $this->assertTrue($historical->fresh()->historical_distribution_blocked);
        $charge = $historical->charges()->firstOrFail();
        $this->assertSame('2020-02-10', $charge->imputation_date->toDateString());
        $this->assertNotEmpty($charge->distribution_snapshot);
        $this->assertDatabaseHas('historical_external_identities', ['movement_type' => 'expense_charge', 'identifiable_id' => $charge->id]);

        $this->assertSame(ExpenseStatus::Distributed, $ordinary->fresh()->status);
        $this->assertSame(1, $ordinary->charges()->count());
    }

    public function test_ui_bulk_distribution_omits_imported_historical_expense_for_non_super_admin(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $historical = Expense::query()->firstOrFail();

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListExpenses::class)
            ->callTableBulkAction('distribute_selected_expenses', [$historical])
            ->assertHasNoTableActionErrors()
            ->assertNotified('0 gastos distribuidos; 1 omitidos');

        $this->assertSame(ExpenseStatus::Registered, $historical->fresh()->status);
        $this->assertTrue($historical->fresh()->historical_distribution_blocked);
        $this->assertSame(0, $historical->charges()->count());
    }

    public function test_ui_bulk_reversal_revokes_imported_historical_expense_for_super_admin(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $historical = Expense::query()->firstOrFail();
        app(FinancialExpenseImportService::class)->distributeRegisteredExpense($historical, $this->actor, true);
        $this->assertSame(ExpenseStatus::Distributed, $historical->fresh()->status);
        $this->assertSame(1, $historical->charges()->count());

        $ordinary = Expense::factory()->distributed()->create();
        PartnerCharge::factory()->create([
            'expense_id' => $ordinary->id, 'propietario_id' => $this->owner->id, 'charge_type' => 'distribution',
        ]);

        $this->actingAs($this->actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListExpenses::class)
            ->callTableBulkAction('reverse_selected_distributions', [$historical, $ordinary])
            ->assertHasNoTableActionErrors()
            ->assertNotified('2 gastos revertidos; 0 omitidos');

        $this->assertSame(ExpenseStatus::Registered, $historical->fresh()->status);
        $this->assertSame(0, $historical->charges()->count());
        $this->assertSame(0, HistoricalExternalIdentity::query()->where('movement_type', 'expense_charge')->count());
        $evidence = json_decode((string) $historical->fresh()->notes, true);
        $this->assertIsArray($evidence);
        $this->assertSame('register_only', $evidence['mode']);
        $this->assertCount(1, $evidence['reversal_audit']);
        $this->assertStringContainsString('Corrección histórica auditada', $evidence['reversal_audit'][0]);
        $this->assertTrue($historical->fresh()->historical_distribution_blocked);

        $this->assertSame(ExpenseStatus::Registered, $ordinary->fresh()->status);
        $this->assertSame(0, $ordinary->charges()->count());
    }

    public function test_ui_bulk_reversal_omits_imported_historical_expense_for_non_super_admin(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $historical = Expense::query()->firstOrFail();
        app(FinancialExpenseImportService::class)->distributeRegisteredExpense($historical, $this->actor, true);

        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListExpenses::class)
            ->callTableBulkAction('reverse_selected_distributions', [$historical])
            ->assertHasNoTableActionErrors()
            ->assertNotified('0 gastos revertidos; 1 omitidos');

        $this->assertSame(ExpenseStatus::Distributed, $historical->fresh()->status);
        $this->assertSame(1, $historical->charges()->count());
        $this->assertSame(1, HistoricalExternalIdentity::query()->where('movement_type', 'expense_charge')->count());
    }

    public function test_legacy_charge_uses_expense_due_date_for_statement_closing_and_structural_guard(): void
    {
        $closing = app(MonthlyClosingService::class);
        $period = $closing->closePeriod(2020, 1);
        $expense = Expense::factory()->create([
            'expense_date' => '2020-01-01', 'due_date' => '2020-01-10',
        ]);
        $charge = PartnerCharge::factory()->create([
            'expense_id' => $expense->id, 'propietario_id' => $this->owner->id,
            'imputation_date' => null, 'due_date' => '2020-01-10',
            'created_at' => '2020-03-01 12:00:00',
        ]);
        $this->assertSame('2020-01-10', $closing->chargeImputationDate($charge->load('expense'), $period)->toDateString());
        $statement = app(PartnerStatementService::class);
        $january = $statement->getMovementTimeline($this->owner, Carbon::parse('2020-01-01'), Carbon::parse('2020-01-31'));
        $this->assertSame('2020-01-10', $january->first()['date']->toDateString());
        $this->assertCount(0, $statement->getChargesDetail($this->owner, Carbon::parse('2020-03-01'), Carbon::parse('2020-03-31')));
        $charge->description = 'Edición indebida';
        $this->expectException(DomainException::class);
        $charge->save();
    }

    public function test_authorized_edit_configures_manual_distribution_and_keeps_exclusion(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute(
            $this->batch([$this->row(['distribution_type' => 'manual'])]), $this->actor,
        )['committed']);
        $expense = Expense::query()->firstOrFail();
        $this->assertNull($expense->manual_distribution);

        $edited = app(FinancialExpenseImportService::class)->updateRegisteredExpense($expense, [
            'title' => 'Gasto corregido',
            'distribution_type' => 'manual',
            'manual_distribution' => [['propietario_id' => $this->owner->id, 'amount' => '100']],
            'notes' => 'Notas del administrador',
        ], $this->actor);

        $this->assertSame('Gasto corregido', $edited->title);
        $this->assertTrue($edited->historical_distribution_blocked);
        $this->assertSame(ExpenseStatus::Registered, $edited->status);
        $this->assertSame([['propietario_id' => $this->owner->id, 'amount' => '100']], $edited->manual_distribution);
        $this->assertSame(0, $edited->charges()->count());

        $notes = json_decode((string) $edited->notes, true);
        $this->assertSame('register_only', $notes['mode']);
        $this->assertSame('Notas del administrador', $notes['admin_notes']);
        $this->assertSame(['title', 'manual_distribution'], $notes['authorized_edits'][0]['fields']);
        $this->assertSame($this->actor->id, $notes['authorized_edits'][0]['authorized_by']);

        app(FinancialExpenseImportService::class)->distributeRegisteredExpense($edited, $this->actor, true);
        $charge = $edited->fresh()->charges()->firstOrFail();
        $this->assertSame('100.00', $charge->amount);
        $this->assertTrue($edited->fresh()->historical_distribution_blocked);
        $this->assertNotEmpty($charge->distribution_snapshot);
    }

    public function test_authorized_edit_requires_super_admin(): void
    {
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();

        $this->expectException(HttpException::class);
        app(FinancialExpenseImportService::class)->updateRegisteredExpense($expense, ['title' => 'X'], User::factory()->create());
    }

    public function test_authorized_edit_cannot_lift_the_historical_exclusion(): void
    {
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();

        $edited = app(FinancialExpenseImportService::class)->updateRegisteredExpense($expense, [
            'title' => 'Gasto editado',
            'historical_distribution_blocked' => false,
        ], $this->actor);

        $this->assertSame('Gasto editado', $edited->title);
        $this->assertTrue($edited->fresh()->historical_distribution_blocked);
    }

    public function test_authorized_edit_rejects_dates_in_closed_periods_without_writing(): void
    {
        $this->assertTrue(app(FinancialImportService::class)->execute(
            $this->batch([$this->row(['expense_date' => '2020-02-10', 'due_date' => null])]), $this->actor,
        )['committed']);
        $expense = Expense::query()->firstOrFail();
        app(MonthlyClosingService::class)->closePeriod(2020, 2);

        try {
            app(FinancialExpenseImportService::class)->updateRegisteredExpense($expense, ['expense_date' => '2020-02-20'], $this->actor);
            $this->fail('El gasto histórico no puede moverse a un período cerrado.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('cerrado', $exception->getMessage());
        }

        $this->assertSame('2020-02-10', $expense->fresh()->expense_date->toDateString());
        $this->assertSame([], json_decode((string) $expense->fresh()->notes, true)['authorized_edits'] ?? []);
    }

    public function test_authorized_edit_rejects_expense_with_charges(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();
        app(FinancialExpenseImportService::class)->distributeRegisteredExpense($expense, $this->actor, true);

        $this->expectException(DomainException::class);
        app(FinancialExpenseImportService::class)->updateRegisteredExpense($expense, ['title' => 'X'], $this->actor);
    }

    public function test_reimport_skips_edited_expense_ignoring_admin_notes_and_audit(): void
    {
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();
        app(FinancialExpenseImportService::class)->updateRegisteredExpense($expense, ['notes' => 'Notas del administrador'], $this->actor);

        $result = app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor);
        $this->assertSame('skipped', $result['rows'][0]['status']);
        $notes = json_decode((string) $expense->fresh()->notes, true);
        $this->assertSame('Notas del administrador', $notes['admin_notes']);
        $this->assertSame([], $notes['authorized_edits'][0]['fields']);
    }

    public function test_ui_super_admin_saves_custom_distribution_of_historical_expense_and_distributes(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute(
            $this->batch([$this->row(['distribution_type' => 'manual'])]), $this->actor,
        )['committed']);
        $expense = Expense::query()->firstOrFail();

        $this->actingAs($this->actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->fillForm([
                'title' => 'Gasto corregido',
                'manual_distribution' => [['propietario_id' => $this->owner->id, 'amount' => 100]],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $expense->refresh();
        $this->assertSame('Gasto corregido', $expense->title);
        $this->assertSame(100.0, (float) $expense->manual_distribution[0]['amount']);
        $this->assertTrue($expense->historical_distribution_blocked);
        $this->assertArrayHasKey('authorized_edits', json_decode((string) $expense->notes, true));

        Livewire::test(ListExpenses::class)
            ->callTableAction('distribute_expense', $expense)
            ->assertHasNoTableActionErrors();

        $charge = $expense->fresh()->charges()->firstOrFail();
        $this->assertSame('100.00', $charge->amount);
        $this->assertTrue($expense->fresh()->historical_distribution_blocked);
    }

    public function test_ui_edit_of_historical_expense_is_reserved_to_super_admin(): void
    {
        $this->assertTrue(app(FinancialImportService::class)->execute($this->batch([$this->row()]), $this->actor)['committed']);
        $expense = Expense::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
        $this->assertFalse(ExpenseResource::canEdit($expense));

        $this->actingAs($this->actor);
        $this->assertTrue(ExpenseResource::canEdit($expense));
    }

    public function test_missing_due_date_defaults_to_expense_date_and_charges_inherit_it(): void
    {
        $lot = Lote::factory()->create(['metros_cuadrados' => 10000]);
        $this->owner->lotes()->attach($lot->id, ['assigned_at' => now(), 'status' => 'active']);
        $this->assertTrue(app(FinancialImportService::class)->execute(
            $this->batch([$this->row(['due_date' => null, 'mode' => 'distribute', 'distribuir_con_datos_actuales' => 'sí'])]), $this->actor,
        )['committed']);

        $expense = Expense::query()->firstOrFail();
        $this->assertSame('2020-01-10', $expense->due_date->toDateString());
        $charge = $expense->charges()->firstOrFail();
        $this->assertSame('2020-01-10', $charge->due_date->toDateString());
        $this->assertSame('2020-01-10', $charge->imputation_date->toDateString());

        // Reimportar la fila sin vencimiento (misma modalidad) sigue siendo idempotente.
        $this->assertSame('skipped', app(FinancialImportService::class)
            ->execute($this->batch([$this->row(['due_date' => null, 'mode' => 'distribute', 'distribuir_con_datos_actuales' => 'sí'])]), $this->actor)['rows'][0]['status']);
    }
}
