<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'email', 'password', 'is_admin', 'active'])]
#[Hidden(['password', 'remember_token'])]
class TenantUser extends Authenticatable implements FilamentUser
{
    use Notifiable;

    protected $connection = 'tenant';

    protected $table = 'users';

    protected static function booted(): void
    {
        static::updating(function (TenantUser $user): void {
            if ($user->is_admin && $user->isDirty('active') && ! $user->active && static::query()->where('is_admin', true)->where('active', true)->whereKeyNot($user->id)->doesntExist()) {
                throw ValidationException::withMessages(['active' => 'Non puoi disattivare l’unico amministratore tenant attivo.']);
            }
            if ((bool) $user->getRawOriginal('is_admin') && $user->isDirty('is_admin') && ! $user->is_admin && static::query()->where('is_admin', true)->where('active', true)->whereKeyNot($user->id)->doesntExist()) {
                throw ValidationException::withMessages(['is_admin' => 'Deve rimanere almeno un amministratore tenant attivo.']);
            }
        });
    }

    public function operator(): HasOne
    {
        return $this->hasOne(Operator::class, 'tenant_user_id');
    }

    public function uploadedAttachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'uploadedBy');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'tenant'
            && $this->active
            && $this->is_admin;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'active' => 'boolean',
        ];
    }
}
