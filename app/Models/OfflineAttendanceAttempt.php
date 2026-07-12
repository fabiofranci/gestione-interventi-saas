<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['public_id', 'client_event_uuid', 'operator_id', 'device_public_id', 'attendance_record_public_id', 'status', 'conflict_code', 'anomaly_codes', 'normalized_event', 'ip_address', 'user_agent', 'server_received_at'])]
class OfflineAttendanceAttempt extends Model
{
    use BelongsToTenantDatabase, HasPublicId;

    protected $connection = 'tenant';

    protected function casts(): array
    {
        return ['anomaly_codes' => 'array', 'normalized_event' => 'array', 'server_received_at' => 'datetime'];
    }
}
