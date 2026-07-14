<?php

namespace App\Services;

use App\Enums\InterventionStatus;
use App\Exceptions\InvalidAttendance;
use App\Models\AttendanceRecord;
use App\Models\Intervention;
use App\Models\TenantUser;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class InterventionActualsService
{
    public function recordAttendance(AttendanceRecord $record, ?TenantUser $user = null): Intervention
    {
        return DB::connection('tenant')->transaction(function () use ($record, $user): Intervention {
            $record->refresh();
            $intervention = Intervention::query()->lockForUpdate()->findOrFail($record->intervention_id);

            if ($record->type === 'start') {
                $record->update(['started_at' => $record->recorded_at]);
            }

            return $this->recalculateInterventionActuals($intervention, $user);
        });
    }

    public function recalculateInterventionActuals(Intervention $intervention, ?TenantUser $user = null): Intervention
    {
        return DB::connection('tenant')->transaction(function () use ($intervention, $user): Intervention {
            $intervention = Intervention::query()->lockForUpdate()->findOrFail($intervention->id);
            $records = AttendanceRecord::query()
                ->where('intervention_id', $intervention->id)
                ->where('status', '!=', 'rejected')
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            AttendanceRecord::query()->where('intervention_id', $intervention->id)->where('type', 'end')->update([
                'paired_record_id' => null,
                'started_at' => null,
                'ended_at' => null,
                'duration_seconds' => null,
            ]);

            $open = [];
            $startedOperators = [];
            $completedOperators = [];
            $firstStartedAt = null;
            $lastEndedAt = null;
            $totalOperatorSeconds = 0;

            foreach ($records as $record) {
                if ($record->type === 'start') {
                    $record->update(['started_at' => $record->recorded_at]);
                    $open[$record->operator_id] = $record;
                    $startedOperators[$record->operator_id] = true;
                    $firstStartedAt = $firstStartedAt === null || $record->recorded_at->lt($firstStartedAt) ? $record->recorded_at : $firstStartedAt;

                    continue;
                }

                $start = $open[$record->operator_id] ?? null;
                if ($record->type !== 'end' || ! $start) {
                    continue;
                }
                if ($record->recorded_at->lt($start->recorded_at)) {
                    throw new InvalidAttendance('La fine della presenza non può precedere l’inizio.');
                }

                $durationSeconds = $start->recorded_at->diffInSeconds($record->recorded_at);
                $record->update([
                    'paired_record_id' => $start->id,
                    'started_at' => $start->recorded_at,
                    'ended_at' => $record->recorded_at,
                    'duration_seconds' => $durationSeconds,
                ]);
                unset($open[$record->operator_id]);
                $completedOperators[$record->operator_id] = true;
                $lastEndedAt = $lastEndedAt === null || $record->recorded_at->gt($lastEndedAt) ? $record->recorded_at : $lastEndedAt;
                $totalOperatorSeconds += $durationSeconds;
            }

            $status = $this->recalculatedStatus($intervention, count($open), count($completedOperators));
            $actualEnd = $status === InterventionStatus::Completed ? $lastEndedAt : null;
            if ($actualEnd && $firstStartedAt && $actualEnd->getTimestamp() <= $firstStartedAt->getTimestamp()) {
                $actualEnd = $firstStartedAt->copy()->addSecond();
            }

            $intervention->update([
                'status' => $status,
                'first_started_at' => $firstStartedAt,
                'last_ended_at' => $lastEndedAt,
                'actual_start' => $firstStartedAt ?? $intervention->actual_start,
                'actual_end' => $actualEnd,
                'total_work_seconds' => $firstStartedAt && $lastEndedAt ? $firstStartedAt->diffInSeconds($lastEndedAt) : 0,
                'total_operator_seconds' => $totalOperatorSeconds,
                'operators_started_count' => count($startedOperators),
                'operators_completed_count' => count($completedOperators),
                'open_attendances_count' => count($open),
                'updated_by' => $user?->id,
            ]);

            return $intervention->refresh();
        });
    }

    public function getInterventionActuals(Intervention $intervention): array
    {
        $intervention->refresh();

        return [
            'first_started_at' => $intervention->first_started_at,
            'last_ended_at' => $intervention->last_ended_at,
            'total_work_seconds' => $intervention->total_work_seconds,
            'total_work_minutes' => $intervention->total_work_minutes,
            'total_operator_seconds' => $intervention->total_operator_seconds,
            'total_operator_minutes' => $intervention->total_operator_minutes,
            'operators_started_count' => $intervention->operators_started_count,
            'operators_completed_count' => $intervention->operators_completed_count,
            'open_attendances_count' => $intervention->open_attendances_count,
        ];
    }

    public function completedAttendances(Intervention $intervention): Collection
    {
        return AttendanceRecord::query()
            ->with(['operator', 'pairedStart'])
            ->where('intervention_id', $intervention->id)
            ->where('type', 'end')
            ->whereNotNull('paired_record_id')
            ->orderBy('started_at')
            ->get();
    }

    private function recalculatedStatus(Intervention $intervention, int $openAttendances, int $completedAttendances): InterventionStatus
    {
        if (in_array($intervention->status, [InterventionStatus::Cancelled, InterventionStatus::Completed], true)) {
            return $intervention->status;
        }
        if ($openAttendances > 0) {
            return InterventionStatus::InProgress;
        }
        if ($completedAttendances > 0) {
            return InterventionStatus::Completed;
        }

        return $intervention->status;
    }
}
