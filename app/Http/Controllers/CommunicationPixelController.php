<?php

namespace App\Http\Controllers;

use App\Models\CommunicationRecipient;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CommunicationPixelController extends Controller
{
    public function __invoke(string $token): Response
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            $cutoff = now()->subDays(max(1, (int) config('communications.retention_days', 365)));
            CommunicationRecipient::query()->where('token', $token)
                ->where(function ($query) use ($cutoff): void {
                    $query->where(fn ($query) => $query->where('status', 'sent')->where('sent_at', '>=', $cutoff))
                        ->orWhere(fn ($query) => $query->where('status', 'sending')->where('updated_at', '>=', $cutoff));
                })
                ->update([
                    'first_opened_at' => DB::raw('COALESCE(first_opened_at, CURRENT_TIMESTAMP)'),
                    'last_opened_at' => now(),
                    'open_count' => DB::raw('open_count + 1'),
                    'updated_at' => DB::raw('updated_at'),
                ]);
        }

        return response(base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, private, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
