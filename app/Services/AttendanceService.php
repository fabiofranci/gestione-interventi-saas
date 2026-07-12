<?php

namespace App\Services;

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
    private const METHODS = ['nfc', 'qr', 'app', 'manual'];

    public function __construct(private readonly InterventionService $interventions, private readonly GeoDistanceService $geo) {}

    public function start(Intervention $intervention, Operator $operator, string $method, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceToken, Request $request): AttendanceRecord
    {
        return $this->record('start', $intervention, $operator, $method, $point, $latitude, $longitude, $accuracy, $deviceToken, $request);
    }

    public function end(Intervention $intervention, Operator $operator, string $method, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceToken, Request $request): AttendanceRecord
    {
        return $this->record('end', $intervention, $operator, $method, $point, $latitude, $longitude, $accuracy, $deviceToken, $request);
    }

    private function record(string $type, Intervention $intervention, Operator $operator, string $method, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceToken, Request $request): AttendanceRecord
    {
        if (! in_array($method, self::METHODS, true)) {
            throw new InvalidAttendance('Metodo di timbratura non valido.');
        }

        return DB::connection('tenant')->transaction(function () use ($type, $intervention, $operator, $method, $point, $latitude, $longitude, $accuracy, $deviceToken, $request): AttendanceRecord {
            $intervention = Intervention::query()->with('site')->lockForUpdate()->findOrFail($intervention->getKey());
            $operator = Operator::query()->active()->findOrFail($operator->getKey());
            if ($intervention->operator_id && $intervention->operator_id !== $operator->id) {
                throw new InvalidAttendance('Intervento assegnato a un altro operatore.');
            }
            if (! $intervention->operator_id && ! config('attendance.allow_unassigned_interventions')) {
                throw new InvalidAttendance('Intervento non assegnato.');
            }
            if ($point && ($point->site_id !== $intervention->site_id || $point->active === false)) {
                throw new InvalidAttendance('Punto di timbratura non valido per questo intervento.');
            }

            $last = AttendanceRecord::query()->where('intervention_id', $intervention->id)->latest('recorded_at')->latest('id')->lockForUpdate()->first();
            if ($type === 'start' && ($last?->type === 'start' || $intervention->status !== InterventionStatus::Scheduled)) {
                throw new InvalidAttendance('Intervento già avviato.');
            }
            if ($type === 'end' && ($last?->type !== 'start' || $intervention->status !== InterventionStatus::InProgress)) {
                throw new InvalidAttendance('Nessun intervento in corso da terminare.');
            }

            [$status, $reason, $distance] = $this->gpsAssessment($intervention, $point, $latitude, $longitude, $accuracy);
            if ($status === 'rejected') {
                throw new InvalidAttendance($reason ?? 'Timbratura rifiutata.');
            }

            $type === 'start' ? $this->interventions->start($intervention, $request->user('tenant_web')) : $this->interventions->complete($intervention, null, $request->user('tenant_web'));
            $hash = filled($deviceToken) ? hash('sha256', $deviceToken) : null;
            $record = AttendanceRecord::create([
                'intervention_id' => $intervention->id, 'operator_id' => $operator->id, 'site_id' => $intervention->site_id,
                'attendance_point_id' => $point?->id, 'type' => $type, 'method' => $method, 'recorded_at' => now(),
                'latitude' => $latitude, 'longitude' => $longitude, 'accuracy' => $accuracy, 'distance_from_site' => $distance,
                'device_token_hash' => $hash, 'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000), 'ip_address' => $request->ip(),
                'status' => $status, 'anomaly_reason' => $reason, 'created_by' => $request->user('tenant_web')?->getKey(),
                'metadata' => $intervention->operator_id ? null : ['unassigned_intervention' => true],
            ]);
            if ($point) {
                $point->update(['last_used_at' => now()]);
            }
            if ($hash) {
                $device = OperatorDevice::query()->firstOrCreate(
                    ['operator_id' => $operator->id, 'device_token_hash' => $hash],
                    ['first_seen_at' => now(), 'last_seen_at' => now()],
                );
                $device->update(['last_seen_at' => now(), 'browser' => mb_substr((string) $request->userAgent(), 0, 255)]);
            }

            return $record;
        });
    }

    private function gpsAssessment(Intervention $intervention, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy): array
    {
        $site = $intervention->site;
        $required = $point?->require_gps ?? $site->require_gps;
        $warnings = [];
        if ($latitude === null || $longitude === null) {
            if ($required && ! config('attendance.allow_missing_gps')) {
                return ['rejected', 'Posizione GPS obbligatoria e non disponibile.', null];
            }

            return [$required ? 'warning' : 'valid', $required ? 'Posizione GPS non disponibile.' : null, null];
        }
        if ($site->latitude === null || $site->longitude === null) {
            return ['warning', 'Coordinate GPS del cantiere non configurate.', null];
        }
        $distance = $this->geo->distanceInMeters((float) $site->latitude, (float) $site->longitude, $latitude, $longitude);
        $radius = $point?->allowed_radius_meters ?? $site->allowed_radius_meters;
        if ($radius !== null && $distance > $radius) {
            $warnings[] = 'Distanza dal cantiere superiore al raggio consentito.';
        }
        if ($accuracy !== null && $accuracy > config('attendance.poor_accuracy_meters')) {
            $warnings[] = 'Precisione GPS superiore a 100 metri.';
        }
        if ($warnings && config('attendance.reject_outside_radius') && $radius !== null && $distance > $radius) {
            return ['rejected', implode(' ', $warnings), $distance];
        }

        return [$warnings ? 'warning' : 'valid', $warnings ? implode(' ', $warnings) : null, $distance];
    }
}
