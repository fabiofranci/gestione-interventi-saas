<?php

namespace App\Http\Controllers;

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

        return view('operator.home', compact('operator', 'interventions'));
    }

    public function show(Request $request, string $tenant, string $intervention): View
    {
        $operator = $request->user('tenant_web')->operator;
        $intervention = Intervention::query()->with('teamOperators')->findOrFail($intervention);
        abort_unless($operator && ($intervention->isAssignedTo($operator) || ($intervention->operator_id === null && $intervention->teamSize() === 0 && config('attendance.allow_unassigned_interventions'))), 403);

        return view('operator.intervention', ['operator' => $operator, 'intervention' => $intervention->load('site.client')]);
    }
}
