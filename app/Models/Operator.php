<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['public_id', 'tenant_user_id', 'name', 'email', 'phone', 'fiscal_code', 'employee_code', 'active', 'notes'])]
class Operator extends Model
{
    use BelongsToTenantDatabase, HasPublicId, SoftDeletes;

    protected $connection = 'tenant';

    public function tenantUser(): BelongsTo
    {
        return $this->belongsTo(TenantUser::class, 'tenant_user_id');
    }

    public function interventions(): HasMany
    {
        return $this->hasMany(Intervention::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(OperatorDevice::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
