<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['intervention_id', 'operator_id', 'site_id', 'attendance_point_id', 'attendance_scan_id', 'type', 'method', 'recorded_at', 'latitude', 'longitude', 'accuracy', 'distance_from_site', 'device_token_hash', 'user_agent', 'ip_address', 'status', 'anomaly_reason', 'anomaly_codes', 'anomaly_details', 'metadata', 'created_by', 'corrected_at', 'corrected_by', 'correction_reason'])]
class AttendanceRecord extends Model
{
    use BelongsToTenantDatabase;

    protected $connection = 'tenant';

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function attendancePoint(): BelongsTo
    {
        return $this->belongsTo(AttendancePoint::class);
    }

    public function attendanceScan(): BelongsTo
    {
        return $this->belongsTo(AttendanceScan::class);
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(TenantUser::class, 'corrected_by');
    }

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'accuracy' => 'decimal:2', 'distance_from_site' => 'decimal:2', 'anomaly_codes' => 'array', 'anomaly_details' => 'array', 'metadata' => 'array', 'corrected_at' => 'datetime'];
    }
}
