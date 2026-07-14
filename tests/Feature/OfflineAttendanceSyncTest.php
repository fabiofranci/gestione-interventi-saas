<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\OfflineAttendanceAttempt;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AttendancePointTokenService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineAttendanceSyncTest extends TestCase
{
    use RefreshDatabase;

    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Carbon::setTestNow('2026-07-12 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        app(TenantManager::class)->forget();
        foreach ($this->databases as $database) {
            if (file_exists($database)) {
                unlink($database);
            }
        }
        parent::tearDown();
    }

    public function test_start_and_end_in_same_out_of_order_batch_are_sorted_and_synced(): void
    {
        $context = $this->context('offline-pair');
        $start = $this->event($context, 'start', 1, '2026-07-12T10:00:00+00:00');
        $end = $this->event($context, 'end', 2, '2026-07-12T11:00:00+00:00');

        $response = $this->sync($context, [$end, $start])->assertOk();

        $response->assertJsonPath('results.0.client_event_uuid', $start['client_event_uuid'])->assertJsonPath('results.0.status', 'synced')->assertJsonPath('results.1.status', 'synced');
        app(TenantManager::class)->initialize($context['tenant']);
        $this->assertSame(2, AttendanceRecord::count());
        $this->assertSame('completed', $context['intervention']->refresh()->status->value);
        $this->assertNotNull($context['intervention']->actual_end);
        $this->assertSame('2026-07-12 11:00:00', $context['intervention']->actual_end->format('Y-m-d H:i:s'));
        $this->assertSame(3600, $context['intervention']->total_work_seconds);
        $this->assertSame(3600, $context['intervention']->total_operator_seconds);
        $this->assertSame(3600, AttendanceRecord::query()->where('type', 'end')->value('duration_seconds'));
        $this->assertSame('2026-07-12 10:00:00', AttendanceRecord::query()->oldest('recorded_at')->first()->recorded_at->format('Y-m-d H:i:s'));
        $this->assertTrue(AttendanceRecord::query()->where('origin', 'offline')->whereNotNull('server_received_at')->whereNotNull('public_id')->count() === 2);

        app(TenantManager::class)->forget();
        $this->sync($context, [$end])->assertOk()->assertJsonPath('results.0.status', 'duplicate')->assertJsonPath('results.0.duration_seconds', 3600);
        app(TenantManager::class)->initialize($context['tenant']);
        $this->assertSame(2, AttendanceRecord::count());
        $this->assertSame(3600, $context['intervention']->refresh()->total_operator_seconds);
    }

    public function test_retry_is_idempotent_and_returns_non_incremental_reference(): void
    {
        $context = $this->context('offline-duplicate');
        $event = $this->event($context);
        $first = $this->sync($context, [$event])->assertOk()->json('results.0');
        $second = $this->sync($context, [$event])->assertOk()->json('results.0');

        app(TenantManager::class)->initialize($context['tenant']);
        $this->assertSame('duplicate', $second['status']);
        $this->assertSame($first['attendance_record_public_id'], $second['attendance_record_public_id']);
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertDoesNotMatchRegularExpression('/^\d+$/', $first['attendance_record_public_id']);
    }

    public function test_offline_end_before_start_time_is_rejected_without_duration(): void
    {
        $context = $this->context('offline-negative-duration');
        $start = $this->event($context, 'start', 1, '2026-07-12T10:00:00+00:00');
        $end = $this->event($context, 'end', 2, '2026-07-12T09:00:00+00:00');

        $this->sync($context, [$start, $end])->assertOk()->assertJsonPath('results.1.status', 'conflict')->assertJsonPath('results.1.conflict_code', 'client_clock_mismatch');

        app(TenantManager::class)->initialize($context['tenant']);
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertNull(AttendanceRecord::query()->first()->duration_seconds);
        $this->assertSame('in_progress', $context['intervention']->refresh()->status->value);
    }

    public function test_double_start_end_without_start_and_future_clock_are_conflicts(): void
    {
        $context = $this->context('offline-conflicts');
        $start = $this->event($context);
        $this->sync($context, [$start])->assertOk();
        $duplicate = $this->event($context, 'start', 2, '2026-07-12T10:30:00+00:00');
        $this->sync($context, [$duplicate])->assertJsonPath('results.0.status', 'conflict')->assertJsonPath('results.0.conflict_code', 'duplicate_start');
        app(TenantManager::class)->initialize($context['tenant']);
        $attempt = OfflineAttendanceAttempt::query()->where('client_event_uuid', $duplicate['client_event_uuid'])->firstOrFail();
        $this->assertSame('conflict', $attempt->status);
        $this->assertArrayNotHasKey('offline_authorization', $attempt->normalized_event);

        $other = $this->context('offline-end-without-start');
        $this->sync($other, [$this->event($other, 'end')])->assertJsonPath('results.0.conflict_code', 'end_without_start');
        $future = $this->context('offline-future');
        $this->sync($future, [$this->event($future, 'start', 1, '2026-07-12T12:06:00+00:00')])->assertJsonPath('results.0.conflict_code', 'client_clock_mismatch');
    }

    public function test_device_tenant_operator_and_authorization_mismatches_are_rejected(): void
    {
        $context = $this->context('offline-context');
        $event = $this->event($context);
        $payload = $this->payload($context, [$event]);
        $payload['device_public_id'] = (string) Str::uuid();
        $this->actingAs($context['user'], 'tenant_web')->postJson($context['sync_url'], $payload)->assertJsonPath('results.0.conflict_code', 'offline_device_mismatch');

        $payload = $this->payload($context, [$event]);
        $payload['offline_authorization'] .= 'altered';
        $this->actingAs($context['user'], 'tenant_web')->postJson($context['sync_url'], $payload)->assertStatus(422);
        $this->postJson('/admin/operatore/offline-attendance/sync', $payload)->assertNotFound();
    }

    public function test_gps_warnings_revocation_and_reassignment_are_validated_server_side(): void
    {
        $outside = $this->context('offline-gps');
        $event = $this->event($outside);
        $event['latitude'] = 44.0;
        $event['longitude'] = 11.0;
        $event['accuracy'] = 150;
        $this->sync($outside, [$event])->assertJsonPath('results.0.status', 'warning')->assertJsonFragment(['outside_allowed_radius'])->assertJsonFragment(['gps_low_accuracy']);

        $revoked = $this->context('offline-revoked');
        $revoked['point']->update(['active' => false]);
        $this->sync($revoked, [$this->event($revoked)])->assertJsonPath('results.0.status', 'rejected')->assertJsonPath('results.0.conflict_code', 'attendance_point_inactive');

        $reassigned = $this->context('offline-reassigned');
        $other = Operator::create(['name' => 'Altro', 'active' => true]);
        $reassigned['intervention']->update(['operator_id' => $other->id]);
        $this->sync($reassigned, [$this->event($reassigned)])->assertJsonPath('results.0.conflict_code', 'offline_operator_not_assigned');
    }

    public function test_expired_authorization_delays_missing_gps_and_rotated_credentials_have_explicit_outcomes(): void
    {
        $delayed = $this->context('offline-delay');
        $this->sync($delayed, [$this->event($delayed, 'start', 1, '2026-07-12T09:00:00+00:00')])->assertJsonPath('results.0.status', 'warning')->assertJsonFragment(['sync_delayed']);

        $missingGps = $this->context('offline-missing-gps');
        config(['attendance.allow_missing_gps' => false]);
        $event = $this->event($missingGps);
        $event['latitude'] = $event['longitude'] = $event['accuracy'] = null;
        $this->sync($missingGps, [$event])->assertJsonPath('results.0.status', 'rejected')->assertJsonPath('results.0.conflict_code', 'offline_gps_missing');
        config(['attendance.allow_missing_gps' => true]);

        $rotated = $this->context('offline-rotated');
        app(TenantManager::class)->initialize($rotated['tenant']);
        $oldHash = $rotated['point']->nfc_token_hash;
        app(AttendancePointTokenService::class)->regenerateNfc($rotated['point']);
        $event = $this->event($rotated);
        $event['credential_hash'] = $oldHash;
        $this->sync($rotated, [$event])->assertJsonPath('results.0.status', 'conflict')->assertJsonPath('results.0.conflict_code', 'credential_revoked_after_client_time');

        $expired = $this->context('offline-expired');
        Carbon::setTestNow('2026-07-13 12:00:00');
        $event = $this->event($expired, 'start', 1, '2026-07-13T10:00:00+00:00');
        $this->sync($expired, [$event])->assertJsonPath('results.0.status', 'rejected')->assertJsonPath('results.0.conflict_code', 'offline_authorization_expired');
    }

    public function test_offline_free_attendance_is_pointless_audited_and_idempotent(): void
    {
        $context = $this->context('offline-free');
        $event = $this->freeEvent($context);

        $first = $this->sync($context, [$event])->assertOk()->assertJsonPath('results.0.status', 'warning')->assertJsonFragment(['free_attendance'])->json('results.0');
        $second = $this->sync($context, [$event])->assertOk()->json('results.0');

        app(TenantManager::class)->initialize($context['tenant']);
        $record = AttendanceRecord::query()->sole();
        $this->assertSame('duplicate', $second['status']);
        $this->assertSame($first['attendance_record_public_id'], $second['attendance_record_public_id']);
        $this->assertSame(AttendanceMethod::Free, $record->method);
        $this->assertSame('offline', $record->origin);
        $this->assertNull($record->attendance_point_id);
        $this->assertNull($record->attendance_scan_id);
    }

    public function test_offline_free_anomalies_require_reason_and_gps_is_recalculated(): void
    {
        $context = $this->context('offline-free-warning');
        $event = $this->freeEvent($context);
        $event['latitude'] = 44.0;
        $event['longitude'] = 11.0;
        $event['accuracy'] = 150;
        $this->sync($context, [$event])->assertJsonPath('results.0.conflict_code', 'free_attendance_reason_required');

        $event['client_event_uuid'] = (string) Str::uuid();
        $event['reason'] = 'Ingresso alternativo autorizzato.';
        $this->sync($context, [$event])->assertJsonPath('results.0.status', 'warning')->assertJsonFragment(['free_attendance_outside_radius'])->assertJsonFragment(['free_attendance_low_accuracy']);

        app(TenantManager::class)->initialize($context['tenant']);
        $record = AttendanceRecord::query()->sole();
        $this->assertGreaterThan(150, (float) $record->distance_from_site);
        $this->assertSame('Ingresso alternativo autorizzato.', $record->reason);
    }

    private function context(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'offline-sync-');
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::create(['company_name' => 'Cliente']);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Sede', 'address' => 'Via Test', 'latitude' => 43.843, 'longitude' => 10.5079, 'allowed_radius_meters' => 150, 'active' => true]);
        $user = TenantUser::create(['name' => 'Mario', 'email' => "{$slug}@test.local", 'password' => 'test-password', 'active' => true]);
        $operator = Operator::create(['tenant_user_id' => $user->id, 'name' => 'Mario', 'active' => true]);
        $intervention = Intervention::create(['site_id' => $site->id, 'operator_id' => $operator->id, 'title' => 'Intervento', 'scheduled_start' => now()->subHours(3), 'scheduled_end' => now()->addHour(), 'status' => 'scheduled']);
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $offline = $this->actingAs($user, 'tenant_web')->postJson("/t/{$slug}/operatore/offline-data/sync", ['device_token' => str_repeat('d', 64)])->assertOk()->json();
        app(TenantManager::class)->initialize($tenant);

        return ['tenant' => $tenant, 'user' => $user, 'operator' => $operator, 'site' => $site, 'point' => $point->refresh(), 'intervention' => $intervention, 'authorization' => $offline['authorization']['token'], 'device_public_id' => $offline['profile']['device_public_id'], 'sync_url' => "/t/{$slug}/operatore/offline-attendance/sync"];
    }

    private function event(array $context, string $type = 'start', int $sequence = 1, string $at = '2026-07-12T10:00:00+00:00'): array
    {
        return ['client_event_uuid' => (string) Str::uuid(), 'intervention_public_id' => $context['intervention']->public_id, 'site_public_id' => $context['site']->public_id, 'attendance_point_public_id' => $context['point']->public_id, 'credential_type' => 'nfc', 'credential_hash' => $context['point']->nfc_token_hash, 'type' => $type, 'client_recorded_at' => $at, 'client_timezone' => 'UTC', 'client_utc_offset_minutes' => 0, 'latitude' => 43.843, 'longitude' => 10.5079, 'accuracy' => 10, 'local_sequence' => $sequence, 'last_server_time' => '2026-07-12T09:30:00+00:00', 'last_sync_at' => '2026-07-12T09:30:00+00:00'];
    }

    private function freeEvent(array $context, string $type = 'start', int $sequence = 1): array
    {
        return ['client_event_uuid' => (string) Str::uuid(), 'intervention_public_id' => $context['intervention']->public_id, 'site_public_id' => $context['site']->public_id, 'attendance_point_public_id' => null, 'attendance_method' => 'free', 'credential_type' => 'free', 'credential_hash' => null, 'reason' => null, 'type' => $type, 'client_recorded_at' => '2026-07-12T10:00:00+00:00', 'client_timezone' => 'UTC', 'client_utc_offset_minutes' => 0, 'latitude' => 43.843, 'longitude' => 10.5079, 'accuracy' => 10, 'local_sequence' => $sequence, 'last_server_time' => '2026-07-12T09:30:00+00:00', 'last_sync_at' => '2026-07-12T09:30:00+00:00'];
    }

    private function payload(array $context, array $events): array
    {
        return ['offline_authorization' => $context['authorization'], 'device_public_id' => $context['device_public_id'], 'events' => $events];
    }

    private function sync(array $context, array $events)
    {
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        return $this->actingAs($context['user'], 'tenant_web')->postJson($context['sync_url'], $this->payload($context, $events));
    }
}
