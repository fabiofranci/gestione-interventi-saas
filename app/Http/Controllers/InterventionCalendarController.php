<?php

namespace App\Http\Controllers;

use App\Enums\InterventionStatus;
use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Models\Intervention;
use App\Services\InterventionTeamService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InterventionCalendarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
            'operator_id' => ['nullable', 'integer', 'min:1'],
            'site_id' => ['nullable', 'integer', 'min:1'],
            'client_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::enum(InterventionStatus::class)],
        ]);
        [$start, $end] = $this->validatedInterval($data['start'], $data['end'], 370);

        $baseQuery = fn (): Builder => Intervention::query()
            ->where('scheduled_start', '<', $end)
            ->where('scheduled_end', '>', $start)
            ->with(['site.client', 'leaderOperator:id,name', 'teamOperators:id,name', 'recurringSeries:id,public_id,title,frequency,interval']);

        $allInRange = $baseQuery()->get();
        $events = $baseQuery()
            ->when($data['operator_id'] ?? null, fn (Builder $query, $id): Builder => $query->assignedTo((int) $id))
            ->when($data['site_id'] ?? null, fn (Builder $query, $id): Builder => $query->where('site_id', $id))
            ->when($data['client_id'] ?? null, fn (Builder $query, $id): Builder => $query->whereHas('site', fn (Builder $site): Builder => $site->where('client_id', $id)))
            ->when($data['status'] ?? null, fn (Builder $query, $status): Builder => $query->where('status', $status))
            ->orderBy('scheduled_start')
            ->get();

        return response()->json($events->map(fn (Intervention $intervention): array => $this->event($intervention, $allInRange))->values());
    }

    public function update(Request $request, InterventionTeamService $teams): JsonResponse
    {
        $this->authorizeAdmin($request);
        $publicId = $request->route('publicId');
        abort_unless(is_string($publicId) && filled($publicId), 404);
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'confirm_overlap' => ['sometimes', 'boolean'],
        ]);
        [$start, $end] = $this->validatedInterval($data['starts_at'], $data['ends_at'], 31);

        return DB::connection('tenant')->transaction(function () use ($request, $publicId, $teams, $data, $start, $end): JsonResponse {
            $intervention = Intervention::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();

            if (in_array($intervention->status, [InterventionStatus::Completed, InterventionStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['intervention' => 'Un intervento completato o annullato non può essere riprogrammato.']);
            }

            $operatorIds = collect($intervention->teamOperators()->pluck('operators.id'))
                ->push($intervention->operator_id)
                ->filter()
                ->unique()
                ->values()
                ->all();
            $overlaps = $teams->findOverlaps($intervention, $operatorIds, $start, $end);

            if ($overlaps !== [] && ! ($data['confirm_overlap'] ?? false)) {
                return response()->json([
                    'message' => 'La nuova programmazione si sovrappone ad altri interventi della squadra.',
                    'code' => 'overlap_confirmation_required',
                    'overlaps' => $overlaps,
                ], 409);
            }

            $intervention->update([
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'is_recurrence_exception' => $intervention->recurring_series_id ? true : $intervention->is_recurrence_exception,
                'recurrence_exception_reason' => $intervention->recurring_series_id ? ($intervention->recurrence_exception_reason ?: 'Cambio orario') : null,
                'updated_by' => $request->user('tenant_web')->id,
            ]);

            return response()->json([
                'message' => $overlaps === [] ? 'Programmazione aggiornata.' : 'Programmazione aggiornata con sovrapposizioni.',
                'overlap_warning' => $overlaps !== [],
                'overlaps' => $overlaps,
            ]);
        });
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user('tenant_web')?->is_admin && $request->user('tenant_web')?->active, 403);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function validatedInterval(string $start, string $end, int $maximumDays): array
    {
        $startsAt = CarbonImmutable::parse($start);
        $endsAt = CarbonImmutable::parse($end);

        if ($startsAt->diffInDays($endsAt) > $maximumDays) {
            throw ValidationException::withMessages(['end' => "L’intervallo non può superare {$maximumDays} giorni."]);
        }

        return [$startsAt, $endsAt];
    }

    private function event(Intervention $intervention, Collection $allInRange): array
    {
        $status = $intervention->status;
        $colors = $status->calendarColors();
        $operatorIds = $intervention->teamOperators->pluck('id')->push($intervention->operator_id)->filter()->unique();
        $overlap = $allInRange->contains(function (Intervention $candidate) use ($intervention, $operatorIds): bool {
            if ($candidate->is($intervention) || in_array($candidate->status, [InterventionStatus::Completed, InterventionStatus::Cancelled], true)) {
                return false;
            }

            $candidateIds = $candidate->teamOperators->pluck('id')->push($candidate->operator_id)->filter()->unique();

            return $operatorIds->intersect($candidateIds)->isNotEmpty()
                && $candidate->scheduled_start->lt($intervention->scheduled_end)
                && $candidate->scheduled_end->gt($intervention->scheduled_start);
        });
        $teamNames = $intervention->teamOperators->pluck('name')->values();
        $teamSize = $teamNames->count();
        $editable = ! in_array($status, [InterventionStatus::Completed, InterventionStatus::Cancelled], true);

        return [
            'id' => $intervention->public_id,
            'title' => $intervention->title,
            'start' => $intervention->scheduled_start->toIso8601String(),
            'end' => $intervention->scheduled_end->toIso8601String(),
            'url' => InterventionResource::getUrl('edit', ['record' => $intervention->public_id], panel: 'tenant'),
            'backgroundColor' => $colors['background'],
            'borderColor' => $overlap ? '#dc2626' : $colors['border'],
            'textColor' => $colors['text'],
            'classNames' => array_values(array_filter(['gi-calendar-event', 'status-'.$status->value, $overlap ? 'has-overlap' : null, $intervention->recurring_series_id ? 'is-recurring' : null, $intervention->is_recurrence_exception ? 'is-recurrence-exception' : null])),
            'editable' => $editable,
            'extendedProps' => [
                'public_id' => $intervention->public_id,
                'status' => $status->value,
                'status_label' => $status->label(),
                'client_name' => $intervention->site->client->company_name,
                'site_name' => $intervention->site->name,
                'address' => $intervention->site->full_address,
                'leader_name' => $intervention->teamLeader()?->name ?? $intervention->leaderOperator?->name,
                'team_size' => $teamSize,
                'team_summary' => $teamNames->implode(', '),
                'notes' => str($intervention->notes)->stripTags()->squish()->limit(180)->toString(),
                'overlap_warning' => $overlap,
                'editable' => $editable,
                'can_reschedule' => $editable,
                'recurring_series_public_id' => $intervention->recurringSeries?->public_id,
                'recurring_series_title' => $intervention->recurringSeries?->title,
                'recurrence_frequency' => $intervention->recurringSeries ? ($intervention->recurringSeries->interval === 1 ? 'Ogni settimana' : "Ogni {$intervention->recurringSeries->interval} settimane") : null,
                'is_recurring' => (bool) $intervention->recurring_series_id,
                'is_recurrence_exception' => $intervention->is_recurrence_exception,
                'recurrence_exception_reason' => $intervention->recurrence_exception_reason,
            ],
        ];
    }
}
