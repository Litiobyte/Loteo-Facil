<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Domain\Users\Services\UserDeletionService;
use App\Notifications\WelcomeUser;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'must_change_password', 'blocked_at'])]
#[Hidden(['password', 'remember_token', 'must_change_password', 'blocked_at'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use Notifiable;

    protected string $guard_name = 'web';

    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            app(UserDeletionService::class)->detachReferences($user);
        });
    }

    public function sendWelcomeNotification(): void
    {
        $this->notify(new WelcomeUser);
    }

    public function propietario(): HasOne
    {
        return $this->hasOne(Propietario::class);
    }

    public function secondaryPropietario(): BelongsTo
    {
        return $this->belongsTo(Propietario::class, 'secondary_propietario_id');
    }

    public function getPropietarioAttribute(): ?Propietario
    {
        return $this->getRelationValue('propietario') ?? $this->secondaryPropietario;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isBlocked()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->hasAnyRole(['super_admin', 'admin']),
            'owner' => $this->hasRole('propietario'),
            default => false,
        };
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'blocked_at' => 'datetime',
        ];
    }
}
