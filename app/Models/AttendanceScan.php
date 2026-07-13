<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_point_id', 'site_id', 'operator_id', 'intervention_id', 'credential_type', 'scanned_at', 'authenticated', 'resulted_in_attendance', 'latitude', 'longitude', 'accuracy', 'distance_from_site', 'device_token_hash', 'ip_address', 'user_agent', 'status', 'anomaly_reasons', 'metadata'])]
class AttendanceScan extends Model
{
    use BelongsToTenantDatabase;

    protected $connection = 'tenant';

    public function attendancePoint(): BelongsTo
    {
        return $this->belongsTo(AttendancePoint::class)->withTrashed();
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime', 'authenticated' => 'boolean', 'resulted_in_attendance' => 'boolean', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'accuracy' => 'decimal:2', 'distance_from_site' => 'decimal:2', 'anomaly_reasons' => 'array', 'metadata' => 'array'];
    }
}
