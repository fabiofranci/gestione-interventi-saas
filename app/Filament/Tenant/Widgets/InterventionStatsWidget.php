<?php

namespace App\Filament\Tenant\Widgets;

use App\Enums\InterventionStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScan;
use App\Models\Intervention;
use App\Models\OperatorDevice;
use App\Models\OfflineAttendanceAttempt;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InterventionStatsWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $completed = Intervention::query()->status(InterventionStatus::Completed)->whereDate('actual_end', today())->get();
        $average = $completed->avg('actual_duration_minutes');

        return [
            Stat::make('Operatori in intervento', Intervention::query()->status(InterventionStatus::InProgress)->whereNotNull('operator_id')->distinct()->count('operator_id'))->color('warning'),
            Stat::make('Timbrature oggi', AttendanceRecord::query()->whereDate('recorded_at', today())->count()),
            Stat::make('Scansioni NFC oggi', AttendanceScan::query()->whereDate('scanned_at', today())->where('credential_type', 'nfc')->count()),
            Stat::make('Scansioni QR oggi', AttendanceScan::query()->whereDate('scanned_at', today())->where('credential_type', 'qr')->count()),
            Stat::make('Anomalie GPS oggi', AttendanceRecord::query()->whereDate('recorded_at', today())->where(fn ($query) => $query->whereJsonContains('anomaly_codes', 'gps_missing')->orWhereJsonContains('anomaly_codes', 'outside_allowed_radius')->orWhereJsonContains('anomaly_codes', 'gps_low_accuracy'))->count())->color('danger'),
            Stat::make('Nuovi dispositivi (7 gg)', OperatorDevice::query()->where('first_seen_at', '>=', now()->subDays(7))->count()),
            Stat::make('Programmati senza timbratura', Intervention::query()->today()->status(InterventionStatus::Scheduled)->whereDoesntHave('attendanceRecords')->count())->color('gray'),
            Stat::make('Durata media oggi', $average === null ? '—' : round($average).' min')->color('success'),
            Stat::make('Timbrature offline oggi', AttendanceRecord::query()->whereDate('server_received_at', today())->where('origin', 'offline')->count()),
            Stat::make('Pending/conflitti ricevuti', OfflineAttendanceAttempt::query()->whereIn('status', ['rejected', 'conflict'])->count())->color('danger'),
            Stat::make('Ritardo medio sync', ($delay = AttendanceRecord::query()->where('origin', 'offline')->avg('sync_delay_seconds')) === null ? '—' : gmdate('H:i:s', (int) $delay)),
        ];
    }
}
