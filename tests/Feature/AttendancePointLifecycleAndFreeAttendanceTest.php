<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Enums\InterventionStatus;
use App\Exceptions\InvalidAttendance;
use App\Models\AttendancePoint;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScan;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\OfflineAttendanceAttempt;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AttendancePointLifecycleService;
use App\Services\AttendancePointTokenService;
use App\Services\AttendanceService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendancePointLifecycleAndFreeAttendanceTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string> */
    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Carbon::setTestNow('2026-07-13 10:00:00');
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

    public function test_unused_point_is_permanently_deleted_without_orphan_credentials(): void
    {
        $context = $this->context('point-delete');

        $result = app(AttendancePointLifecycleService::class)->deleteOrDeactivate($context['point']);

        $this->assertSame(AttendancePointLifecycleService::DELETED, $result);
        $this->assertNull(AttendancePoint::withTrashed()->find($context['point']->id));
        $this->assertDatabaseMissing('attendance_points', ['nfc_token_hash' => $context['point']->nfc_token_hash], 'tenant');
        $this->assertDatabaseMissing('attendance_points', ['qr_token_hash' => $context['point']->qr_token_hash], 'tenant');
    }

    public function test_used_point_is_deactivated_and_history_is_preserved(): void
    {
        $context = $this->context('point-used');
        $scan = AttendanceScan::create([
            'attendance_point_id' => $context['point']->id,
            'site_id' => $context['site']->id,
            'operator_id' => $context['operator']->id,
            'credential_type' => 'qr',
            'scanned_at' => now(),
            'authenticated' => true,
            'status' => 'authenticated',
        ]);

        $result = app(AttendancePointLifecycleService::class)->deleteOrDeactivate($context['point']);

        $this->assertSame(AttendancePointLifecycleService::DEACTIVATED, $result);
        $this->assertFalse($context['point']->refresh()->active);
        $this->assertNotNull($context['point']->revoked_at);
        $this->assertTrue($scan->refresh()->attendancePoint->is($context['point']));
        $this->assertSame(1, AttendanceScan::count());
    }

    public function test_offline_audit_marks_point_as_used_and_point_can_be_reactivated(): void
    {
        $context = $this->context('point-offline-audit');
        OfflineAttendanceAttempt::create([
            'client_event_uuid' => (string) Str::uuid(),
            'operator_id' => $context['operator']->id,
            'status' => 'rejected',
            'normalized_event' => ['attendance_point_public_id' => $context['point']->public_id],
            'server_received_at' => now(),
        ]);

        $this->assertSame(AttendancePointLifecycleService::DEACTIVATED, app(AttendancePointLifecycleService::class)->deleteOrDeactivate($context['point']));
        app(AttendancePointLifecycleService::class)->reactivate($context['point']);

        $this->assertTrue($context['point']->refresh()->active);
        $this->assertNull($context['point']->revoked_at);
    }

    public function test_inactive_point_is_not_a_valid_credential_and_reactivation_restores_it(): void
    {
        $context = $this->context('point-credential');
        $token = app(AttendancePointTokenService::class)->regenerateNfc($context['point']);

        app(AttendancePointLifecycleService::class)->deactivate($context['point']);
        $this->assertNull(app(AttendancePointTokenService::class)->resolveNfcToken($token));
        $this->assertTrue(app(AttendancePointTokenService::class)->resolveNfcTokenForAudit($token)->is($context['point']));

        app(AttendancePointLifecycleService::class)->reactivate($context['point']);
        $this->assertTrue(app(AttendancePointTokenService::class)->resolveNfcToken($token)->is($context['point']));
    }

    public function test_free_start_and_end_are_personal_and_keep_method_separate_from_origin(): void
    {
        $context = $this->context('free-pair');
        $start = $this->free($context, 'start', 43.843, 10.5079, 10);

        $this->assertSame(AttendanceMethod::Free, $start->method);
        $this->assertSame('online', $start->origin);
        $this->assertNull($start->attendance_point_id);
        $this->assertNull($start->attendance_scan_id);
        $this->assertContains('free_attendance', $start->anomaly_codes);

        $end = $this->free($context, 'end', 43.843, 10.5079, 10);
        $this->assertSame('end', $end->type);
        $this->assertSame('completed', $context['intervention']->refresh()->status->value);
        $this->assertNotNull($context['intervention']->actual_end);
    }

    public function test_free_attendance_rejects_invalid_sequence_and_unassigned_operator(): void
    {
        $context = $this->context('free-rules');

        $this->expectException(InvalidAttendance::class);
        $this->free($context, 'end', 43.843, 10.5079, 10);
    }

    public function test_free_attendance_rejects_double_start(): void
    {
        $context = $this->context('free-double');
        $this->free($context, 'start', 43.843, 10.5079, 10);

        $this->expectException(InvalidAttendance::class);
        $this->free($context, 'start', 43.843, 10.5079, 10);
    }

    public function test_free_attendance_rejects_an_operator_not_assigned_to_the_intervention(): void
    {
        $context = $this->context('free-unassigned');
        $other = Operator::create(['name' => 'Non assegnato', 'active' => true]);

        $this->expectException(InvalidAttendance::class);
        app(AttendanceService::class)->free('start', $context['intervention'], $other, 43.843, 10.5079, 10, null, null, $this->request($context['user']));
    }

    public function test_free_attendance_blocks_required_missing_gps(): void
    {
        $context = $this->context('free-gps-required');

        $this->expectException(InvalidAttendance::class);
        $this->free($context, 'start', null, null, null, 'GPS non disponibile');
    }

    public function test_free_attendance_requires_reason_for_anomalies_and_saves_server_distance(): void
    {
        $context = $this->context('free-outside');
        try {
            $this->free($context, 'start', 44.0, 11.0, 150);
            $this->fail('Timbratura anomala senza motivazione accettata.');
        } catch (InvalidAttendance $exception) {
            $this->assertStringContainsString('Motivazione obbligatoria', $exception->getMessage());
        }

        $record = $this->free($context, 'start', 44.0, 11.0, 150, 'Accesso da ingresso secondario autorizzato.');
        $this->assertSame('warning', $record->status);
        $this->assertContains('free_attendance_outside_radius', $record->anomaly_codes);
        $this->assertContains('free_attendance_low_accuracy', $record->anomaly_codes);
        $this->assertSame('Accesso da ingresso secondario autorizzato.', $record->reason);
        $this->assertGreaterThan(150, (float) $record->distance_from_site);
    }

    public function test_free_attendance_without_active_points_requires_reason(): void
    {
        $context = $this->context('free-no-point');
        app(AttendancePointLifecycleService::class)->deactivate($context['point']);

        $record = $this->free($context, 'start', 43.843, 10.5079, 10, 'Il punto fisico non è disponibile.');

        $this->assertContains('no_active_attendance_point', $record->anomaly_codes);
        $this->assertNull($record->attendance_point_id);
    }

    public function test_authenticated_pwa_can_create_online_free_attendance(): void
    {
        $context = $this->context('free-endpoint');
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $deviceToken = str_repeat('f', 64);

        $this->actingAs($context['user'], 'tenant_web')->postJson("/t/{$context['tenant']->slug}/operatore/offline-data/sync", [
            'device_token' => $deviceToken,
        ])->assertOk();

        $this->actingAs($context['user'], 'tenant_web')->postJson("/t/{$context['tenant']->slug}/operatore/timbratura-libera", [
            'intervention_public_id' => $context['intervention']->public_id,
            'type' => 'start',
            'latitude' => 43.843,
            'longitude' => 10.5079,
            'accuracy' => 10,
            'device_token' => $deviceToken,
        ])->assertOk()
            ->assertJsonPath('message', 'Intervento iniziato con timbratura libera.')
            ->assertJsonPath('record.type', 'start')
            ->assertJsonPath('record.attendance_method', 'free')
            ->assertJsonPath('record.origin', 'online');

        app(TenantManager::class)->initialize($context['tenant']);
        $record = AttendanceRecord::query()->sole();
        $intervention = $context['intervention']->refresh();
        $this->assertSame(AttendanceMethod::Free, $record->method);
        $this->assertSame('start', $record->type);
        $this->assertSame(InterventionStatus::InProgress, $intervention->status);
        $this->assertNotNull($intervention->actual_start);

        app(TenantManager::class)->forget();
        Carbon::setTestNow(now()->addMinutes(30));
        $this->actingAs($context['user'], 'tenant_web')->postJson("/t/{$context['tenant']->slug}/operatore/timbratura-libera", [
            'intervention_public_id' => $context['intervention']->public_id,
            'type' => 'end',
            'latitude' => 43.843,
            'longitude' => 10.5079,
            'accuracy' => 10,
            'device_token' => $deviceToken,
        ])->assertOk()
            ->assertJsonPath('intervention.status', 'completed')
            ->assertJsonPath('record.duration_seconds', 1800)
            ->assertJsonPath('record.duration_minutes', 30);

        $this->get("/t/{$context['tenant']->slug}/operatore")->assertOk()->assertSee('Completati')->assertSee('Durata personale: 00:30:00');
    }

    public function test_inactive_points_are_excluded_from_the_operator_offline_dataset(): void
    {
        $context = $this->context('inactive-offline-dataset');
        app(AttendancePointLifecycleService::class)->deactivate($context['point']);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $response = $this->actingAs($context['user'], 'tenant_web')->postJson("/t/{$context['tenant']->slug}/operatore/offline-data/sync", [
            'device_token' => str_repeat('d', 64),
        ])->assertOk();

        $this->assertSame([], $response->json('attendance_points'));
        $this->assertSame([], $response->json('credentials'));
        $response->assertJsonPath('sites.0.has_active_attendance_point', false);
    }

    public function test_point_lifecycle_is_isolated_between_tenant_databases(): void
    {
        $first = $this->context('point-isolation-a');
        app(TenantManager::class)->forget();
        $second = $this->context('point-isolation-b');
        app(AttendancePointLifecycleService::class)->deactivate($second['point']);
        app(TenantManager::class)->forget();

        app(TenantManager::class)->initialize($first['tenant']);
        $this->assertTrue($first['point']->fresh()->active);
        app(TenantManager::class)->forget();
        app(TenantManager::class)->initialize($second['tenant']);
        $this->assertFalse($second['point']->fresh()->active);
    }

    public function test_free_attendance_is_isolated_between_tenant_databases(): void
    {
        $first = $this->context('free-isolation-a');
        $this->free($first, 'start', 43.843, 10.5079, 10);
        Carbon::setTestNow(now()->addHour());
        $this->free($first, 'end', 43.843, 10.5079, 10);
        $this->assertSame(2, AttendanceRecord::count());
        $this->assertSame(3600, $first['intervention']->refresh()->total_operator_seconds);
        app(TenantManager::class)->forget();

        $second = $this->context('free-isolation-b');
        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(0, $second['intervention']->refresh()->total_operator_seconds);
    }

    private function context(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'attendance-lifecycle-');
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::create(['company_name' => 'Cliente']);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Sede', 'address' => 'Via Test', 'latitude' => 43.843, 'longitude' => 10.5079, 'allowed_radius_meters' => 150, 'require_gps' => true, 'active' => true]);
        $user = TenantUser::create(['name' => 'Mario', 'email' => "{$slug}@test.local", 'password' => 'test-password', 'active' => true]);
        $operator = Operator::create(['tenant_user_id' => $user->id, 'name' => 'Mario', 'active' => true]);
        $intervention = Intervention::create(['site_id' => $site->id, 'operator_id' => $operator->id, 'title' => 'Intervento', 'scheduled_start' => now()->subHour(), 'scheduled_end' => now()->addHour(), 'status' => 'scheduled']);
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);

        return compact('tenant', 'site', 'user', 'operator', 'intervention', 'point');
    }

    private function free(array $context, string $type, ?float $latitude, ?float $longitude, ?float $accuracy, ?string $reason = null): AttendanceRecord
    {
        return app(AttendanceService::class)->free($type, $context['intervention']->refresh(), $context['operator'], $latitude, $longitude, $accuracy, $reason, null, $this->request($context['user']));
    }

    private function request(TenantUser $user): Request
    {
        $request = Request::create('/timbratura-libera', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'Browser test']);
        $request->setUserResolver(fn () => $user);

        return $request;
    }
}
