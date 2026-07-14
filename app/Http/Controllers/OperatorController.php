<?php

namespace App\Http\Controllers;

use App\Enums\InterventionStatus;
use App\Models\AttendanceRecord;
use App\Models\Intervention;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OperatorController extends Controller
{
    public function index(Request $request): View
    {
        $operator = $request->user('tenant_web')->operator;
        abort_unless($operator?->active, 403);
        $interventions = Intervention::query()->with(['site.client', 'teamOperators'])->assignedTo($operator)->whereDate('scheduled_start', today())->orderBy('scheduled_start')->get();
        $personalActuals = AttendanceRecord::query()->where('operator_id', $operator->id)->whereIn('intervention_id', $interventions->pluck('id'))->where('type', 'end')->whereNotNull('paired_record_id')->latest('ended_at')->latest('id')->get()->unique('intervention_id')->keyBy('intervention_id');
        $freeInterventions = $interventions
            ->filter(fn (Intervention $intervention): bool => $intervention->site->active && in_array($intervention->status, [InterventionStatus::Scheduled, InterventionStatus::InProgress], true))
            ->map(function (Intervention $intervention) use ($operator): array {
                $last = AttendanceRecord::query()->where('intervention_id', $intervention->id)->where('operator_id', $operator->id)->latest('recorded_at')->latest('id')->first();

                return [
                    'public_id' => $intervention->public_id,
                    'title' => $intervention->title,
                    'status' => $intervention->status->value,
                    'personal_state' => $last?->type === 'start' ? 'in_progress' : 'not_started',
                    'action' => $last?->type === 'start' ? 'end' : 'start',
                    'scheduled_start' => $intervention->scheduled_start->toIso8601String(),
                    'scheduled_end' => $intervention->scheduled_end->toIso8601String(),
                    'site' => [
                        'public_id' => $intervention->site->public_id,
                        'name' => $intervention->site->name,
                        'client_name' => $intervention->site->client->company_name,
                        'address' => $intervention->site->full_address,
                        'latitude' => $intervention->site->latitude !== null ? (float) $intervention->site->latitude : null,
                        'longitude' => $intervention->site->longitude !== null ? (float) $intervention->site->longitude : null,
                        'allowed_radius_meters' => $intervention->site->allowed_radius_meters,
                        'require_gps' => $intervention->site->require_gps,
                        'has_active_attendance_point' => $intervention->site->attendancePoints()->active()->exists(),
                    ],
                ];
            })->values();

        return view('operator.home', compact('operator', 'interventions', 'freeInterventions', 'personalActuals'));
    }

    public function show(Request $request, string $tenant, string $intervention): View
    {
        $operator = $request->user('tenant_web')->operator;
        $intervention = Intervention::query()->with('teamOperators')->where('public_id', $intervention)->firstOrFail();
        abort_unless($operator && ($intervention->isAssignedTo($operator) || ($intervention->operator_id === null && $intervention->teamSize() === 0 && config('attendance.allow_unassigned_interventions'))), 403);

        $lastActual = AttendanceRecord::query()->where('intervention_id', $intervention->id)->where('operator_id', $operator->id)->where('type', 'end')->whereNotNull('paired_record_id')->latest('ended_at')->latest('id')->first();

        return view('operator.intervention', [
            'operator' => $operator,
            'intervention' => $intervention->load(['site.client', 'site.attachments' => fn ($query) => $query->where('is_operational', true)->where('is_confidential', false)->orderBy('title')]),
            'lastActual' => $lastActual,
        ]);
    }
}
