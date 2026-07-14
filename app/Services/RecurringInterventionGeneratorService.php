<?php

namespace App\Services;

use App\Enums\InterventionPriority;
use App\Enums\InterventionStatus;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\RecurringInterventionSeries;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class RecurringInterventionGeneratorService
{
    public function __construct(private readonly InterventionTeamService $teams) {}

    /** @return array{created:int, skipped:int, ignored:int, errors:array<int, string>, dates:array<int, string>, dry_run:bool} */
    public function generate(RecurringInterventionSeries $series, ?CarbonInterface $until = null, bool $dryRun = false): array
    {
        $summary = ['created' => 0, 'skipped' => 0, 'ignored' => 0, 'errors' => [], 'dates' => [], 'dry_run' => $dryRun];

        if (! $series->isActive()) {
            $summary['ignored']++;

            return $summary;
        }

        return DB::connection('tenant')->transaction(function () use ($series, $until, $dryRun, $summary): array {
            $series = RecurringInterventionSeries::query()->with(['defaultOperators', 'defaultLeader'])->lockForUpdate()->findOrFail($series->id);
            $this->validateSeries($series);
            $dates = $this->dates($series, $until);

            foreach ($dates as $date) {
                $dateString = $date->toDateString();
                if (Intervention::query()->where('recurring_series_id', $series->id)->whereDate('recurrence_date', $dateString)->exists()) {
                    $summary['skipped']++;

                    continue;
                }

                if ($dryRun) {
                    $summary['created']++;
                    $summary['dates'][] = $dateString;

                    continue;
                }

                try {
                    DB::connection('tenant')->transaction(function () use ($series, $dateString): void {
                        $intervention = Intervention::query()->create([
                            'site_id' => $series->site_id,
                            'operator_id' => $series->default_leader_operator_id,
                            'title' => $series->title,
                            'description' => $series->description,
                            'scheduled_start' => $dateString.' '.$series->starts_at_time,
                            'scheduled_end' => $dateString.' '.$series->ends_at_time,
                            'status' => InterventionStatus::Scheduled,
                            'priority' => InterventionPriority::Normal,
                            'notes' => $series->notes,
                            'recurring_series_id' => $series->id,
                            'recurrence_date' => $dateString,
                            'recurrence_key' => $series->public_id.':'.$dateString,
                            'recurrence_generated_at' => now(),
                        ]);
                        $members = $series->defaultOperators->mapWithKeys(fn (Operator $operator): array => [$operator->id => ['role' => $operator->pivot->role]])->all();
                        $this->teams->syncTeam($intervention, $series->defaultLeader, $members, false);
                    });
                    $summary['created']++;
                    $summary['dates'][] = $dateString;
                } catch (QueryException $exception) {
                    if ($this->isUniqueViolation($exception)) {
                        $summary['skipped']++;
                    } else {
                        $summary['errors'][] = "{$dateString}: generazione non riuscita.";
                    }
                } catch (Throwable) {
                    $summary['errors'][] = "{$dateString}: generazione non riuscita.";
                }
            }

            if (! $dryRun && $dates !== []) {
                $series->update(['last_generated_until' => end($dates)->toDateString()]);
            }

            return $summary;
        });
    }

    /** @return array<int, CarbonImmutable> */
    public function dates(RecurringInterventionSeries $series, ?CarbonInterface $until = null, ?int $limit = null): array
    {
        if ($series->frequency !== 'weekly') {
            throw ValidationException::withMessages(['frequency' => 'La frequenza selezionata non è supportata.']);
        }

        $today = CarbonImmutable::today();
        $start = CarbonImmutable::parse($series->start_date)->startOfDay();
        $cursor = $start->greaterThan($today) ? $start : $today;
        $horizon = $until
            ? CarbonImmutable::parse($until)->startOfDay()
            : $today->addDays($series->generation_horizon_days);
        if ($series->end_date && CarbonImmutable::parse($series->end_date)->lessThan($horizon)) {
            $horizon = CarbonImmutable::parse($series->end_date)->startOfDay();
        }
        if ($cursor->greaterThan($horizon)) {
            return [];
        }

        $weekdays = collect($series->weekdays)->map(fn ($day): int => (int) $day)->unique()->sort()->values()->all();
        $referenceWeek = $start->startOfWeek(CarbonInterface::MONDAY);
        $dates = [];

        while ($cursor->lessThanOrEqualTo($horizon)) {
            $candidateWeek = $cursor->startOfWeek(CarbonInterface::MONDAY);
            $weeksSinceStart = intdiv($referenceWeek->diffInDays($candidateWeek), 7);
            if (in_array($cursor->dayOfWeekIso, $weekdays, true) && $weeksSinceStart % $series->interval === 0) {
                $dates[] = $cursor;
                if ($limit !== null && count($dates) >= $limit) {
                    break;
                }
            }
            $cursor = $cursor->addDay();
        }

        return $dates;
    }

    /** @return array<int, string> */
    public function preview(RecurringInterventionSeries $series, int $limit = 10): array
    {
        return array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $this->dates($series, null, $limit));
    }

    public function readableRule(RecurringInterventionSeries $series): string
    {
        $days = [1 => 'lunedì', 2 => 'martedì', 3 => 'mercoledì', 4 => 'giovedì', 5 => 'venerdì', 6 => 'sabato', 7 => 'domenica'];
        $labels = collect($series->weekdays)->map(fn ($day): string => $days[(int) $day] ?? '')->filter()->implode(' e ');
        $frequency = $series->interval === 1 ? 'Ogni settimana' : "Ogni {$series->interval} settimane";

        return "{$frequency}, {$labels}, dalle ".substr($series->starts_at_time, 0, 5).' alle '.substr($series->ends_at_time, 0, 5);
    }

    private function validateSeries(RecurringInterventionSeries $series): void
    {
        if ($series->interval < 1 || $series->interval > 3) {
            throw ValidationException::withMessages(['interval' => 'L’intervallo deve essere compreso tra 1 e 3 settimane.']);
        }
        if (blank($series->weekdays)) {
            throw ValidationException::withMessages(['weekdays' => 'Seleziona almeno un giorno della settimana.']);
        }
        if ($series->site->client_id !== $series->client_id) {
            throw ValidationException::withMessages(['site_id' => 'Il cantiere non appartiene al cliente selezionato.']);
        }
        if ($series->defaultOperators->contains(fn (Operator $operator): bool => ! $operator->active)) {
            throw ValidationException::withMessages(['default_team_member_ids' => 'La squadra predefinita contiene operatori non attivi.']);
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[0] ?? ''), ['23000', '23505'], true);
    }
}
