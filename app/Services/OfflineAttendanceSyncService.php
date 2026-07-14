<?php

namespace App\Services;

use App\Enums\InterventionStatus;
use App\Models\AttendancePoint;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScan;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\OperatorDevice;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OfflineAttendanceSyncService
{
    public function __construct(private readonly OfflineAuthorizationService $authorizations, private readonly GeoDistanceService $geo, private readonly AttendanceAnomalyService $anomalies, private readonly InterventionActualsService $actuals) {}

    public function sync(string $tenant, Operator $operator, string $devicePublicId, string $authorizationToken, array $events, Request $request): array
    {
        $authorization = $this->authorizations->verify($authorizationToken, true);
        $device = OperatorDevice::query()->where('public_id', $devicePublicId)->where('operator_id', $operator->id)->first();
        $contextError = match (true) {
            $authorization['tenant'] !== $tenant => ['offline_device_mismatch', 'Autorizzazione riferita a un altro tenant.'],
            $authorization['operator'] !== $operator->public_id => ['offline_operator_not_assigned', 'Autorizzazione riferita a un altro operatore.'],
            ! $device || $authorization['device'] !== $devicePublicId => ['offline_device_mismatch', 'Dispositivo non corrispondente.'],
            (bool) $device?->revoked_at => ['offline_device_mismatch', 'Dispositivo revocato.'],
            default => null,
        };
        $indexed = collect($events)->values()->map(fn (array $event, int $index): array => $event + ['_received_order' => $index])->sortBy([['local_sequence', 'asc'], ['client_recorded_at', 'asc'], ['_received_order', 'asc']]);

        return $indexed->map(fn (array $event): array => $contextError ? $this->failure($event, 'rejected', $contextError[0], $contextError[1]) : $this->process($tenant, $operator, $device, $authorization, $event, $request))->values()->all();
    }

    private function process(string $tenant, Operator $operator, OperatorDevice $device, array $authorization, array $event, Request $request): array
    {
        return DB::connection('tenant')->transaction(function () use ($tenant, $operator, $device, $authorization, $event, $request): array {
            if ($existing = AttendanceRecord::query()->where('client_event_uuid', $event['client_event_uuid'])->first()) {
                return $this->result($existing, 'duplicate', ['duplicate_client_event'], 'Evento già ricevuto; nessuna nuova timbratura creata.');
            }
            $receivedAt = CarbonImmutable::now();
            $clientAt = CarbonImmutable::parse($event['client_recorded_at']);
            $delay = max(0, $clientAt->diffInSeconds($receivedAt, false));
            $warnings = ['offline_event'];
            if ($clientAt->timestamp > $receivedAt->timestamp + config('attendance.offline_future_tolerance_seconds')) {
                return $this->failure($event, 'conflict', 'client_clock_mismatch', 'Ora del dispositivo nel futuro oltre la tolleranza.');
            }
            if ($clientAt->timestamp > ($authorization['exp'] ?? 0) || $clientAt->toDateString() !== ($authorization['date'] ?? null)) {
                return $this->failure($event, 'rejected', 'offline_authorization_expired', 'Autorizzazione offline non valida all’ora dell’evento.');
            }
            if ($delay > config('attendance.offline_sync_delay_conflict_seconds')) {
                return $this->failure($event, 'conflict', 'sync_delayed', 'Ritardo di sincronizzazione superiore a 24 ore.');
            }
            if ($delay > config('attendance.offline_sync_delay_warning_seconds')) {
                $warnings[] = 'sync_delayed';
            }
            if (! empty($event['last_sync_at']) && $clientAt->lt(CarbonImmutable::parse($event['last_sync_at']))) {
                $warnings[] = 'client_time_before_last_sync';
            }
            $lastSequence = AttendanceRecord::query()->where('operator_id', $operator->id)->where('device_token_hash', $device->device_token_hash)->whereNotNull('local_sequence')->max('local_sequence');
            if ($lastSequence !== null && (int) $event['local_sequence'] <= (int) $lastSequence) {
                return $this->failure($event, 'conflict', 'offline_sequence_conflict', 'Sequenza locale già superata.');
            }
            $method = $event['attendance_method'] ?? $event['credential_type'] ?? null;
            if (! in_array($method, ['nfc', 'qr', 'free'], true)) {
                return $this->failure($event, 'rejected', 'invalid_credential', 'Metodo di timbratura offline non valido.');
            }
            $free = $method === 'free';
            $intervention = Intervention::query()->with('site')->where('public_id', $event['intervention_public_id'])->lockForUpdate()->first();
            $point = $free ? null : AttendancePoint::query()->with('site')->where('public_id', $event['attendance_point_public_id'] ?? null)->first();
            if (! $intervention || ! $intervention->site?->active || $intervention->site->public_id !== $event['site_public_id'] || (! $free && (! $point || $point->site_id !== $intervention->site_id))) {
                return $this->failure($event, 'rejected', 'stale_intervention_data', 'Riferimenti offline non più validi.');
            }
            if (! $intervention->isAssignedTo($operator)) {
                return $this->failure($event, 'rejected', 'offline_operator_not_assigned', 'Intervento non più assegnato all’operatore.');
            }
            if (! $free) {
                $currentHash = $method === 'nfc' ? $point->nfc_token_hash : $point->qr_token_hash;
                $revokedAt = $method === 'nfc' ? $point->nfc_revoked_at : $point->qr_revoked_at;
                $enabled = $point->active && ($method === 'nfc' ? $point->nfc_enabled : $point->qr_enabled);
                if (! filled($event['credential_hash'] ?? null) || ! hash_equals((string) $currentHash, (string) $event['credential_hash']) || ! $enabled) {
                    $code = $revokedAt && $revokedAt->lte($clientAt) ? 'credential_revoked_before_sync' : 'credential_revoked_after_client_time';
                    if (! $point->active) {
                        $code = 'attendance_point_inactive';
                    }

                    return $this->failure($event, $code === 'credential_revoked_after_client_time' ? 'conflict' : 'rejected', $code, 'Punto o credenziale revocati.');
                }
            }
            $last = AttendanceRecord::query()->where('intervention_id', $intervention->id)->where('operator_id', $operator->id)->whereIn('sync_status', ['immediate', 'synced', 'warning'])->latest('recorded_at')->latest('id')->first();
            if ($event['type'] === 'start' && ($last?->type === 'start' || ! in_array($intervention->status, [InterventionStatus::Scheduled, InterventionStatus::InProgress], true))) {
                return $this->failure($event, 'conflict', 'duplicate_start', 'Intervento già avviato.');
            }
            if ($event['type'] === 'end' && ($last?->type !== 'start' || $intervention->status !== InterventionStatus::InProgress)) {
                return $this->failure($event, 'conflict', 'end_without_start', 'Nessun avvio valido da terminare.');
            }
            if ($event['type'] === 'end' && $last?->recorded_at?->gt($clientAt)) {
                return $this->failure($event, 'conflict', 'client_clock_mismatch', 'La fine della presenza precede l’inizio.');
            }
            $latitude = isset($event['latitude']) ? (float) $event['latitude'] : null;
            $longitude = isset($event['longitude']) ? (float) $event['longitude'] : null;
            $accuracy = isset($event['accuracy']) ? (float) $event['accuracy'] : null;
            $distance = null;
            $anomalyDetails = null;
            if ($free) {
                $assessment = $this->anomalies->assessFree($intervention, $operator, $latitude, $longitude, $accuracy, $device->device_token_hash, $event['reason'] ?? null, $clientAt);
                if ($assessment['status'] === 'rejected') {
                    $code = collect(['free_attendance_reason_required', 'free_attendance_gps_missing', 'revoked_device', 'operator_not_assigned'])->first(fn (string $candidate): bool => in_array($candidate, $assessment['codes'], true)) ?? 'free_attendance';

                    return $this->failure($event, 'rejected', $code, $assessment['reason']);
                }
                $warnings = [...$warnings, ...$assessment['codes']];
                $distance = $assessment['distance'];
                $anomalyDetails = $assessment['details'];
            } else {
                if ($latitude === null || $longitude === null) {
                    if ($point->require_gps && ! config('attendance.allow_missing_gps')) {
                        return $this->failure($event, 'rejected', 'offline_gps_missing', 'GPS obbligatorio non disponibile.');
                    }
                    $warnings[] = 'offline_gps_missing';
                } elseif ($intervention->site->latitude !== null && $intervention->site->longitude !== null) {
                    $distance = $this->geo->distanceInMeters((float) $intervention->site->latitude, (float) $intervention->site->longitude, $latitude, $longitude);
                    if ($distance > ($point->allowed_radius_meters ?? $intervention->site->allowed_radius_meters)) {
                        $warnings[] = 'outside_allowed_radius';
                    }
                }
                if ($accuracy !== null && $accuracy > config('attendance.poor_accuracy_meters')) {
                    $warnings[] = 'gps_low_accuracy';
                }
            }
            $warnings = array_values(array_unique($warnings));
            $syncStatus = count($warnings) > 1 ? 'warning' : 'synced';
            $scan = $free ? null : AttendanceScan::create(['attendance_point_id' => $point->id, 'site_id' => $intervention->site_id, 'operator_id' => $operator->id, 'intervention_id' => $intervention->id, 'credential_type' => $method, 'scanned_at' => $receivedAt, 'authenticated' => true, 'resulted_in_attendance' => true, 'latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => $accuracy, 'distance_from_site' => $distance, 'device_token_hash' => $device->device_token_hash, 'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000), 'status' => $syncStatus === 'warning' ? 'warning' : 'attendance_created', 'anomaly_reasons' => $warnings, 'metadata' => ['origin' => 'offline', 'client_event_uuid' => $event['client_event_uuid']]]);
            $record = AttendanceRecord::create(['intervention_id' => $intervention->id, 'operator_id' => $operator->id, 'site_id' => $intervention->site_id, 'attendance_point_id' => $point?->id, 'attendance_scan_id' => $scan?->id, 'type' => $event['type'], 'method' => $method, 'reason' => filled($event['reason'] ?? null) ? trim($event['reason']) : null, 'recorded_at' => $clientAt, 'latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => $accuracy, 'distance_from_site' => $distance, 'device_token_hash' => $device->device_token_hash, 'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000), 'ip_address' => $request->ip(), 'status' => $syncStatus === 'warning' ? 'warning' : 'valid', 'anomaly_codes' => $warnings, 'anomaly_details' => $anomalyDetails, 'anomaly_reason' => collect($warnings)->map(fn ($code) => $this->anomalies->label($code))->implode(' '), 'metadata' => ['normalized_event' => collect($event)->except(['offline_authorization', '_received_order'])->all(), 'tenant' => $tenant], 'client_event_uuid' => $event['client_event_uuid'], 'origin' => 'offline', 'client_recorded_at' => $clientAt, 'server_received_at' => $receivedAt, 'client_timezone' => $event['client_timezone'], 'client_utc_offset_minutes' => $event['client_utc_offset_minutes'], 'sync_delay_seconds' => $delay, 'sync_status' => $syncStatus, 'offline_authorization_date' => $authorization['date'], 'offline_authorization_expires_at' => CarbonImmutable::createFromTimestamp($authorization['exp']), 'local_sequence' => $event['local_sequence'], 'client_last_server_time' => $event['last_server_time'] ?? null, 'client_last_sync_at' => $event['last_sync_at'] ?? null]);
            $this->actuals->recordAttendance($record, $request->user('tenant_web'));

            return $this->result($record->refresh(), $syncStatus, $warnings, $syncStatus === 'warning' ? 'Timbratura sincronizzata con anomalie.' : 'Timbratura sincronizzata.');
        });
    }

    private function failure(array $event, string $status, string $code, string $message): array
    {
        return ['client_event_uuid' => $event['client_event_uuid'] ?? null, 'status' => $status, 'attendance_record_public_id' => null, 'recorded_at' => null, 'server_received_at' => now()->toIso8601String(), 'sync_delay_seconds' => null, 'warnings' => [], 'anomaly_codes' => [$code], 'conflict_code' => in_array($status, ['conflict', 'rejected']) ? $code : null, 'message' => $message];
    }

    private function result(AttendanceRecord $record, string $status, array $warnings, string $message): array
    {
        return ['client_event_uuid' => $record->client_event_uuid, 'status' => $status, 'attendance_record_public_id' => $record->public_id, 'recorded_at' => $record->recorded_at?->toIso8601String(), 'server_received_at' => $record->server_received_at?->toIso8601String(), 'sync_delay_seconds' => $record->sync_delay_seconds, 'duration_seconds' => $record->duration_seconds, 'warnings' => $warnings, 'anomaly_codes' => $record->anomaly_codes ?? [], 'conflict_code' => $record->conflict_code, 'message' => $message];
    }
}
