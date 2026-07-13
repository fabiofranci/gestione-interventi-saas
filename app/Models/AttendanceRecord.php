<?php

namespace App\Models;

use App\Enums\AttendanceMethod;
use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['public_id', 'intervention_id', 'operator_id', 'site_id', 'attendance_point_id', 'attendance_scan_id', 'type', 'method', 'reason', 'recorded_at', 'latitude', 'longitude', 'accuracy', 'distance_from_site', 'device_token_hash', 'user_agent', 'ip_address', 'status', 'anomaly_reason', 'anomaly_codes', 'anomaly_details', 'metadata', 'created_by', 'corrected_at', 'corrected_by', 'correction_reason', 'client_event_uuid', 'origin', 'client_recorded_at', 'server_received_at', 'client_timezone', 'client_utc_offset_minutes', 'sync_delay_seconds', 'sync_status', 'offline_authorization_date', 'offline_authorization_expires_at', 'local_sequence', 'client_last_server_time', 'client_last_sync_at', 'conflict_code', 'conflict_details'])]
class AttendanceRecord extends Model
{
    use BelongsToTenantDatabase, HasPublicId;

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
        return $this->belongsTo(AttendancePoint::class)->withTrashed();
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
        return ['method' => AttendanceMethod::class, 'recorded_at' => 'datetime', 'client_recorded_at' => 'datetime', 'server_received_at' => 'datetime', 'offline_authorization_date' => 'date', 'offline_authorization_expires_at' => 'datetime', 'client_last_server_time' => 'datetime', 'client_last_sync_at' => 'datetime', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'accuracy' => 'decimal:2', 'distance_from_site' => 'decimal:2', 'anomaly_codes' => 'array', 'anomaly_details' => 'array', 'metadata' => 'array', 'conflict_details' => 'array', 'corrected_at' => 'datetime'];
    }
}
