<?php

namespace App\Console\Commands;

use App\Jobs\SendCommunication;
use App\Models\CommunicationRecipient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('communications:recover-jobs')]
#[Description('Marca envíos abandonados como inciertos y reencola destinatarios pendientes')]
class RecoverCommunicationJobs extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $timeout = (new SendCommunication(0))->timeout;
        $uncertain = CommunicationRecipient::query()->where('status', 'sending')
            ->where('updated_at', '<=', now()->subSeconds($timeout + 30))
            ->update(['status' => 'uncertain', 'error' => 'El envío quedó sin confirmación.']);
        $pending = 0;
        CommunicationRecipient::query()->where('status', 'pending')->orderBy('id')->eachById(function (CommunicationRecipient $recipient) use (&$pending): void {
            SendCommunication::dispatch($recipient->id)->afterCommit();
            $pending++;
        });
        $this->info("Envíos inciertos: {$uncertain}; pendientes reencolados: {$pending}.");

        return self::SUCCESS;
    }
}
