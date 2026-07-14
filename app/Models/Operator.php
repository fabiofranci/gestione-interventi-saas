<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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

    public function teamInterventions(): BelongsToMany
    {
        return $this->belongsToMany(Intervention::class, 'intervention_operator')->withPivot(['role', 'is_leader', 'assigned_at', 'notes'])->withTimestamps();
    }

    public function defaultRecurringSeries(): BelongsToMany
    {
        return $this->belongsToMany(RecurringInterventionSeries::class, 'recurring_intervention_operator')->withPivot(['role', 'is_leader'])->withTimestamps();
    }

    public function hasInterventionAssignment(Intervention $intervention): bool
    {
        return $intervention->operator_id === $this->id || $this->teamInterventions()->whereKey($intervention->id)->exists();
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(OperatorDevice::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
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
