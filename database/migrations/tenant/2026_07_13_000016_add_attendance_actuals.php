<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('tenant')->table('attendance_records', function (Blueprint $table): void {
            $table->unsignedBigInteger('paired_record_id')->nullable()->index();
            $table->dateTime('started_at')->nullable()->index();
            $table->dateTime('ended_at')->nullable()->index();
            $table->unsignedBigInteger('duration_seconds')->nullable();
        });

        Schema::connection('tenant')->table('interventions', function (Blueprint $table): void {
            $table->dateTime('first_started_at')->nullable()->index();
            $table->dateTime('last_ended_at')->nullable()->index();
            $table->unsignedBigInteger('total_work_seconds')->default(0);
            $table->unsignedBigInteger('total_operator_seconds')->default(0);
            $table->unsignedInteger('operators_started_count')->default(0);
            $table->unsignedInteger('operators_completed_count')->default(0);
            $table->unsignedInteger('open_attendances_count')->default(0);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::connection('tenant')->table('interventions', function (Blueprint $table): void {
            $table->dropIndex(['first_started_at']);
            $table->dropIndex(['last_ended_at']);
            $table->dropColumn(['first_started_at', 'last_ended_at', 'total_work_seconds', 'total_operator_seconds', 'operators_started_count', 'operators_completed_count', 'open_attendances_count']);
        });

        Schema::connection('tenant')->table('attendance_records', function (Blueprint $table): void {
            $table->dropIndex(['paired_record_id']);
            $table->dropIndex(['started_at']);
            $table->dropIndex(['ended_at']);
            $table->dropColumn(['paired_record_id', 'started_at', 'ended_at', 'duration_seconds']);
        });
    }

    private function backfill(): void
    {
        DB::connection('tenant')->table('interventions')->orderBy('id')->eachById(function (object $intervention): void {
            $records = DB::connection('tenant')->table('attendance_records')
                ->where('intervention_id', $intervention->id)
                ->where('status', '!=', 'rejected')
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->get(['id', 'operator_id', 'type', 'recorded_at']);
            $open = [];
            $startedOperators = [];
            $completedOperators = [];
            $firstStartedAt = null;
            $lastEndedAt = null;
            $totalOperatorSeconds = 0;

            foreach ($records as $record) {
                $recordedAt = CarbonImmutable::parse($record->recorded_at);

                if ($record->type === 'start') {
                    DB::connection('tenant')->table('attendance_records')->where('id', $record->id)->update(['started_at' => $recordedAt]);
                    $open[$record->operator_id] = $record;
                    $startedOperators[$record->operator_id] = true;
                    $firstStartedAt = $firstStartedAt === null || $recordedAt->lt($firstStartedAt) ? $recordedAt : $firstStartedAt;

                    continue;
                }

                $start = $open[$record->operator_id] ?? null;
                if ($record->type !== 'end' || ! $start) {
                    continue;
                }

                $startedAt = CarbonImmutable::parse($start->recorded_at);
                if ($recordedAt->lt($startedAt)) {
                    continue;
                }

                $duration = $startedAt->diffInSeconds($recordedAt);
                DB::connection('tenant')->table('attendance_records')->where('id', $record->id)->update([
                    'paired_record_id' => $start->id,
                    'started_at' => $startedAt,
                    'ended_at' => $recordedAt,
                    'duration_seconds' => $duration,
                ]);
                unset($open[$record->operator_id]);
                $completedOperators[$record->operator_id] = true;
                $lastEndedAt = $lastEndedAt === null || $recordedAt->gt($lastEndedAt) ? $recordedAt : $lastEndedAt;
                $totalOperatorSeconds += $duration;
            }

            $status = $intervention->status;
            if (! in_array($status, ['cancelled', 'completed'], true)) {
                $status = count($open) > 0 ? 'in_progress' : ($totalOperatorSeconds > 0 || count($completedOperators) > 0 ? 'completed' : $status);
            }

            DB::connection('tenant')->table('interventions')->where('id', $intervention->id)->update([
                'status' => $status,
                'first_started_at' => $firstStartedAt,
                'last_ended_at' => $lastEndedAt,
                'actual_start' => $firstStartedAt ?? $intervention->actual_start,
                'actual_end' => $status === 'completed' ? ($lastEndedAt ?? $intervention->actual_end) : null,
                'total_work_seconds' => $firstStartedAt && $lastEndedAt ? $firstStartedAt->diffInSeconds($lastEndedAt) : 0,
                'total_operator_seconds' => $totalOperatorSeconds,
                'operators_started_count' => count($startedOperators),
                'operators_completed_count' => count($completedOperators),
                'open_attendances_count' => count($open),
            ]);
        });
    }
};
