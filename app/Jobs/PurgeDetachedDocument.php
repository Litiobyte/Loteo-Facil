<?php

namespace App\Jobs;

use App\Domain\Documents\Services\DocumentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class PurgeDetachedDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public readonly int $documentId)
    {
        $this->afterCommit();
    }

    /** @return array<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(DocumentService $documents): void
    {
        $documents->purgeDetachedDocument($this->documentId);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('No se pudo eliminar definitivamente un adjunto de egreso.', [
            'document_id' => $this->documentId,
            'exception' => $exception,
        ]);
    }
}
