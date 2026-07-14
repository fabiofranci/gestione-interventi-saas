<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['public_id', 'client_id', 'name', 'address', 'city', 'postal_code', 'province', 'latitude', 'longitude', 'allowed_radius_meters', 'require_gps', 'allow_nfc', 'allow_qr', 'active', 'contact_name', 'contact_phone', 'operational_notes', 'access_instructions', 'access_contact_name', 'access_contact_phone', 'opening_hours', 'keys_required', 'keys_instructions', 'hazards_notes', 'notes', 'geocoded_at', 'geocoding_provider', 'geocoding_display_name', 'coordinates_source', 'coordinates_verified_at', 'coordinates_verified_by'])]
class Site extends Model
{
    use BelongsToTenantDatabase, HasPublicId, SoftDeletes;

    protected $connection = 'tenant';

    protected static function booted(): void
    {
        static::updating(function (Site $site): void {
            if ($site->isDirty(['address', 'city', 'postal_code', 'province']) && $site->getOriginal('geocoded_at')) {
                $site->coordinates_verified_at = null;
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    public function recurringInterventionSeries(): HasMany
    {
        return $this->hasMany(RecurringInterventionSeries::class);
    }

    public function attendancePoints(): HasMany
    {
        return $this->hasMany(AttendancePoint::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    protected function fullAddress(): Attribute
    {
        return Attribute::get(fn (): string => collect([
            $this->address,
            trim(collect([$this->postal_code, $this->city])->filter()->implode(' ')),
            $this->province,
        ])->filter()->implode(', '));
    }

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'allowed_radius_meters' => 'integer',
            'require_gps' => 'boolean',
            'allow_nfc' => 'boolean',
            'allow_qr' => 'boolean',
            'active' => 'boolean',
            'keys_required' => 'boolean',
            'geocoded_at' => 'datetime',
            'coordinates_verified_at' => 'datetime',
        ];
    }
}
