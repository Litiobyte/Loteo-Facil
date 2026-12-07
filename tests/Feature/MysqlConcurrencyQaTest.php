<?php

namespace Tests\Feature;

use App\Domain\Balances\Services\PartnerBalanceService;
use App\Domain\Imports\Services\FinancialImportService;
use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\DataImport;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\HistoricalExternalIdentity;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * QA Etapa 7 sobre MySQL real: carrera de procesos independientes
 * sobre el mismo pago (bloqueo FOR UPDATE revalidado en transacción)
 * y comportamiento de colación de la unicidad de identidad externa.
 * Se omite en la suite SQLite.
 */
class MysqlConcurrencyQaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || ! in_array('mysql', PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('QA de concurrencia y colación solo se ejecuta sobre MySQL (Etapa 7).');
        }

        // Sin RefreshDatabase ni DatabaseMigrations: los procesos hijos necesitan
        // datos confirmados, y los down() protegidos no permiten rollbacks.
        $this->artisan('migrate:fresh', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        if (config('database.default') === 'mysql') {
            $this->artisan('db:wipe', ['--force' => true]);
            RefreshDatabaseState::$migrated = false;
        }

        parent::tearDown();
    }

    public function test_concurrent_manual_applications_cannot_overapply_a_payment(): void
    {
        $owner = Propietario::factory()->create();
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'amount' => 100,
            'paid_amount' => 0,
            'remaining_amount' => 100,
            'due_date' => null,
            'imputation_date' => null,
        ]);
        $payment = Collection::factory()->create([
            'propietario_id' => $owner->id,
            'amount' => 100,
            'applied_amount' => 0,
            'unapplied_amount' => 100,
            'collection_date' => now()->toDateString(),
            'collection_method' => 'transferencia',
            'created_by' => null,
        ]);

        [$first, $second] = $this->race($payment->id, $charge->id);

        $successes = collect([$first, $second])->filter(fn (string $output): bool => str_contains($output, 'SUCCESS'))->count();
        $this->assertSame(1, $successes, "Dos procesos aplicaron el mismo pago: [{$first}] [{$second}]");

        $payment->refresh();
        $this->assertSame(100.0, round((float) $payment->applied_amount, 2));
        $this->assertSame(0.0, round((float) $payment->unapplied_amount, 2));
        $this->assertSame(1, $payment->allocations()->count());
        $charge->refresh();
        $this->assertSame(100.0, round((float) $charge->paid_amount, 2));
        $this->assertSame(0.0, round((float) $charge->remaining_amount, 2));
        $this->assertTrue(app(PartnerBalanceService::class)->validateBalanceConsistency($owner)['valid']);
    }

    public function test_external_identity_uniqueness_rejects_case_insensitive_duplicate(): void
    {
        HistoricalExternalIdentity::query()->create([
            'community_scope' => 1,
            'source' => 'ledger',
            'movement_type' => 'expense_charge',
            'external_id' => 'ABC',
            'identifiable_type' => PartnerCharge::class,
            'identifiable_id' => 1,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        HistoricalExternalIdentity::query()->create([
            'community_scope' => 1,
            'source' => 'ledger',
            'movement_type' => 'expense_charge',
            'external_id' => 'abc',
            'identifiable_type' => PartnerCharge::class,
            'identifiable_id' => 2,
        ]);
    }

    public function test_funding_import_uses_current_payments_after_repeatable_read_snapshot(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $actor = User::factory()->create();
        $actor->assignRole('super_admin');
        $expense = Expense::factory()->distributed()->create([
            'amount' => 100, 'funded_amount' => 0,
            'expense_date' => '2020-01-01', 'due_date' => '2020-01-01',
        ]);
        $scope = CommunitySetting::current()->id;
        $batches = [];
        foreach (['first' => '40.00', 'second' => '60.00'] as $externalId => $amount) {
            $batch = DataImport::query()->create([
                'type' => 'financial', 'community_setting_id' => $scope, 'user_id' => $actor->id,
                'original_name' => 'payments.csv', 'path' => 'unused', 'headers' => [],
                'status' => 'preview', 'total' => 1,
            ]);
            $batch->rows()->create([
                'number' => 2, 'raw' => [], 'data' => [
                    'source' => 'ledger', 'movement_type' => 'expense_funding_payment',
                    'external_id' => $externalId, 'expense_id' => $expense->id,
                    'amount' => $amount, 'payment_date' => '2020-02-01',
                ],
            ]);
            $batches[$externalId] = $batch;
        }

        $default = DB::getDefaultConnection();
        $writer = 'mysql_funding_writer';
        $previousConfig = config("database.connections.{$writer}");
        config(["database.connections.{$writer}" => config("database.connections.{$default}")]);
        $original = DB::connection($default);
        $service = app(FinancialImportService::class);

        try {
            $original->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $original->beginTransaction();
            $this->assertTrue($service->preview($batches['second'], $actor)['valid']);

            DB::setDefaultConnection($writer);
            $first = $service->execute($batches['first'], $actor);
            $this->assertTrue($first['committed'], json_encode($first));

            DB::setDefaultConnection($default);
            $second = $service->execute($batches['second'], $actor);
            $this->assertTrue($second['committed'], json_encode($second));
            $original->commit();

            $payments = ExpenseFundingPayment::query()->where('expense_id', $expense->id)->get();
            $this->assertCount(2, $payments);
            $this->assertSame(['40.00', '60.00'], $payments->sortBy('amount')->pluck('amount')->values()->all());
            $this->assertSame('100.00', $expense->fresh()->funded_amount);
        } finally {
            DB::setDefaultConnection($default);
            if ($original->transactionLevel() > 0) {
                $original->rollBack(0);
            }
            if (DB::connection($writer)->transactionLevel() > 0) {
                DB::connection($writer)->rollBack(0);
            }
            DB::purge($writer);
            config(["database.connections.{$writer}" => $previousConfig]);
        }
    }

    /** @return array{0: string, 1: string} */
    private function race(int $paymentId, int $chargeId): array
    {
        $code = <<<'PHP'
            <?php

            require __DIR__.'/../../vendor/autoload.php';
            $app = require __DIR__.'/../../bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            try {
                $payment = App\Models\Collection::query()->findOrFail($argv[1]);
                app(App\Domain\Collections\Services\CollectionApplicationService::class)
                    ->applyCollectionManually($payment, [['charge_id' => (int) $argv[2], 'amount' => 100.0]], now(), null);
                echo 'SUCCESS';
            } catch (Throwable $e) {
                echo 'FAILED: '.$e->getMessage();
            }
            PHP;

        $script = storage_path('framework/qa_concurrency_child.php');
        File::put($script, $code);

        try {
            $first = new Process(['php', $script, (string) $paymentId, (string) $chargeId], base_path(), null, null, 120);
            $second = new Process(['php', $script, (string) $paymentId, (string) $chargeId], base_path(), null, null, 120);
            $first->start();
            $second->start();
            $first->wait();
            $second->wait();

            return [$first->getOutput(), $second->getOutput()];
        } finally {
            File::delete($script);
        }
    }
}
