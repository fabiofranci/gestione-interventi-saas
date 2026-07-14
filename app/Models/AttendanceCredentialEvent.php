<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_point_id', 'tenant_user_id', 'credential_type', 'action', 'occurred_at', 'metadata'])]
class AttendanceCredentialEvent extends Model
{
    use BelongsToTenantDatabase;

    protected $connection = 'tenant';

    public function attendancePoint(): BelongsTo
    {
        return $this->belongsTo(AttendancePoint::class);
    }

    public function tenantUser(): BelongsTo
    {
        return $this->belongsTo(TenantUser::class);
    }

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
