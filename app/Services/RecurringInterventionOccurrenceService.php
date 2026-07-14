<?php

namespace App\Services;

use App\Enums\InterventionStatus;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\RecurringInterventionSeries;
use App\Models\TenantUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecurringInterventionOccurrenceService
{
    public function __construct(private readonly InterventionTeamService $teams) {}

    public function updateFutureUnmodified(RecurringInterventionSeries $series): int
    {
        return DB::connection('tenant')->transaction(function () use ($series): int {
            $series->load(['defaultOperators', 'defaultLeader']);
            $count = 0;
            $series->occurrences()->whereDate('recurrence_date', '>=', today())->where('is_recurrence_exception', false)
                ->whereNotIn('status', [InterventionStatus::Completed->value, InterventionStatus::Cancelled->value])
                ->orderBy('id')->eachById(function (Intervention $intervention) use ($series, &$count): void {
                    $date = $intervention->recurrence_date->toDateString();
                    $intervention->update([
                        'site_id' => $series->site_id,
                        'title' => $series->title,
                        'description' => $series->description,
                        'scheduled_start' => $date.' '.$series->starts_at_time,
                        'scheduled_end' => $date.' '.$series->ends_at_time,
                        'notes' => $series->notes,
                    ]);
                    $members = $series->defaultOperators->mapWithKeys(fn (Operator $operator): array => [$operator->id => ['role' => $operator->pivot->role]])->all();
                    $this->teams->syncTeam($intervention, $series->defaultLeader, $members, false);
                    $count++;
                });

            return $count;
        });
    }

    public function cancelFutureUnmodified(RecurringInterventionSeries $series, string $reason = 'Serie ricorrente disattivata'): int
    {
        return DB::connection('tenant')->transaction(function () use ($series, $reason): int {
            return $series->occurrences()->whereDate('recurrence_date', '>=', today())->where('is_recurrence_exception', false)
                ->whereNotIn('status', [InterventionStatus::Completed->value, InterventionStatus::Cancelled->value])
                ->update(['status' => InterventionStatus::Cancelled->value, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
        });
    }

    public function substituteOperator(Intervention $intervention, Operator $absent, Operator $replacement, string $reason, bool $preserveLeadership = true, ?TenantUser $actor = null): Intervention
    {
        return DB::connection('tenant')->transaction(function () use ($intervention, $absent, $replacement, $reason, $preserveLeadership, $actor): Intervention {
            $intervention = Intervention::query()->with('teamOperators')->lockForUpdate()->findOrFail($intervention->id);
            if (! $intervention->recurring_series_id) {
                throw ValidationException::withMessages(['intervention' => 'La sostituzione è disponibile soltanto per un intervento ricorrente.']);
            }
            if (! $replacement->active || $intervention->teamOperators->doesntContain('id', $absent->id)) {
                throw ValidationException::withMessages(['replacement_operator_id' => 'Seleziona un assente assegnato e un sostituto attivo.']);
            }
            if ($absent->is($replacement)) {
                throw ValidationException::withMessages(['replacement_operator_id' => 'Il sostituto deve essere diverso dall’operatore assente.']);
            }
            if (blank(trim($reason))) {
                throw ValidationException::withMessages(['absence_reason' => 'Il motivo della sostituzione è obbligatorio.']);
            }

            $absentMembership = $intervention->teamOperators->firstWhere('id', $absent->id);
            $members = $intervention->teamOperators->reject(fn (Operator $operator): bool => $operator->is($absent) || $operator->is($replacement))
                ->mapWithKeys(fn (Operator $operator): array => [$operator->id => ['role' => $operator->pivot->role]])->all();
            $members[$replacement->id] = ['role' => $absentMembership->pivot->is_leader ? 'member' : $absentMembership->pivot->role];
            $leader = $absentMembership->pivot->is_leader && $preserveLeadership ? $replacement : $intervention->teamLeader();
            $this->teams->syncTeam($intervention, $leader, $members, false);
            $intervention->update([
                'is_recurrence_exception' => true,
                'recurrence_exception_reason' => trim($reason),
                'updated_by' => $actor?->id,
            ]);

            return $intervention->refresh()->load('teamOperators');
        });
    }
}
