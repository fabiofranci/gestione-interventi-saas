<?php

namespace App\Http\Controllers;

use App\Enums\InterventionStatus;
use App\Models\Attachment;
use App\Models\AttendancePoint;
use App\Models\AttendanceRecord;
use App\Models\Intervention;
use App\Models\Operator;
use App\Services\OfflineAuthorizationService;
use App\Services\OperatorDeviceService;
use App\Services\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperatorOfflineDataController extends Controller
{
    public function __invoke(Request $request, string $tenant, OperatorDeviceService $devices, OfflineAuthorizationService $authorizations, TenantManager $tenantManager): JsonResponse
    {
        $operator = $request->user('tenant_web')?->operator;
        abort_unless($operator?->active, 403, 'Operatore attivo obbligatorio.');
        $data = $request->validate(['device_token' => ['required', 'string', 'min:32', 'max:255']]);
        $device = $devices->identify($operator, $data['device_token'], $request, true);
        $authorization = $authorizations->issue($tenant, $operator, $device);
        $today = now()->startOfDay();
        $endTomorrow = now()->addDay()->endOfDay();
        $interventions = Intervention::query()->with(['site.client', 'teamOperators'])->assignedTo($operator)
            ->where(fn ($query) => $query->whereBetween('scheduled_start', [$today, $endTomorrow])->orWhere('status', InterventionStatus::InProgress->value))
            ->orderBy('scheduled_start')->get();
        $sites = $interventions->pluck('site')->filter()->unique('id')->values();
        $points = AttendancePoint::query()->active()->whereIn('site_id', $sites->pluck('id'))->get();
        $siteAttachments = Attachment::query()
            ->where('attachable_type', 'site')
            ->whereIn('attachable_id', $sites->pluck('id'))
            ->where('is_operational', true)
            ->where('is_confidential', false)
            ->orderBy('title')
            ->get();

        return response()->json([
            'dataset_version' => 1,
            'profile' => ['operator_public_id' => $operator->public_id, 'name' => $operator->name, 'tenant' => $tenant, 'tenant_name' => $tenantManager->current()?->name, 'device_public_id' => $device->public_id, 'last_online_authenticated_at' => $device->last_online_authenticated_at?->toIso8601String(), 'server_time' => now()->toIso8601String(), 'timezone' => config('app.timezone')],
            'authorization' => ['token' => $authorization['token'], 'expires_at' => $authorization['expires_at']],
            'interventions' => $interventions->map(function (Intervention $item) use ($operator): array {
                $leader = $item->teamLeader() ?? $item->operator;
                $current = $item->teamOperators->firstWhere('id', $operator->id);
                $lastAttendance = AttendanceRecord::query()->where('intervention_id', $item->id)->where('operator_id', $operator->id)->latest('recorded_at')->latest('id')->first();

                return ['public_id' => $item->public_id, 'title' => $item->title, 'status' => $item->status->value, 'personal_state' => $lastAttendance?->type === 'start' ? 'in_progress' : 'not_started', 'priority' => $item->priority?->value, 'scheduled_start' => $item->scheduled_start->toIso8601String(), 'scheduled_end' => $item->scheduled_end->toIso8601String(), 'site_public_id' => $item->site->public_id, 'notes' => $item->notes, 'instructions' => $item->description, 'assignment_status' => 'assigned', 'team_size' => $item->teamSize(), 'current_operator_role' => $current?->pivot->role ?? ($item->operator_id === $operator->id ? 'leader' : null), 'leader_public_id' => $leader?->public_id, 'leader_name' => $leader?->name, 'team_members' => $item->teamOperators->map(fn (Operator $member): array => ['public_id' => $member->public_id, 'name' => $member->name, 'role' => $member->pivot->role])->values()->all()];
            })->all(),
            'sites' => $sites->map(fn ($site): array => ['public_id' => $site->public_id, 'name' => $site->name, 'client_name' => $site->client?->company_name, 'address' => $site->full_address, 'latitude' => $site->latitude !== null ? (float) $site->latitude : null, 'longitude' => $site->longitude !== null ? (float) $site->longitude : null, 'allowed_radius_meters' => $site->allowed_radius_meters, 'require_gps' => $site->require_gps, 'has_active_attendance_point' => $points->contains('site_id', $site->id), 'operational_notes' => $site->operational_notes, 'access_instructions' => $site->access_instructions, 'access_contact_name' => $site->access_contact_name, 'access_contact_phone' => $site->access_contact_phone, 'opening_hours' => $site->opening_hours, 'keys_required' => $site->keys_required, 'keys_instructions' => $site->keys_instructions, 'hazards_notes' => $site->hazards_notes, 'active' => $site->active, 'updated_at' => $site->updated_at?->toIso8601String()])->all(),
            'site_attachments' => $siteAttachments->map(fn (Attachment $attachment): array => [
                'public_id' => $attachment->public_id,
                'site_public_id' => $sites->firstWhere('id', $attachment->attachable_id)?->public_id,
                'category' => $attachment->category,
                'title' => $attachment->title,
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => $attachment->size_bytes,
                'document_date' => $attachment->document_date?->toDateString(),
                'download_url' => route('attachments.download', ['attachment' => $attachment]),
            ])->all(),
            'attendance_points' => $points->map(fn (AttendancePoint $point): array => ['public_id' => $point->public_id, 'site_public_id' => $point->site->public_id, 'name' => $point->name, 'nfc_enabled' => $point->nfc_enabled, 'qr_enabled' => $point->qr_enabled, 'require_gps' => $point->require_gps, 'allowed_radius_meters' => $point->allowed_radius_meters, 'active' => $point->active, 'updated_at' => $point->updated_at?->toIso8601String()])->all(),
            'credentials' => $points->flatMap(fn (AttendancePoint $point) => collect([['hash' => $point->nfc_token_hash, 'type' => 'nfc', 'active' => $point->active && $point->nfc_enabled], ['hash' => $point->qr_token_hash, 'type' => 'qr', 'active' => $point->active && $point->qr_enabled]])->filter(fn (array $credential) => filled($credential['hash']))->map(fn (array $credential): array => $credential + ['attendance_point_public_id' => $point->public_id, 'site_public_id' => $point->site->public_id, 'updated_at' => $point->updated_at?->toIso8601String()]))->values()->all(),
        ]);
    }
}
