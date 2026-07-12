<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['client_id', 'name', 'address', 'city', 'postal_code', 'province', 'latitude', 'longitude', 'allowed_radius_meters', 'require_gps', 'allow_nfc', 'allow_qr', 'active', 'contact_name', 'contact_phone', 'access_instructions', 'notes'])]
class Site extends Model
{
    use BelongsToTenantDatabase, SoftDeletes;

    protected $connection = 'tenant';

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    public function attendancePoints(): HasMany
    {
        return $this->hasMany(AttendancePoint::class);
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
        ];
    }
}
