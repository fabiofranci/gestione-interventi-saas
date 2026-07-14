<?php

namespace App\Services;

use App\Enums\InterventionStatus;
use App\Models\Intervention;
use App\Models\Operator;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InterventionTeamService
{
    private const ROLES = ['leader', 'member', 'support'];

    public function syncTeam(Intervention $intervention, ?Operator $leader, array $members, bool $markRecurrenceException = true): Intervention
    {
        return DB::connection('tenant')->transaction(function () use ($intervention, $leader, $members, $markRecurrenceException): Intervention {
            $intervention = Intervention::query()->lockForUpdate()->findOrFail($intervention->id);
            $this->ensureMutable($intervention);
            $normalized = collect($members)->mapWithKeys(function ($value, $key): array {
                $id = is_array($value) ? ($value['operator_id'] ?? $key) : (is_numeric($value) ? $value : $key);
                $role = is_array($value) ? ($value['role'] ?? 'member') : 'member';
                if (! in_array($role, self::ROLES, true)) {
                    throw ValidationException::withMessages(['team' => 'Ruolo squadra non valido.']);
                }
                if ($role === 'leader') {
                    $role = 'member';
                }

                return [(int) $id => ['role' => $role, 'is_leader' => false, 'assigned_at' => now(), 'notes' => is_array($value) ? ($value['notes'] ?? null) : null]];
            });
            if ($leader) {
                abort_unless($leader->active, 422, 'Il caposquadra deve essere attivo.');
                $normalized->put($leader->id, ['role' => 'leader', 'is_leader' => true, 'assigned_at' => now(), 'notes' => $normalized->get($leader->id)['notes'] ?? null]);
            }
            $activeIds = Operator::query()->active()->whereIn('id', $normalized->keys())->pluck('id');
            if ($activeIds->count() !== $normalized->count()) {
                throw ValidationException::withMessages(['team' => 'Sono assegnabili soltanto operatori attivi.']);
            }
            $current = $intervention->teamOperators()->get()->mapWithKeys(fn (Operator $operator): array => [$operator->id => ['role' => $operator->pivot->role, 'is_leader' => (bool) $operator->pivot->is_leader]])->sortKeys()->all();
            $target = $normalized->map(fn (array $item): array => ['role' => $item['role'], 'is_leader' => $item['is_leader']])->sortKeys()->all();
            $teamChanged = $current !== $target || $intervention->operator_id !== $leader?->id;
            $intervention->teamOperators()->sync($normalized->all());
            $intervention->update([
                'operator_id' => $leader?->id,
                'is_recurrence_exception' => $intervention->recurring_series_id && $markRecurrenceException && $teamChanged ? true : $intervention->is_recurrence_exception,
                'recurrence_exception_reason' => $intervention->recurring_series_id && $markRecurrenceException && $teamChanged ? ($intervention->recurrence_exception_reason ?: 'Modifica squadra') : $intervention->recurrence_exception_reason,
            ]);

            return $intervention->refresh()->load('teamOperators');
        });
    }

    public function assignLeader(Intervention $intervention, Operator $operator): Intervention
    {
        $members = $intervention->teamOperators->mapWithKeys(fn (Operator $member) => [$member->id => ['role' => $member->pivot->role, 'notes' => $member->pivot->notes]])->all();

        return $this->syncTeam($intervention, $operator, $members);
    }

    public function addMember(Intervention $intervention, Operator $operator, string $role = 'member'): Intervention
    {
        $members = $intervention->teamOperators->mapWithKeys(fn (Operator $member) => [$member->id => ['role' => $member->pivot->role, 'notes' => $member->pivot->notes]])->all();
        $members[$operator->id] = ['role' => $role];

        return $this->syncTeam($intervention, $intervention->leaderOperator, $members);
    }

    public function removeMember(Intervention $intervention, Operator $operator): Intervention
    {
        $members = $intervention->teamOperators->reject(fn (Operator $member) => $member->is($operator))->mapWithKeys(fn (Operator $member) => [$member->id => ['role' => $member->pivot->role, 'notes' => $member->pivot->notes]])->all();

        return $this->syncTeam($intervention, $intervention->operator_id === $operator->id ? null : $intervention->leaderOperator, $members);
    }

    public function isAssigned(Intervention $intervention, Operator $operator): bool
    {
        return $intervention->isAssignedTo($operator);
    }

    public function validateOverlaps(Intervention $intervention, array $operatorIds): array
    {
        return $this->findOverlaps($intervention, $operatorIds, $intervention->scheduled_start, $intervention->scheduled_end);
    }

    public function findOverlaps(Intervention $intervention, array $operatorIds, CarbonInterface $startsAt, CarbonInterface $endsAt): array
    {
        if ($operatorIds === []) {
            return [];
        }

        return Intervention::query()
            ->whereKeyNot($intervention->id)
            ->whereNotIn('status', [InterventionStatus::Completed->value, InterventionStatus::Cancelled->value])
            ->where(fn ($query) => $query->whereIn('operator_id', $operatorIds)->orWhereHas('teamOperators', fn ($team) => $team->whereIn('operators.id', $operatorIds)))
            ->where('scheduled_start', '<', $endsAt)
            ->where('scheduled_end', '>', $startsAt)
            ->with('teamOperators:id,name')
            ->get()
            ->map(fn (Intervention $overlap) => [
                'intervention_public_id' => $overlap->public_id,
                'title' => $overlap->title,
                'operators' => collect($overlap->teamOperators->whereIn('id', $operatorIds)->pluck('name'))->values()->all(),
            ])->all();
    }

    private function ensureMutable(Intervention $intervention): void
    {
        if (in_array($intervention->status, [InterventionStatus::Completed, InterventionStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['team' => 'La squadra di un intervento concluso non può essere modificata senza procedura amministrativa esplicita.']);
        }
    }
}
