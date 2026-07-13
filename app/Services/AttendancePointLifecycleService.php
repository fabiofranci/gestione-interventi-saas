<?php

namespace App\Services;

use App\Models\AttendancePoint;
use App\Models\OfflineAttendanceAttempt;
use Illuminate\Support\Facades\DB;

class AttendancePointLifecycleService
{
    public const DELETED = 'deleted';

    public const DEACTIVATED = 'deactivated';

    public function deleteOrDeactivate(AttendancePoint $point): string
    {
        return DB::connection('tenant')->transaction(function () use ($point): string {
            $point = AttendancePoint::query()->withTrashed()->lockForUpdate()->findOrFail($point->getKey());

            if ($this->hasOperationalHistory($point)) {
                $point->restore();
                $point->update([
                    'active' => false,
                    'revoked_at' => $point->revoked_at ?? now(),
                ]);

                return self::DEACTIVATED;
            }

            $point->forceDelete();

            return self::DELETED;
        });
    }

    public function deactivate(AttendancePoint $point): void
    {
        DB::connection('tenant')->transaction(function () use ($point): void {
            AttendancePoint::query()->withTrashed()->lockForUpdate()->findOrFail($point->getKey())->update([
                'active' => false,
                'revoked_at' => $point->revoked_at ?? now(),
            ]);
        });
    }

    public function reactivate(AttendancePoint $point): void
    {
        DB::connection('tenant')->transaction(function () use ($point): void {
            $point = AttendancePoint::query()->withTrashed()->lockForUpdate()->findOrFail($point->getKey());
            $point->restore();
            $point->update(['active' => true, 'revoked_at' => null]);
        });
    }

    public function hasOperationalHistory(AttendancePoint $point): bool
    {
        return $point->records()->exists()
            || $point->scans()->exists()
            || $point->last_used_at !== null
            || $point->nfc_last_used_at !== null
            || $point->qr_last_used_at !== null
            || OfflineAttendanceAttempt::query()
                ->where('normalized_event->attendance_point_public_id', $point->public_id)
                ->exists();
    }
}
