<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidAttendance;
use App\Models\Intervention;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FreeAttendanceController extends Controller
{
    public function __invoke(Request $request, string $tenant, AttendanceService $attendance): JsonResponse
    {
        $operator = $request->user('tenant_web')?->operator;
        abort_unless($operator?->active, 403, 'Operatore attivo obbligatorio.');

        $data = $request->validate([
            'intervention_public_id' => ['required', 'uuid'],
            'type' => ['required', Rule::in(['start', 'end'])],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'device_token' => ['nullable', 'string', 'min:32', 'max:255'],
        ]);

        $intervention = Intervention::query()->with(['site', 'teamOperators'])->where('public_id', $data['intervention_public_id'])->firstOrFail();

        try {
            $record = $attendance->free(
                $data['type'],
                $intervention,
                $operator,
                isset($data['latitude']) ? (float) $data['latitude'] : null,
                isset($data['longitude']) ? (float) $data['longitude'] : null,
                isset($data['accuracy']) ? (float) $data['accuracy'] : null,
                $data['reason'] ?? null,
                $data['device_token'] ?? null,
                $request,
            );
        } catch (InvalidAttendance $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $intervention->refresh();

        return response()->json([
            'message' => $record->type === 'start' ? 'Intervento iniziato con timbratura libera.' : 'Intervento terminato con timbratura libera.',
            'intervention' => [
                'status' => $intervention->status->value,
                'status_label' => $intervention->status->label(),
            ],
            'record' => [
                'public_id' => $record->public_id,
                'type' => $record->type,
                'attendance_method' => $record->method->value,
                'origin' => $record->origin,
                'status' => $record->status,
                'started_at' => $record->started_at?->toIso8601String(),
                'ended_at' => $record->ended_at?->toIso8601String(),
                'duration_seconds' => $record->duration_seconds,
                'duration_minutes' => $record->duration_minutes,
                'distance_from_site' => $record->distance_from_site !== null ? (float) $record->distance_from_site : null,
                'accuracy' => $record->accuracy !== null ? (float) $record->accuracy : null,
                'anomaly_codes' => $record->anomaly_codes ?? [],
            ],
        ]);
    }
}
