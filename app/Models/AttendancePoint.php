<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['public_id', 'site_id', 'name', 'public_token_hash', 'token_prefix', 'nfc_token_hash', 'nfc_token_prefix', 'nfc_token_encrypted', 'nfc_generated_at', 'qr_token_hash', 'qr_token_prefix', 'qr_token_encrypted', 'qr_generated_at', 'nfc_enabled', 'qr_enabled', 'require_gps', 'allowed_radius_meters', 'active', 'last_used_at', 'nfc_last_used_at', 'qr_last_used_at', 'notes', 'revoked_at', 'nfc_revoked_at', 'qr_revoked_at'])]
#[Hidden(['public_token_hash', 'nfc_token_hash', 'qr_token_hash', 'nfc_token_encrypted', 'qr_token_encrypted'])]
class AttendancePoint extends Model
{
    use BelongsToTenantDatabase, HasPublicId, SoftDeletes;

    protected $connection = 'tenant';

    protected static function booted(): void
    {
        static::updating(function (AttendancePoint $point): void {
            if ($point->isDirty('active') && ! $point->active) {
                $point->revoked_at ??= now();
            }
            if ($point->isDirty('nfc_enabled') && ! $point->nfc_enabled) {
                $point->nfc_revoked_at ??= now();
            }
            if ($point->isDirty('qr_enabled') && ! $point->qr_enabled) {
                $point->qr_revoked_at ??= now();
            }
        });
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function scans(): HasMany
    {
        return $this->hasMany(AttendanceScan::class);
    }

    public function credentialEvents(): HasMany
    {
        return $this->hasMany(AttendanceCredentialEvent::class);
    }

    public function credentialStatus(string $type): string
    {
        if (! $this->active) {
            return 'inactive';
        }

        if ($this->{$type.'_revoked_at'} !== null || ! $this->{$type.'_enabled'}) {
            return 'revoked';
        }

        try {
            $encryptedTokenIsAvailable = filled($this->{$type.'_token_encrypted'});
        } catch (DecryptException) {
            $encryptedTokenIsAvailable = false;
        }

        if (! filled($this->{$type.'_token_hash'}) || ! $encryptedTokenIsAvailable) {
            return 'regenerate';
        }

        return 'available';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    protected function casts(): array
    {
        return ['nfc_enabled' => 'boolean', 'qr_enabled' => 'boolean', 'require_gps' => 'boolean', 'active' => 'boolean', 'allowed_radius_meters' => 'integer', 'nfc_token_encrypted' => 'encrypted', 'qr_token_encrypted' => 'encrypted', 'nfc_generated_at' => 'datetime', 'qr_generated_at' => 'datetime', 'last_used_at' => 'datetime', 'nfc_last_used_at' => 'datetime', 'qr_last_used_at' => 'datetime', 'revoked_at' => 'datetime', 'nfc_revoked_at' => 'datetime', 'qr_revoked_at' => 'datetime'];
    }
}
