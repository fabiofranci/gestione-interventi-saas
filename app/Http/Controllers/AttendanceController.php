<?php

namespace App\Http\Controllers;

use App\Enums\InterventionStatus;
use App\Exceptions\InvalidAttendance;
use App\Models\AttendancePoint;
use App\Models\AttendanceScan;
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

    public function showCredential(Request $request, string $tenant, string $type, string $token): View|RedirectResponse
    {
        abort_unless(in_array($type, ['nfc', 'qr'], true), 404);
        $point = $type === 'nfc' ? $this->tokens->resolveNfcTokenForAudit($token) : $this->tokens->resolveQrTokenForAudit($token);
        abort_unless($point, 404);
        $enabled = $point->active && $point->site?->active && ($type === 'nfc' ? $point->nfc_enabled : $point->qr_enabled);
        $scan = $this->scan($request, $point, $type, $enabled);
        if (! $enabled) {
            abort(410, 'Credenziale disattivata.');
        }
        if (! $request->user('tenant_web')) {
            return redirect()->guest(route('operator.login'));
        }

        return $this->attendanceView($request, $point, $type, $token, $scan);
    }

    public function storeCredential(Request $request, string $tenant, string $type, string $token): RedirectResponse
    {
        abort_unless(in_array($type, ['nfc', 'qr'], true), 404);
        $point = $type === 'nfc' ? $this->tokens->resolveNfcToken($token) : $this->tokens->resolveQrToken($token);
        abort_unless($point && $point->active && ($type === 'nfc' ? $point->nfc_enabled : $point->qr_enabled), 410);

        return $this->storeAttendance($request, $point, $type);
    }

    /** @deprecated Compatibilità temporanea con i token unificati. */
    public function show(Request $request, string $tenant, string $token): View|RedirectResponse
    {
        $point = $this->tokens->resolve($token);
        abort_unless($point?->active && $point->site?->active, 404);
        $scan = $this->scan($request, $point, 'qr', true, ['legacy' => true]);
        if (! $request->user('tenant_web')) {
            return redirect()->guest(route('operator.login'));
        }

        return $this->attendanceView($request, $point, 'qr', $token, $scan, true);
    }

    public function store(Request $request, string $tenant, string $token): RedirectResponse
    {
        $point = $this->tokens->resolve($token);
        abort_unless($point?->active && $point->site?->active, 404);

        return $this->storeAttendance($request, $point, 'qr');
    }

    private function attendanceView(Request $request, AttendancePoint $point, string $method, string $token, AttendanceScan $scan, bool $legacy = false): View
    {
        $operator = $request->user('tenant_web')->operator;
        abort_unless($operator?->active, 403);
        $scan->update(['operator_id' => $operator->id, 'authenticated' => true, 'status' => 'authenticated']);
        $request->session()->put('attendance_scan_id', $scan->id);
        $interventions = Intervention::query()->with(['site.client', 'teamOperators'])->where('site_id', $point->site_id)->where(fn ($q) => $q->assignedTo($operator)->orWhere(fn ($unassigned) => $unassigned->whereNull('operator_id')->whereDoesntHave('teamOperators')))->whereDate('scheduled_start', today())->whereIn('status', [InterventionStatus::Scheduled->value, InterventionStatus::InProgress->value])->orderBy('scheduled_start')->get();

        return view('operator.attendance', compact('point', 'operator', 'interventions', 'method', 'token', 'legacy'));
    }

    private function storeAttendance(Request $request, AttendancePoint $point, string $method): RedirectResponse
    {
        $operator = $request->user('tenant_web')->operator;
        abort_unless($operator?->active, 403);
        $data = $request->validate(['intervention_id' => ['required', 'integer'], 'action' => ['required', Rule::in(['start', 'end'])], 'latitude' => ['nullable', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'numeric', 'between:-180,180'], 'accuracy' => ['nullable', 'numeric', 'min:0'], 'device_token' => ['nullable', 'string', 'min:32', 'max:255']]);
        $intervention = Intervention::query()->where('site_id', $point->site_id)->findOrFail($data['intervention_id']);
        try {
            $record = $this->attendance->{$data['action']}($intervention, $operator, $method, $point, isset($data['latitude']) ? (float) $data['latitude'] : null, isset($data['longitude']) ? (float) $data['longitude'] : null, isset($data['accuracy']) ? (float) $data['accuracy'] : null, $data['device_token'] ?? null, $request);
        } catch (InvalidAttendance $exception) {
            AttendanceScan::query()->find($request->session()->get('attendance_scan_id'))?->update(['status' => 'rejected', 'anomaly_reasons' => [$data['action'] === 'start' ? 'duplicate_start' : 'end_without_start']]);

            return back()->withErrors(['attendance' => $exception->getMessage()])->withInput();
        }

        $message = $record->type === 'start'
            ? 'Intervento iniziato.'
            : 'Intervento terminato. Durata personale: '.gmdate('H:i:s', $record->duration_seconds ?? 0).'.';

        return back()->with('success', $message);
    }

    private function scan(Request $request, AttendancePoint $point, string $type, bool $enabled, array $metadata = []): AttendanceScan
    {
        $key = "attendance_scan.{$type}.{$point->id}";
        $cached = $request->session()->get($key);
        if (is_array($cached) && now()->timestamp - ($cached['at'] ?? 0) < 30 && ($scan = AttendanceScan::query()->find($cached['id'] ?? null))) {
            return $scan;
        }
        $scan = AttendanceScan::create(['attendance_point_id' => $point->id, 'site_id' => $point->site_id, 'credential_type' => $type, 'scanned_at' => now(), 'authenticated' => (bool) $request->user('tenant_web'), 'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000), 'status' => $enabled ? 'opened' : 'rejected', 'anomaly_reasons' => $enabled ? null : ['inactive_point'], 'metadata' => $metadata]);
        $point->update([$type.'_last_used_at' => now(), 'last_used_at' => now()]);
        $request->session()->put($key, ['id' => $scan->id, 'at' => now()->timestamp]);

        return $scan;
    }
}
