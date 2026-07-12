<?php

namespace App\Http\Controllers;

use App\Enums\InterventionStatus;
use App\Exceptions\InvalidAttendance;
use App\Models\Intervention;
use App\Services\AttendancePointTokenService;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendancePointTokenService $tokens, private readonly AttendanceService $attendance) {}

    public function show(Request $request, string $tenant, string $token): View
    {
        $point = $this->resolveActivePoint($token);
        $operator = $request->user('tenant_web')->operator;
        abort_unless($operator?->active, 403);
        $method = in_array($request->query('method'), ['nfc', 'qr', 'app'], true) ? $request->query('method') : 'app';
        abort_if(($method === 'nfc' && ! $point->nfc_enabled) || ($method === 'qr' && ! $point->qr_enabled), 404);
        $interventions = Intervention::query()->with('site.client')->where('site_id', $point->site_id)
            ->where(fn ($q) => $q->where('operator_id', $operator->id)->orWhereNull('operator_id'))
            ->whereDate('scheduled_start', today())->whereIn('status', [InterventionStatus::Scheduled->value, InterventionStatus::InProgress->value])
            ->orderBy('scheduled_start')->get();

        return view('operator.attendance', compact('point', 'operator', 'interventions', 'method', 'token'));
    }

    public function store(Request $request, string $tenant, string $token): RedirectResponse
    {
        $point = $this->resolveActivePoint($token);
        $operator = $request->user('tenant_web')->operator;
        abort_unless($operator?->active, 403);
        $data = $request->validate([
            'intervention_id' => ['required', 'integer'], 'action' => ['required', Rule::in(['start', 'end'])],
            'method' => ['required', Rule::in(['nfc', 'qr', 'app'])], 'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'], 'accuracy' => ['nullable', 'numeric', 'min:0'], 'device_token' => ['nullable', 'string', 'min:32', 'max:255'],
        ]);
        abort_if(($data['method'] === 'nfc' && ! $point->nfc_enabled) || ($data['method'] === 'qr' && ! $point->qr_enabled), 404);
        $intervention = Intervention::query()->where('site_id', $point->site_id)->findOrFail($data['intervention_id']);
        try {
            $record = $this->attendance->{$data['action']}($intervention, $operator, $data['method'], $point, isset($data['latitude']) ? (float) $data['latitude'] : null, isset($data['longitude']) ? (float) $data['longitude'] : null, isset($data['accuracy']) ? (float) $data['accuracy'] : null, $data['device_token'] ?? null, $request);
        } catch (InvalidAttendance $exception) {
            return back()->withErrors(['attendance' => $exception->getMessage()])->withInput();
        }

        return back()->with('success', $record->type === 'start' ? 'Intervento iniziato.' : 'Intervento terminato.');
    }

    private function resolveActivePoint(string $token)
    {
        $point = $this->tokens->resolve($token);
        abort_unless($point?->active && $point->site?->active, 404);

        return $point;
    }
}
