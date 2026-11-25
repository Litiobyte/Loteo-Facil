<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\Imports\ImportFinancial;
use App\Jobs\ExecuteFinancialImport;
use App\Models\Collection;
use App\Models\DataImport;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancialImportQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Propietario $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super_admin', 'web');
        $this->actor = User::factory()->create();
        $this->actor->assignRole('super_admin');
        $this->owner = Propietario::factory()->create();
        $this->actingAs($this->actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /** @param array<string, mixed> $data */
    private function batch(array $data, string $status = 'preview'): DataImport
    {
        $batch = DataImport::query()->create([
            'type' => 'financial', 'community_setting_id' => 1, 'user_id' => $this->actor->id,
            'original_name' => 'collections.csv', 'path' => 'unused', 'headers' => [], 'status' => $status, 'total' => 1,
        ]);
        $batch->rows()->create(['number' => 2, 'raw' => [], 'data' => $data]);

        return $batch;
    }

    private function row(array $overrides = []): array
    {
        return array_replace(['source' => 'ledger', 'movement_type' => 'collection', 'external_id' => 'P1',
            'mode' => 'unapplied', 'propietario_id' => $this->owner->id, 'amount' => '150',
            'collection_date' => '2020-03-15', 'collection_method' => 'transferencia'], $overrides);
    }

    public function test_execute_claims_batch_and_dispatches_job(): void
    {
        Queue::fake();
        $batch = $this->batch($this->row());
        Livewire::withQueryParams(['import' => $batch->id])->test(ImportFinancial::class)
            ->call('review')->set('confirmed', true)->call('execute')->assertHasNoErrors();
        $this->assertSame('queued', $batch->refresh()->status);
        Queue::assertPushed(ExecuteFinancialImport::class, fn (ExecuteFinancialImport $job): bool => $job->importId === $batch->id
            && $job->userId === $this->actor->id && ! $job->failedOnly);
        $this->assertDatabaseCount('collections', 0);
    }

    public function test_database_queue_keeps_pending_job_and_processes_it_after_commit(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.connection' => null]);
        $batch = $this->batch($this->row());

        Livewire::withQueryParams(['import' => $batch->id])->test(ImportFinancial::class)
            ->call('review')->set('confirmed', true)->call('execute')->assertHasNoErrors();

        $this->assertSame('queued', $batch->refresh()->status);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('collections', 0);

        $queued = Queue::connection('database')->pop();
        $this->assertNotNull($queued);
        $queued->fire();
        $queued->delete();

        $this->assertSame('completed', $batch->refresh()->status);
        $this->assertDatabaseCount('collections', 1);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_execute_rejects_concurrent_claim_and_completed_batches_are_silent(): void
    {
        Queue::fake();
        $batch = $this->batch($this->row());
        $batch->update(['status' => 'processing']);
        Livewire::withQueryParams(['import' => $batch->id])->test(ImportFinancial::class)
            ->set('confirmed', true)->call('execute')
            ->assertHasErrors(['confirmed']);
        $this->assertSame('processing', $batch->refresh()->status);
        Queue::assertNotPushed(ExecuteFinancialImport::class);
        $batch->update(['status' => 'completed']);
        Livewire::withQueryParams(['import' => $batch->id])->test(ImportFinancial::class)
            ->set('confirmed', true)->call('execute')->assertHasNoErrors();
        Queue::assertNotPushed(ExecuteFinancialImport::class);
    }

    public function test_job_executes_valid_batch_atomically_and_finalizes(): void
    {
        $batch = $this->batch($this->row());
        $batch->update(['status' => 'queued']);
        (new ExecuteFinancialImport($batch->id, $this->actor->id))->handle();
        $batch->refresh();
        $this->assertSame('completed', $batch->status);
        $this->assertSame(1, $batch->created_count);
        $this->assertSame(1, Collection::query()->count());
        $this->assertDatabaseHas('historical_external_identities', ['movement_type' => 'collection', 'external_id' => 'P1']);
    }

    public function test_job_failed_batch_records_no_movements(): void
    {
        $batch = $this->batch($this->row(['amount' => '0']));
        $batch->update(['status' => 'queued']);
        (new ExecuteFinancialImport($batch->id, $this->actor->id))->handle();
        $batch->refresh();
        $this->assertSame('completed_with_errors', $batch->status);
        $this->assertGreaterThan(0, $batch->error_count);
        $this->assertDatabaseCount('collections', 0);
        $this->assertDatabaseCount('historical_external_identities', 0);
    }

    public function test_duplicate_delivery_is_inocuous(): void
    {
        $batch = $this->batch($this->row());
        $batch->update(['status' => 'queued']);
        $job = new ExecuteFinancialImport($batch->id, $this->actor->id);
        $job->handle();
        $this->assertSame(1, Collection::query()->count());
        // Entrega duplicada mientras otro worker ya procesa: no re-ejecuta.
        $batch->update(['status' => 'processing']);
        $job->handle();
        $this->assertSame(1, Collection::query()->count());
        // Re-ejecución sobre un lote en cola (p. ej. despacho duplicado): idempotente por identidad.
        $batch->update(['status' => 'queued']);
        $job->handle();
        $this->assertSame(1, Collection::query()->count());
        $this->assertSame('completed', $batch->refresh()->status);
    }

    public function test_unauthorized_actor_marks_execution_failed_without_movements(): void
    {
        Role::findOrCreate('admin', 'web');
        $other = User::factory()->create();
        $other->assignRole('admin');
        $batch = $this->batch($this->row());
        $batch->update(['status' => 'queued']);
        (new ExecuteFinancialImport($batch->id, $other->id))->handle();
        $this->assertSame('execution_failed', $batch->refresh()->status);
        $this->assertDatabaseCount('collections', 0);
    }

    public function test_retry_failed_preserves_confirmed_results(): void
    {
        $batch = $this->batch($this->row(['external_id' => 'P1']), 'completed_with_errors');
        $first = Collection::query()->create([
            'propietario_id' => $this->owner->id, 'amount' => '150.00', 'collection_date' => '2020-03-15',
            'collection_method' => 'efectivo', 'created_by' => $this->actor->id,
        ]);
        $batch->rows()->sole()->update(['result' => 'created']);
        $batch->rows()->create(['number' => 3, 'raw' => [], 'data' => $this->row(['external_id' => 'P2']), 'result' => 'failed']);
        $batch->update(['status' => 'queued', 'total' => 2]);
        (new ExecuteFinancialImport($batch->id, $this->actor->id, true))->handle();
        $batch->refresh();
        $this->assertSame('completed', $batch->status);
        $this->assertSame(2, $batch->created_count);
        $this->assertSame(2, Collection::query()->count());
        $this->assertSame('150.00', $first->refresh()->amount);
        $this->assertSame('created', $batch->rows()->where('number', 2)->sole()->result);
    }

    public function test_failed_retry_is_requeued_without_reprocessing_confirmed_rows(): void
    {
        Queue::fake();
        $batch = $this->batch($this->row(['external_id' => 'P1']), 'execution_failed');
        $batch->rows()->sole()->update(['result' => 'created']);
        $batch->rows()->create(['number' => 3, 'raw' => [], 'data' => $this->row(['external_id' => 'P2']), 'result' => 'failed']);

        Livewire::withQueryParams(['import' => $batch->id])->test(ImportFinancial::class)
            ->set('confirmed', true)->call('execute')->assertHasNoErrors();

        Queue::assertPushed(ExecuteFinancialImport::class, fn (ExecuteFinancialImport $job): bool => $job->importId === $batch->id
            && $job->failedOnly);
    }
}
