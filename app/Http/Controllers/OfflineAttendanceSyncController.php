<?php

namespace App\Http\Controllers;

use App\Models\OfflineAttendanceAttempt;
use App\Services\OfflineAttendanceSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OfflineAttendanceSyncController extends Controller
{
    public function __invoke(Request $request, string $tenant, OfflineAttendanceSyncService $sync): JsonResponse
    {
        $operator = $request->user('tenant_web')?->operator;
        abort_unless($operator?->active, 403, 'Operatore attivo obbligatorio.');
        $data = $request->validate([
            'offline_authorization' => ['required', 'string', 'max:4096'],
            'device_public_id' => ['required', 'uuid'],
            'events' => ['required', 'array', 'min:1', 'max:'.config('attendance.offline_batch_limit')],
            'events.*.client_event_uuid' => ['required', 'uuid'],
            'events.*.intervention_public_id' => ['required', 'uuid'],
            'events.*.site_public_id' => ['required', 'uuid'],
            'events.*.attendance_point_public_id' => ['nullable', 'uuid'],
            'events.*.attendance_method' => ['nullable', Rule::in(['nfc', 'qr', 'free'])],
            'events.*.credential_type' => ['nullable', Rule::in(['nfc', 'qr', 'free'])],
            'events.*.credential_hash' => ['nullable', 'string', 'size:64'],
            'events.*.type' => ['required', Rule::in(['start', 'end'])],
            'events.*.client_recorded_at' => ['required', 'date'],
            'events.*.client_timezone' => ['required', 'string', 'max:100'],
            'events.*.client_utc_offset_minutes' => ['required', 'integer', 'between:-840,840'],
            'events.*.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'events.*.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'events.*.accuracy' => ['nullable', 'numeric', 'min:0'],
            'events.*.reason' => ['nullable', 'string', 'max:2000'],
            'events.*.local_sequence' => ['required', 'integer', 'min:1'],
            'events.*.last_server_time' => ['nullable', 'date'],
            'events.*.last_sync_at' => ['nullable', 'date'],
        ]);

        try {
            $results = $sync->sync($tenant, $operator, $data['device_public_id'], $data['offline_authorization'], $data['events'], $request);
            $events = collect($data['events'])->keyBy('client_event_uuid');
            foreach ($results as $result) {
                OfflineAttendanceAttempt::query()->firstOrCreate(['client_event_uuid' => $result['client_event_uuid']], ['operator_id' => $operator->id, 'device_public_id' => $data['device_public_id'], 'attendance_record_public_id' => $result['attendance_record_public_id'], 'status' => $result['status'], 'conflict_code' => $result['conflict_code'], 'anomaly_codes' => $result['anomaly_codes'], 'normalized_event' => $events->get($result['client_event_uuid'], []), 'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000), 'server_received_at' => now()]);
            }

            return response()->json(['results' => $results]);
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
