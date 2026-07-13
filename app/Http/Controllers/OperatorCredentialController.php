<?php

namespace App\Http\Controllers;

use App\Enums\InterventionStatus;
use App\Models\AttendancePoint;
use App\Models\AttendanceScan;
use App\Models\Intervention;
use App\Services\AttendancePointTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorCredentialController extends Controller
{
    public function resolve(Request $request, string $tenant, AttendancePointTokenService $tokens): JsonResponse
    {
        $data = $request->validate(['payload' => ['required', 'string', 'max:80']]);
        $parsed = $tokens->parsePayload($data['payload']);
        if (! $parsed) {
            return response()->json(['message' => 'Payload non valido.'], 422);
        }

        $operator = $request->user('tenant_web')?->operator;
        abort_unless($operator?->active, 403, 'Utente non associato a un operatore attivo.');
        $point = $parsed['type'] === 'nfc' ? $tokens->resolveNfcTokenForAudit($parsed['code']) : $tokens->resolveQrTokenForAudit($parsed['code']);
        if (! $point) {
            return response()->json(['message' => 'Credenziale non riconosciuta.'], 404);
        }

        $enabled = $point->active && $point->site?->active && ($parsed['type'] === 'nfc' ? $point->nfc_enabled : $point->qr_enabled);
        $scan = $this->previewScan($request, $point, $operator->id, $parsed['type'], $enabled);
        if (! $enabled) {
            return response()->json(['message' => 'Punto o credenziale non attivi.'], 410);
        }

        $interventions = Intervention::query()->where('site_id', $point->site_id)
            ->where(fn ($query) => $query->assignedTo($operator)->orWhere(fn ($unassigned) => $unassigned->whereNull('operator_id')->whereDoesntHave('teamOperators')))
            ->whereDate('scheduled_start', today())
            ->whereIn('status', [InterventionStatus::Scheduled->value, InterventionStatus::InProgress->value])
            ->orderBy('scheduled_start')->get();

        return response()->json([
            'credential_type' => $parsed['type'],
            'scan_id' => $scan->id,
            'point' => ['public_id' => $point->public_id, 'name' => $point->name],
            'site' => ['public_id' => $point->site->public_id, 'name' => $point->site->name, 'address' => $point->site->full_address],
            'interventions' => $interventions->map(fn (Intervention $intervention): array => [
                'public_id' => $intervention->public_id, 'title' => $intervention->title, 'status' => $intervention->status->value,
                'scheduled_start' => $intervention->scheduled_start->toIso8601String(), 'scheduled_end' => $intervention->scheduled_end->toIso8601String(),
                'confirmation_url' => route('attendance.credential.show', ['type' => $parsed['type'], 'token' => $parsed['code']]),
            ])->values(),
        ]);
    }

    private function previewScan(Request $request, AttendancePoint $point, int $operatorId, string $type, bool $enabled): AttendanceScan
    {
        $key = "operator_payload_preview.{$type}.{$point->id}";
        $cached = $request->session()->get($key);
        if (is_array($cached) && now()->timestamp - ($cached['at'] ?? 0) < 30 && ($scan = AttendanceScan::query()->find($cached['id'] ?? null))) {
            return $scan;
        }

        $scan = AttendanceScan::create(['attendance_point_id' => $point->id, 'site_id' => $point->site_id, 'operator_id' => $operatorId, 'credential_type' => $type, 'scanned_at' => now(), 'authenticated' => true, 'resulted_in_attendance' => false, 'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000), 'status' => $enabled ? 'authenticated' : 'rejected', 'anomaly_reasons' => $enabled ? null : ['inactive_point'], 'metadata' => ['source' => 'operator_pwa_preview']]);
        $point->update([$type.'_last_used_at' => now(), 'last_used_at' => now()]);
        $request->session()->put($key, ['id' => $scan->id, 'at' => now()->timestamp]);

        return $scan;
    }
}
