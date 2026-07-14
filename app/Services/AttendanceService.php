<?php

namespace App\Services;

use App\Enums\AttendanceMethod;
use App\Enums\InterventionStatus;
use App\Exceptions\InvalidAttendance;
use App\Models\AttendancePoint;
use App\Models\AttendanceRecord;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\OperatorDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    private const METHODS = ['nfc', 'qr', 'free', 'admin', 'app', 'manual'];

    public function __construct(private readonly InterventionActualsService $actuals, private readonly AttendanceAnomalyService $anomalies) {}

    public function start(Intervention $intervention, Operator $operator, string $method, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceToken, Request $request): AttendanceRecord
    {
        return $this->record('start', $intervention, $operator, $method, $point, $latitude, $longitude, $accuracy, $deviceToken, $request);
    }

    public function end(Intervention $intervention, Operator $operator, string $method, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceToken, Request $request): AttendanceRecord
    {
        return $this->record('end', $intervention, $operator, $method, $point, $latitude, $longitude, $accuracy, $deviceToken, $request);
    }

    public function free(string $type, Intervention $intervention, Operator $operator, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $reason, ?string $deviceToken, Request $request): AttendanceRecord
    {
        if (! in_array($type, ['start', 'end'], true)) {
            throw new InvalidAttendance('Tipo di timbratura non valido.');
        }

        return $this->record($type, $intervention, $operator, AttendanceMethod::Free->value, null, $latitude, $longitude, $accuracy, $deviceToken, $request, $reason);
    }

    private function record(string $type, Intervention $intervention, Operator $operator, string $method, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceToken, Request $request, ?string $reason = null): AttendanceRecord
    {
        if (! in_array($method, self::METHODS, true)) {
            throw new InvalidAttendance('Metodo di timbratura non valido.');
        }

        return DB::connection('tenant')->transaction(function () use ($type, $intervention, $operator, $method, $point, $latitude, $longitude, $accuracy, $deviceToken, $request, $reason): AttendanceRecord {
            $intervention = Intervention::query()->with('site')->lockForUpdate()->findOrFail($intervention->getKey());
            $operator = Operator::query()->active()->findOrFail($operator->getKey());
            if (! $intervention->site?->active) {
                throw new InvalidAttendance('Cantiere non attivo.');
            }
            $unassignedAllowed = ! $intervention->operator_id && $intervention->teamSize() === 0 && config('attendance.allow_unassigned_interventions');
            if (! $intervention->isAssignedTo($operator) && ($method === AttendanceMethod::Free->value || ! $unassignedAllowed)) {
                throw new InvalidAttendance('Intervento assegnato a un altro operatore.');
            }
            if (! $intervention->operator_id && $intervention->teamSize() === 0 && ! config('attendance.allow_unassigned_interventions')) {
                throw new InvalidAttendance('Intervento non assegnato.');
            }
            if ($point) {
                $point = AttendancePoint::query()->lockForUpdate()->find($point->getKey());
                if (! $point || $point->site_id !== $intervention->site_id || ! $point->active) {
                    throw new InvalidAttendance('Punto di timbratura non valido per questo intervento.');
                }
            }

            $last = AttendanceRecord::query()->where('intervention_id', $intervention->id)->where('operator_id', $operator->id)->latest('recorded_at')->latest('id')->lockForUpdate()->first();
            if ($type === 'start' && ($last?->type === 'start' || ! in_array($intervention->status, [InterventionStatus::Scheduled, InterventionStatus::InProgress], true))) {
                throw new InvalidAttendance('Intervento già avviato.');
            }
            if ($type === 'end' && ($last?->type !== 'start' || $intervention->status !== InterventionStatus::InProgress)) {
                throw new InvalidAttendance('Nessun intervento in corso da terminare.');
            }

            $hash = filled($deviceToken) ? hash('sha256', $deviceToken) : null;
            $assessment = $method === AttendanceMethod::Free->value
                ? $this->anomalies->assessFree($intervention, $operator, $latitude, $longitude, $accuracy, $hash, $reason)
                : $this->anomalies->assess($intervention, $operator, $point, $latitude, $longitude, $accuracy, $hash);
            if ($assessment['status'] === 'rejected') {
                throw new InvalidAttendance($assessment['reason'] ?? 'Timbratura rifiutata.');
            }

            $recordedAt = now();
            if ($type === 'end' && $last?->recorded_at?->gt($recordedAt)) {
                throw new InvalidAttendance('La fine della presenza non può precedere l’inizio.');
            }
            $record = AttendanceRecord::create([
                'intervention_id' => $intervention->id, 'operator_id' => $operator->id, 'site_id' => $intervention->site_id,
                'attendance_point_id' => $point?->id, 'type' => $type, 'method' => $method, 'reason' => filled($reason) ? trim($reason) : null, 'recorded_at' => $recordedAt,
                'attendance_scan_id' => $request->hasSession() ? $request->session()->get('attendance_scan_id') : null,
                'latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => $accuracy, 'distance_from_site' => $assessment['distance'],
                'device_token_hash' => $hash, 'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000), 'ip_address' => $request->ip(),
                'status' => $assessment['status'], 'anomaly_reason' => $assessment['reason'], 'anomaly_codes' => $assessment['codes'], 'anomaly_details' => $assessment['details'], 'created_by' => $request->user('tenant_web')?->getKey(),
                'metadata' => $intervention->operator_id ? null : ['unassigned_intervention' => true],
                'origin' => 'online', 'server_received_at' => now(), 'sync_status' => 'immediate',
            ]);
            if ($point) {
                $point->update(['last_used_at' => now()]);
            }
            if ($record->attendanceScan) {
                $record->attendanceScan->update(['operator_id' => $operator->id, 'intervention_id' => $intervention->id, 'authenticated' => true, 'resulted_in_attendance' => true, 'latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => $accuracy, 'distance_from_site' => $assessment['distance'], 'device_token_hash' => $hash, 'status' => $assessment['status'] === 'warning' ? 'warning' : 'attendance_created', 'anomaly_reasons' => $assessment['codes']]);
            }
            if ($hash) {
                $device = OperatorDevice::query()->firstOrCreate(
                    ['operator_id' => $operator->id, 'device_token_hash' => $hash],
                    ['first_seen_at' => now(), 'last_seen_at' => now()],
                );
                $device->update(['last_seen_at' => now(), 'browser' => mb_substr((string) $request->userAgent(), 0, 255)]);
            }
            $this->actuals->recordAttendance($record, $request->user('tenant_web'));

            return $record->refresh();
        });
    }
}
