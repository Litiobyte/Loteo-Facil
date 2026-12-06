<?php

namespace App\Console\Commands;

use App\Models\CommunicationRecipient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('communications:prune-tracking')]
#[Description('Elimina identificadores y aperturas de comunicaciones antiguas')]
class PruneCommunicationTracking extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = max(1, (int) config('communications.retention_days', 365));
        $count = CommunicationRecipient::query()
            ->whereNotNull('token')
            ->whereIn('status', ['sent', 'skipped', 'uncertain'])
            ->whereRaw('COALESCE(sent_at, created_at) < ?', [now()->subDays($days)])
            ->update(['token' => null, 'first_opened_at' => null, 'last_opened_at' => null, 'open_count' => 0]);
        $this->info("Seguimiento eliminado para {$count} destinatarios.");

        return self::SUCCESS;
    }
}
