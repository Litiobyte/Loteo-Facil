<?php

namespace App\Domain\Communications\Services;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Jobs\SendCommunication;
use App\Models\Communication;
use App\Models\CommunicationRead;
use App\Models\CommunicationRecipient;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CommunicationService
{
    /**
     * @return list<array{propietario_id: int, name: string, email: ?string, status: string, pending_amount: string, overdue_amount: string, last_reminded_at: mixed}>
     */
    public function preview(array $ownerIds, string $kind): array
    {
        $this->authorizeAdmin(Auth::user());

        return $this->buildPreview($ownerIds, $kind);
    }

    public function publish(Communication $communication, array $ownerIds, User $actor): void
    {
        $this->authorizeAdmin($actor);
        DB::transaction(function () use ($communication, $ownerIds, $actor): void {
            $record = Communication::query()->lockForUpdate()->findOrFail($communication->id);
            if ($record->status !== 'draft') {
                throw new DomainException('La comunicación ya fue publicada.');
            }
            Validator::make($record->only(['kind', 'subject', 'body']), [
                'kind' => 'required|in:announcement,payment_reminder',
                'subject' => 'required|string|max:255',
                'body' => 'required|string',
            ])->validate();
            $rows = $this->buildPreview($ownerIds, $record->kind);
            if ($rows === []) {
                throw new DomainException('Seleccione al menos un destinatario.');
            }
            $record->update(['status' => 'published', 'published_at' => now(), 'published_by' => $actor->id]);
            foreach ($rows as $row) {
                $recipient = $record->recipients()->create([
                    'propietario_id' => $row['propietario_id'],
                    'email' => $row['email'],
                    'status' => $row['status'],
                    'token' => bin2hex(random_bytes(32)),
                ]);
                if ($recipient->status === 'pending') {
                    SendCommunication::dispatch($recipient->id)->afterCommit();
                }
            }
        });
    }

    public function retryFailed(Communication $communication, User $actor): void
    {
        $this->authorizeAdmin($actor);
        DB::transaction(function () use ($communication, $actor): void {
            $record = Communication::query()->lockForUpdate()->findOrFail($communication->id);
            if ($record->status !== 'published') {
                throw new DomainException('La comunicación no está publicada.');
            }
            foreach ($record->recipients()->whereIn('status', ['failed', 'pending'])->lockForUpdate()->get() as $recipient) {
                $recipient->update(['status' => 'pending', 'error' => null, 'last_retried_by' => $actor->id, 'last_retried_at' => now()]);
                SendCommunication::dispatch($recipient->id)->afterCommit();
            }
        });
    }

    public function markRead(CommunicationRecipient $recipient, User $user): void
    {
        $owner = $recipient->propietario;
        abort_unless($user->hasRole('propietario') && $recipient->communication->status === 'published'
            && ($owner->user_id === $user->id || $user->secondary_propietario_id === $owner->id), 403);
        CommunicationRead::query()->firstOrCreate(
            ['recipient_id' => $recipient->id, 'user_id' => $user->id],
            ['read_at' => now()],
        );
    }

    /** @return array{pending_amount: string, overdue_amount: string} */
    public function balance(Propietario $owner): array
    {
        $pending = BigDecimal::zero();
        $overdue = BigDecimal::zero();
        $charges = PartnerCharge::query()->where('propietario_id', $owner->id)
            ->whereNotIn('status', [ChargeStatus::Cancelled->value, ChargeStatus::Consolidated->value])->get();
        foreach ($charges as $charge) {
            $remaining = BigDecimal::of($charge->amount)->minus($charge->paid_amount);
            if ($remaining->isNegative()) {
                throw new DomainException('El saldo del cobro no puede ser negativo.');
            }
            $pending = $pending->plus($remaining);
            if ($charge->due_date && $charge->due_date->lt(today())) {
                $overdue = $overdue->plus($remaining);
            }
        }

        return ['pending_amount' => (string) $pending->toScale(2), 'overdue_amount' => (string) $overdue->toScale(2)];
    }

    private function buildPreview(array $ownerIds, string $kind): array
    {
        Validator::make(['ids' => $ownerIds, 'kind' => $kind], [
            'ids' => 'array',
            'ids.*' => 'required|integer|distinct|exists:propietarios,id',
            'kind' => 'required|in:announcement,payment_reminder',
        ])->validate();

        return Propietario::query()->with('user')->whereIn('id', $ownerIds)->orderBy('id')->get()->map(function (Propietario $owner) use ($kind): array {
            $email = filled($owner->email) ? trim($owner->email) : trim($owner->user?->email ?? '');
            $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
            $balance = $kind === 'payment_reminder'
                ? $this->balance($owner)
                : ['pending_amount' => '0.00', 'overdue_amount' => '0.00'];
            $last = CommunicationRecipient::query()->where('propietario_id', $owner->id)
                ->whereNotNull('sent_at')->whereHas('communication', fn ($query) => $query->where('kind', 'payment_reminder'))
                ->max('sent_at');

            return [
                'propietario_id' => $owner->id,
                'name' => $owner->nombre_completo,
                'email' => $email,
                'status' => $email !== null && ($kind !== 'payment_reminder' || BigDecimal::of($balance['pending_amount'])->isPositive()) ? 'pending' : 'skipped',
                ...$balance,
                'last_reminded_at' => $last,
            ];
        })->all();
    }

    private function authorizeAdmin(?User $actor): void
    {
        abort_unless($actor?->hasAnyRole(['admin', 'super_admin']), 403);
    }
}
