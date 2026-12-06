<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommunicationRecipient extends Model
{
    protected $guarded = [];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'first_opened_at' => 'datetime', 'last_opened_at' => 'datetime', 'last_retried_at' => 'datetime', 'open_count' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $recipient): void {
            if ($recipient->isDirty(['communication_id', 'propietario_id', 'email'])) {
                throw new DomainException('El destinatario publicado no se puede modificar.');
            }
        });
        static::deleting(function (self $recipient): void {
            throw new DomainException('El destinatario publicado no se puede eliminar.');
        });
    }

    public function communication(): BelongsTo
    {
        return $this->belongsTo(Communication::class);
    }

    public function propietario(): BelongsTo
    {
        return $this->belongsTo(Propietario::class);
    }

    public function reads(): HasMany
    {
        return $this->hasMany(CommunicationRead::class, 'recipient_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return;
        }
        if (! $user->hasRole('propietario')) {
            $query->whereRaw('1 = 0');

            return;
        }
        $query->whereHas('communication', fn (Builder $q) => $q->where('status', 'published'))
            ->whereHas('propietario', fn (Builder $q) => $q->where('user_id', $user->id)
                ->when($user->secondary_propietario_id, fn (Builder $q, $id) => $q->orWhere('id', $id)));
    }
}
