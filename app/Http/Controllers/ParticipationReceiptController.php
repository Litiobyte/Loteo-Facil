<?php

namespace App\Http\Controllers;

use App\Domain\Owners\Services\ShareContributionService;
use App\Models\ShareContribution;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParticipationReceiptController extends Controller
{
    public function __invoke(ShareContribution $contribution, string $action, ShareContributionService $service): StreamedResponse
    {
        abort_unless(auth()->check(), 401);
        abort_unless(in_array($action, ['preview', 'download'], true), 404);

        return $action === 'preview'
            ? $service->previewReceipt($contribution, auth()->user())
            : $service->downloadReceipt($contribution, auth()->user());
    }
}
