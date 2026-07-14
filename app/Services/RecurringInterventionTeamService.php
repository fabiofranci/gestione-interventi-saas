<?php

namespace App\Services;

use App\Models\Operator;
use App\Models\RecurringInterventionSeries;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecurringInterventionTeamService
{
    private const ROLES = ['leader', 'member', 'support'];

    public function sync(RecurringInterventionSeries $series, ?Operator $leader, array $members): RecurringInterventionSeries
    {
        return DB::connection('tenant')->transaction(function () use ($series, $leader, $members): RecurringInterventionSeries {
            $series = RecurringInterventionSeries::query()->lockForUpdate()->findOrFail($series->id);
            $normalized = collect($members)->mapWithKeys(function ($value, $key): array {
                $id = is_array($value) ? ($value['operator_id'] ?? $key) : (is_numeric($value) ? $value : $key);
                $role = is_array($value) ? ($value['role'] ?? 'member') : 'member';
                if (! in_array($role, self::ROLES, true)) {
                    throw ValidationException::withMessages(['default_team_member_ids' => 'Ruolo squadra predefinita non valido.']);
                }

                return [(int) $id => ['role' => $role === 'leader' ? 'member' : $role, 'is_leader' => false]];
            });

            if ($leader) {
                if (! $leader->active) {
                    throw ValidationException::withMessages(['default_leader_operator_id' => 'Il caposquadra deve essere attivo.']);
                }
                $normalized->put($leader->id, ['role' => 'leader', 'is_leader' => true]);
            }

            $activeIds = Operator::query()->active()->whereIn('id', $normalized->keys())->pluck('id');
            if ($activeIds->count() !== $normalized->count()) {
                throw ValidationException::withMessages(['default_team_member_ids' => 'Sono assegnabili soltanto operatori attivi.']);
            }

            $series->defaultOperators()->sync($normalized->all());
            $series->update(['default_leader_operator_id' => $leader?->id]);

            return $series->refresh()->load('defaultOperators');
        });
    }
}
