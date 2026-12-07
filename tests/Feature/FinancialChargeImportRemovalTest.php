<?php

namespace Tests\Feature;

use App\Domain\Imports\Services\FinancialImportService;
use App\Models\DataImport;
use App\Models\ExpenseCategory;
use App\Models\HistoricalExternalIdentity;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancialChargeImportRemovalTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super_admin', 'web');
        $this->actor = User::factory()->create();
        $this->actor->assignRole('super_admin');
    }

    private function batch(array $rows): DataImport
    {
        $batch = DataImport::query()->create([
            'type' => 'financial', 'community_setting_id' => 1, 'user_id' => $this->actor->id,
            'original_name' => 'charges.csv', 'path' => 'unused', 'headers' => [], 'status' => 'preview', 'total' => count($rows),
        ]);
        foreach ($rows as $index => $row) {
            $batch->rows()->create(['number' => $index + 2, 'raw' => [], 'data' => $row]);
        }

        return $batch;
    }

    public static function removedModes(): array
    {
        return [['linked'], ['backing'], ['opening']];
    }

    #[DataProvider('removedModes')]
    public function test_removed_charge_modes_are_rejected_without_writing_financial_movements(string $mode): void
    {
        $owner = Propietario::factory()->create();
        $batch = $this->batch([[
            'source' => 'ledger', 'movement_type' => 'expense_charge', 'external_id' => 'C1',
            'mode' => $mode, 'propietario_id' => $owner->id, 'amount' => '100.00', 'origin_date' => '2020-01-10',
        ]]);
        $service = app(FinancialImportService::class);
        $this->assertFalse($service->preview($batch, $this->actor)['valid']);
        $this->assertFalse($service->execute($batch, $this->actor)['committed']);
        $this->assertSame('failed', $batch->rows()->sole()->result);
        $this->assertFalse($service->execute($batch, $this->actor, true)['committed']);
        $this->assertDatabaseCount('partner_charges', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('historical_adjustments', 0);
        $this->assertDatabaseCount('historical_external_identities', 0);
    }

    public function test_removed_type_in_a_mixed_batch_does_not_import_other_rows(): void
    {
        $owner = Propietario::factory()->create();
        $batch = $this->batch([
            [
                'source' => 'ledger', 'movement_type' => 'expense', 'external_id' => 'E1',
                'title' => 'Gasto', 'expense_category_id' => ExpenseCategory::factory()->create()->id,
                'expense_date' => '2020-01-10', 'amount' => '100',
                'distribution_type' => 'equal_by_partner', 'mode' => 'register_only',
            ],
            [
                'source' => 'ledger', 'movement_type' => 'expense_charge', 'external_id' => 'C1',
                'mode' => 'linked', 'propietario_id' => $owner->id, 'amount' => '100.00', 'origin_date' => '2020-01-10',
            ],
        ]);
        $this->assertFalse(app(FinancialImportService::class)->execute($batch, $this->actor)['committed']);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('partner_charges', 0);
    }

    public function test_retired_batches_preserve_existing_charges_and_external_identities(): void
    {
        $charge = PartnerCharge::factory()->create(['amount' => '100.00']);
        $identity = HistoricalExternalIdentity::query()->create([
            'community_scope' => '1', 'source' => 'ledger', 'movement_type' => 'expense_charge', 'external_id' => 'C1',
            'identifiable_type' => $charge->getMorphClass(), 'identifiable_id' => $charge->id,
        ]);
        $original = $charge->fresh()->getAttributes();
        $batch = $this->batch([[
            'source' => 'ledger', 'movement_type' => 'expense_charge', 'external_id' => 'C1',
            'mode' => 'linked', 'propietario_id' => $charge->propietario_id, 'amount' => '101.00', 'origin_date' => '2020-01-10',
        ]]);
        $this->assertFalse(app(FinancialImportService::class)->execute($batch, $this->actor)['committed']);

        $this->assertSame($original, $charge->fresh()->getAttributes());
        $this->assertModelExists($identity);
    }
}
