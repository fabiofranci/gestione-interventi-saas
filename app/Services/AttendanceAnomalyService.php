<?php

namespace App\Services;

use App\Models\AttendancePoint;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\OperatorDevice;
use Carbon\CarbonInterface;

class AttendanceAnomalyService
{
    private const LABELS = [
        'gps_missing' => 'Posizione GPS non disponibile.',
        'site_coordinates_missing' => 'Coordinate GPS del cantiere non configurate.',
        'outside_allowed_radius' => 'Distanza dal cantiere superiore al raggio consentito.',
        'gps_low_accuracy' => 'Precisione GPS superiore a 100 metri.',
        'new_device' => 'Dispositivo non ancora conosciuto.',
        'revoked_device' => 'Dispositivo revocato.',
        'operator_not_assigned' => 'Intervento non assegnato all’operatore.',
        'schedule_mismatch' => 'Timbratura fuori dalla finestra programmata.',
        'duplicate_start' => 'Intervento già avviato.',
        'end_without_start' => 'Nessun ingresso aperto per questo intervento.',
        'inactive_point' => 'Punto o credenziale di timbratura disattivati.',
        'invalid_credential' => 'Credenziale non valida.',
        'offline_event' => 'Evento registrato offline.',
        'offline_authorization_expired' => 'Autorizzazione offline scaduta.',
        'client_clock_mismatch' => 'Orologio del dispositivo incoerente.',
        'client_time_before_last_sync' => 'Ora dispositivo precedente all’ultima sincronizzazione.',
        'sync_delayed' => 'Sincronizzazione ritardata.',
        'duplicate_client_event' => 'Evento client già ricevuto.',
        'offline_sequence_conflict' => 'Sequenza locale incoerente.',
        'credential_revoked_before_sync' => 'Credenziale revocata prima della timbratura.',
        'credential_revoked_after_client_time' => 'Credenziale revocata dopo l’ora dichiarata dal dispositivo.',
        'stale_intervention_data' => 'Dati intervento locali non aggiornati.',
        'offline_gps_missing' => 'GPS offline non disponibile.',
        'offline_point_inactive' => 'Punto offline non più attivo.',
        'offline_operator_not_assigned' => 'Intervento non più assegnato all’operatore.',
        'offline_device_mismatch' => 'Dispositivo diverso da quello autorizzato.',
        'free_attendance' => 'Timbratura libera senza NFC o QR.',
        'free_attendance_outside_radius' => 'Timbratura libera fuori dal raggio consentito.',
        'free_attendance_gps_missing' => 'GPS non disponibile per la timbratura libera.',
        'free_attendance_low_accuracy' => 'Precisione GPS insufficiente per la timbratura libera.',
        'free_attendance_reason_required' => 'Motivazione obbligatoria per questa timbratura libera.',
        'attendance_point_inactive' => 'Punto di timbratura non attivo.',
        'no_active_attendance_point' => 'Nessun punto di timbratura attivo per il cantiere.',
    ];

    public function __construct(private readonly GeoDistanceService $geo) {}

    public function assess(Intervention $intervention, Operator $operator, ?AttendancePoint $point, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceHash, ?CarbonInterface $recordedAt = null): array
    {
        $codes = [];
        $details = [];
        $distance = null;
        $site = $intervention->site;
        $required = $point?->require_gps ?? $site->require_gps;
        if ($latitude === null || $longitude === null) {
            if ($required) {
                $codes[] = 'gps_missing';
            }
        } elseif ($site->latitude === null || $site->longitude === null) {
            $codes[] = 'site_coordinates_missing';
        } else {
            $distance = $this->geo->distanceInMeters((float) $site->latitude, (float) $site->longitude, $latitude, $longitude);
            $radius = $point?->allowed_radius_meters ?? $site->allowed_radius_meters;
            if ($radius !== null && $distance > $radius) {
                $codes[] = 'outside_allowed_radius';
                $details['allowed_radius_meters'] = $radius;
            }
        }
        if ($accuracy !== null && $accuracy > config('attendance.poor_accuracy_meters')) {
            $codes[] = 'gps_low_accuracy';
        }
        if (! $intervention->isAssignedTo($operator)) {
            $codes[] = 'operator_not_assigned';
        }
        $recordedAt ??= now();
        if ($recordedAt->lt($intervention->scheduled_start->copy()->subHours(2)) || $recordedAt->gt($intervention->scheduled_end->copy()->addHours(4))) {
            $codes[] = 'schedule_mismatch';
        }
        if ($deviceHash) {
            $device = OperatorDevice::query()->where('operator_id', $operator->id)->where('device_token_hash', $deviceHash)->first();
            if (! $device) {
                $codes[] = 'new_device';
            } elseif ($device->revoked_at) {
                $codes[] = 'revoked_device';
            }
        }
        $blocking = in_array('revoked_device', $codes, true) || (in_array('gps_missing', $codes, true) && ! config('attendance.allow_missing_gps'));
        $codes = array_values(array_unique($codes));
        $messages = array_map(fn (string $code): string => self::LABELS[$code] ?? $code, $codes);

        return ['status' => $blocking ? 'rejected' : ($codes ? 'warning' : 'valid'), 'codes' => $codes, 'details' => $details, 'reason' => $messages ? implode(' ', $messages) : null, 'distance' => $distance];
    }

    public function assessFree(Intervention $intervention, Operator $operator, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $deviceHash, ?string $reason, ?CarbonInterface $recordedAt = null): array
    {
        $assessment = $this->assess($intervention, $operator, null, $latitude, $longitude, $accuracy, $deviceHash, $recordedAt);
        $codes = ['free_attendance', ...$assessment['codes']];
        $missingGps = $latitude === null || $longitude === null;

        if ($missingGps) {
            $codes[] = 'free_attendance_gps_missing';
        }
        if (in_array('outside_allowed_radius', $codes, true)) {
            $codes[] = 'free_attendance_outside_radius';
        }
        if (in_array('gps_low_accuracy', $codes, true)) {
            $codes[] = 'free_attendance_low_accuracy';
        }
        if (! $intervention->site->attendancePoints()->active()->exists()) {
            $codes[] = 'no_active_attendance_point';
        }

        $reasonRequired = collect($codes)->contains(fn (string $code): bool => $code !== 'free_attendance');
        $blockingGps = $missingGps && $intervention->site->require_gps;
        if ($reasonRequired && blank($reason)) {
            $codes[] = 'free_attendance_reason_required';
        }

        $codes = array_values(array_unique($codes));
        $messages = array_map(fn (string $code): string => self::LABELS[$code] ?? $code, $codes);

        return [
            'status' => ($blockingGps || in_array('revoked_device', $codes, true) || in_array('operator_not_assigned', $codes, true) || in_array('free_attendance_reason_required', $codes, true)) ? 'rejected' : 'warning',
            'codes' => $codes,
            'details' => $assessment['details'] + ['reason_required' => $reasonRequired],
            'reason' => implode(' ', $messages),
            'distance' => $assessment['distance'],
            'reason_required' => $reasonRequired,
        ];
    }

    public function label(string $code): string
    {
        return self::LABELS[$code] ?? $code;
    }
}
