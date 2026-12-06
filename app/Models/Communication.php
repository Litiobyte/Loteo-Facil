<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Communication extends Model
{
    protected $fillable = ['kind', 'subject', 'body', 'status', 'created_by', 'published_by', 'published_at'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $communication): void {
            if ($communication->getOriginal('status') === 'published') {
                throw new DomainException('Una comunicación publicada no se puede modificar.');
            }
        });
        static::deleting(function (self $communication): void {
            if ($communication->status === 'published') {
                throw new DomainException('Una comunicación publicada no se puede eliminar.');
            }
        });
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CommunicationRecipient::class);
    }
}
