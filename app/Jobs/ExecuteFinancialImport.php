<?php

namespace App\Jobs;

use App\Domain\Imports\Services\FinancialImportService;
use App\Models\DataImport;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ejecuta un lote financiero en segundo plano con la misma atomicidad del flujo síncrono:
 * una sola transacción de lote; si una fila falla, se revierte todo y no queda ningún movimiento.
 * El reintento de filas fallidas (failedOnly) usa el mismo mecanismo y conserva created|skipped.
 */
class ExecuteFinancialImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 840;

    public function __construct(
        public int $importId,
        public int $userId,
        public bool $failedOnly = false,
    ) {}

    public function handle(): void
    {
        set_time_limit(840);
        $import = DataImport::query()->find($this->importId);
        $user = User::query()->find($this->userId);
        if ($import === null) {
            return;
        }
        if ($user === null || ! $user->exists || ! $user->hasRole('super_admin') || (int) $import->user_id !== $user->id) {
            $this->markFailed($import);

            return;
        }

        // Reclamo atómico: una segunda entrega o despacho duplicado es inocuo.
        $claimed = DataImport::query()
            ->where('id', $import->id)
            ->where('status', 'queued')
            ->update(['status' => 'processing']);
        if ($claimed === 0) {
            return;
        }

        try {
            DB::transaction(function () use ($import, $user): void {
                app(FinancialImportService::class)->execute($import->fresh(), $user, $this->failedOnly);
                $this->finalize($import->fresh());
            });
        } catch (Throwable $exception) {
            $this->markFailed($import->fresh() ?? $import);
            throw $exception;
        }
    }

    private function finalize(?DataImport $import): void
    {
        if ($import === null) {
            return;
        }
        $counts = $import->rows()->get(['result'])->countBy('result');
        $errors = ($counts['failed'] ?? 0) + ($counts['conflict'] ?? 0);
        $import->update([
            'created_count' => $counts['created'] ?? 0,
            'skipped_count' => $counts['skipped'] ?? 0,
            'updated_count' => 0,
            'error_count' => $errors,
            'status' => $errors > 0 ? 'completed_with_errors' : 'completed',
            'executed_at' => now(),
        ]);
    }

    private function markFailed(?DataImport $import): void
    {
        if ($import === null) {
            return;
        }
        DataImport::query()
            ->where('id', $import->id)
            ->whereIn('status', ['queued', 'processing'])
            ->update(['status' => 'execution_failed']);
    }

    public function failed(Throwable $exception): void
    {
        $this->markFailed(DataImport::query()->find($this->importId));
    }
}
