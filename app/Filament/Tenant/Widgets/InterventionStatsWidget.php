<?php

namespace App\Filament\Tenant\Widgets;

use App\Enums\AttendanceMethod;
use App\Enums\InterventionStatus;
use App\Filament\Tenant\Resources\Operators\OperatorResource;
use App\Models\Attachment;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScan;
use App\Models\Intervention;
use App\Models\OfflineAttendanceAttempt;
use App\Models\Operator;
use App\Models\OperatorDevice;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class InterventionStatsWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $completed = Intervention::query()->status(InterventionStatus::Completed)->whereDate('actual_end', today())->get();
        $average = $completed->avg(fn (Intervention $intervention): float => $intervention->total_work_seconds / 60);
        $operatorSeconds = (int) $completed->sum('total_operator_seconds');
        $expectedMembers = DB::connection('tenant')->table('intervention_operator')->count();
        $membersWithAttendance = AttendanceRecord::query()->whereDate('recorded_at', today())->distinct()->count('operator_id');
        $openPresences = Intervention::query()->sum('open_attendances_count');

        return [
            Stat::make('Operatori in intervento', Intervention::query()->status(InterventionStatus::InProgress)->whereNotNull('operator_id')->distinct()->count('operator_id'))->color('warning'),
            Stat::make('Timbrature oggi', AttendanceRecord::query()->whereDate('recorded_at', today())->count()),
            Stat::make('Timbrature libere oggi', AttendanceRecord::query()->whereDate('recorded_at', today())->where('method', AttendanceMethod::Free->value)->count())->color('warning'),
            Stat::make('Scansioni NFC oggi', AttendanceScan::query()->whereDate('scanned_at', today())->where('credential_type', 'nfc')->count()),
            Stat::make('Scansioni QR oggi', AttendanceScan::query()->whereDate('scanned_at', today())->where('credential_type', 'qr')->count()),
            Stat::make('Anomalie GPS oggi', AttendanceRecord::query()->whereDate('recorded_at', today())->where(fn ($query) => $query->whereJsonContains('anomaly_codes', 'gps_missing')->orWhereJsonContains('anomaly_codes', 'outside_allowed_radius')->orWhereJsonContains('anomaly_codes', 'gps_low_accuracy'))->count())->color('danger'),
            Stat::make('Nuovi dispositivi (7 gg)', OperatorDevice::query()->where('first_seen_at', '>=', now()->subDays(7))->count()),
            Stat::make('Programmati senza timbratura', Intervention::query()->today()->status(InterventionStatus::Scheduled)->whereDoesntHave('attendanceRecords')->count())->color('gray'),
            Stat::make('Durata media oggi', $average === null ? '—' : round($average).' min')->color('success'),
            Stat::make('Ore uomo completate oggi', sprintf('%02d:%02d', intdiv($operatorSeconds, 3600), intdiv($operatorSeconds % 3600, 60)))->color('success'),
            Stat::make('Timbrature offline oggi', AttendanceRecord::query()->whereDate('server_received_at', today())->where('origin', 'offline')->count()),
            Stat::make('Pending/conflitti ricevuti', OfflineAttendanceAttempt::query()->whereIn('status', ['rejected', 'conflict'])->count())->color('danger'),
            Stat::make('Ritardo medio sync', ($delay = AttendanceRecord::query()->where('origin', 'offline')->avg('sync_delay_seconds')) === null ? '—' : gmdate('H:i:s', (int) $delay)),
            Stat::make('Interventi con squadra', Intervention::query()->has('teamOperators', '>', 1)->count()),
            Stat::make('Membri previsti', $expectedMembers),
            Stat::make('Membri con timbratura oggi', $membersWithAttendance),
            Stat::make('Presenze aperte', $openPresences)->color('warning'),
            Stat::make('Membri mancanti', max(0, $expectedMembers - $membersWithAttendance))->color('danger'),
            Stat::make('Documenti operatori scaduti', Attachment::query()->where('attachable_type', (new Operator)->getMorphClass())->whereDate('expires_at', '<', today())->count())->color('danger')->url(OperatorResource::getUrl('index')),
            Stat::make('Documenti in scadenza (30 gg)', Attachment::query()->where('attachable_type', (new Operator)->getMorphClass())->whereBetween('expires_at', [today(), today()->addDays(30)])->count())->color('warning')->url(OperatorResource::getUrl('index')),
        ];
    }
}
