<?php

namespace Tests\Feature;

use App\Exceptions\InvalidAttendance;
use App\Http\Middleware\InitializeTenantBySlug;
use App\Http\Middleware\PersistTenantSlugInSession;
use App\Models\AttendanceRecord;
use App\Models\AttendanceScan;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\OperatorDevice;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AttendancePointTokenService;
use App\Services\AttendanceService;
use App\Services\GeoDistanceService;
use App\Services\QrCodeService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AttendanceFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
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

    public function test_token_is_hashed_resolved_and_regeneration_invalidates_old_token(): void
    {
        [, $site] = $this->data('token');
        $service = app(AttendancePointTokenService::class);
        ['point' => $point, 'nfc_token' => $nfc, 'qr_token' => $qr] = $service->createForSite($site);
        $this->assertSame('tenant', $point->getConnectionName());
        $this->assertNotSame($nfc, $qr);
        $this->assertTrue($service->resolveNfcToken($nfc)->is($point));
        $this->assertNull($service->resolveNfcToken($qr));
        $new = $service->regenerateNfc($point);
        $this->assertNull($service->resolveNfcToken($nfc));
        $this->assertTrue($service->resolveNfcToken($new)->is($point));
        $this->assertTrue($service->resolveQrToken($qr)->is($point));
    }

    public function test_haversine_distance(): void
    {
        $distance = app(GeoDistanceService::class)->distanceInMeters(43.8430, 10.5079, 43.8439, 10.5079);
        $this->assertEqualsWithDelta(100, $distance, 2);
    }

    public function test_start_end_server_time_warning_and_device_hash(): void
    {
        [$tenant, $site, $operator, $user, $intervention] = $this->data('record');
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);
        $request = Request::create('/', 'POST', server: ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'Test Browser']);
        $request->setUserResolver(fn () => $user);
        Carbon::setTestNow('2026-07-12 10:00:00');
        $record = app(AttendanceService::class)->start($intervention, $operator, 'nfc', $point, 44.0, 10.5, 120, str_repeat('d', 64), $request);
        $this->assertSame('warning', $record->status);
        $this->assertContains('outside_allowed_radius', $record->anomaly_codes);
        $this->assertContains('gps_low_accuracy', $record->anomaly_codes);
        $this->assertContains('new_device', $record->anomaly_codes);
        $this->assertTrue($record->recorded_at->equalTo(now()));
        $this->assertSame(hash('sha256', str_repeat('d', 64)), $record->device_token_hash);
        $this->assertSame(1, OperatorDevice::count());
        Carbon::setTestNow('2026-07-12 11:00:00');
        $end = app(AttendanceService::class)->end($intervention->refresh(), $operator, 'nfc', $point, 43.8430, 10.5079, 10, str_repeat('d', 64), $request);
        $this->assertSame('end', $end->type);
        $this->assertSame(2, AttendanceRecord::count());
    }

    public function test_double_start_and_end_without_start_are_rejected(): void
    {
        [, $site, $operator, , $intervention] = $this->data('rules');
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);
        $request = Request::create('/');
        app(AttendanceService::class)->start($intervention, $operator, 'app', $point, 43.843, 10.5079, 10, null, $request);
        try {
            app(AttendanceService::class)->start($intervention->refresh(), $operator, 'app', $point, null, null, null, null, $request);
            $this->fail('Doppio start consentito');
        } catch (InvalidAttendance) {
            $this->assertTrue(true);
        }
        $other = Intervention::create(['site_id' => $site->id, 'operator_id' => $operator->id, 'title' => 'Altro', 'scheduled_start' => now(), 'scheduled_end' => now()->addHour()]);
        $this->expectException(InvalidAttendance::class);
        app(AttendanceService::class)->end($other, $operator, 'app', $point, null, null, null, null, $request);
    }

    public function test_token_page_does_not_record_automatically(): void
    {
        [$tenant, $site, , $user] = $this->data('page');
        ['nfc_token' => $token] = app(AttendancePointTokenService::class)->createForSite($site);
        app(TenantManager::class)->forget();
        $this->actingAs($user, 'tenant_web')->get("/t/{$tenant->slug}/timbra/nfc/{$token}?method=qr")->assertOk()->assertSee('NFC')->assertSee('Inizia intervento');
        app(TenantManager::class)->initialize($tenant);
        $this->assertSame(0, AttendanceRecord::count());
        app(TenantManager::class)->forget();
        $this->actingAs($user, 'tenant_web')->get("/t/{$tenant->slug}/timbra/inesistente")->assertNotFound();
        $this->get('/manifest.webmanifest')->assertOk();
    }

    public function test_token_page_requires_authentication(): void
    {
        [$tenant, $site] = $this->data('auth-page');
        ['qr_token' => $token] = app(AttendancePointTokenService::class)->createForSite($site);
        app(TenantManager::class)->forget();
        $this->get("/t/{$tenant->slug}/timbra/qr/{$token}")->assertRedirect("/t/{$tenant->slug}/operatore/login");
    }

    public function test_opening_credential_creates_one_scan_for_immediate_refresh(): void
    {
        [$tenant, $site] = $this->data('scan');
        ['qr_token' => $token] = app(AttendancePointTokenService::class)->createForSite($site);
        app(TenantManager::class)->forget();
        $url = "/t/{$tenant->slug}/timbra/qr/{$token}";
        $this->get($url)->assertRedirect();
        $this->get($url)->assertRedirect();
        app(TenantManager::class)->initialize($tenant);
        $this->assertSame(1, AttendanceScan::count());
    }

    public function test_disabled_credential_is_rejected_and_audited(): void
    {
        [$tenant, $site] = $this->data('disabled');
        ['point' => $point, 'nfc_token' => $token] = app(AttendancePointTokenService::class)->createForSite($site);
        $point->update(['nfc_enabled' => false]);
        app(TenantManager::class)->forget();
        $this->get("/t/{$tenant->slug}/timbra/nfc/{$token}")->assertStatus(410);
        app(TenantManager::class)->initialize($tenant);
        $this->assertSame('rejected', AttendanceScan::first()->status);
    }

    public function test_qr_is_generated_locally_as_svg_and_png(): void
    {
        $url = 'https://demo.gestione-interventi.it/t/demo/timbra/qr/example';
        $svg = app(QrCodeService::class)->svg($url);
        $png = app(QrCodeService::class)->png($url);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertSame("\x89PNG", substr($png, 0, 4));
    }

    public function test_printable_label_requires_tenant_admin(): void
    {
        [$tenant, $site, , $user] = $this->data('label');
        ['point' => $point, 'qr_token' => $token] = app(AttendancePointTokenService::class)->createForSite($site);
        app(TenantManager::class)->forget();
        $url = "/t/{$tenant->slug}/admin/attendance-points/{$point->id}/label";
        $this->actingAs($user, 'tenant_web')->withSession(["attendance_plain_qr.{$point->id}" => $token])->get($url)->assertForbidden();
        app(TenantManager::class)->initialize($tenant);
        $user->update(['is_admin' => true]);
        $admin = $user->refresh();
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($admin, 'tenant_web')->withSession(["attendance_plain_qr.{$point->id}" => $token])->get($url)->assertOk()->assertSee('Avvicina il telefono');
    }

    public function test_correction_preserves_original_attendance_record(): void
    {
        [, $site, $operator, $user, $intervention] = $this->data('correction');
        $record = AttendanceRecord::create(['intervention_id' => $intervention->id, 'operator_id' => $operator->id, 'site_id' => $site->id, 'type' => 'start', 'method' => 'manual', 'recorded_at' => now(), 'status' => 'warning']);
        $record->update(['status' => 'corrected', 'corrected_at' => now(), 'corrected_by' => $user->id, 'correction_reason' => 'Posizione verificata dal responsabile.']);
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertSame('corrected', $record->refresh()->status);
        $this->assertNotNull($record->corrected_at);
    }

    public function test_operator_login_redirect_and_session_restore_use_initialized_tenant(): void
    {
        [$tenant] = $this->data('operator-login');
        app(TenantManager::class)->forget();

        $this->post("/t/{$tenant->slug}/operatore/login", [
            'email' => 'operator-login@test.local',
            'password' => 'test-password',
        ])->assertRedirect("/t/{$tenant->slug}/operatore");

        $this->get("/t/{$tenant->slug}/operatore")
            ->assertOk()
            ->assertSee('Ciao, Mario')
            ->assertSessionHas('tenant_slug', $tenant->slug);

        $this->assertNull(config('database.connections.tenant.database'));
    }

    public function test_operator_middleware_order_initializes_tenant_before_session_auth_and_bindings(): void
    {
        $route = Route::getRoutes()->getByName('operator.interventions.show');
        $middleware = app('router')->gatherRouteMiddleware($route);

        $tenant = array_search(InitializeTenantBySlug::class, $middleware, true);
        $session = array_search(StartSession::class, $middleware, true);
        $persist = array_search(PersistTenantSlugInSession::class, $middleware, true);
        $auth = array_search(Authenticate::class.':tenant_web', $middleware, true);
        $bindings = array_search(SubstituteBindings::class, $middleware, true);

        $this->assertIsInt($tenant);
        $this->assertLessThan($session, $tenant);
        $this->assertLessThan($persist, $session);
        $this->assertLessThan($auth, $tenant);
        $this->assertLessThan($bindings, $tenant);
    }

    public function test_central_panel_does_not_receive_operator_tenant_middleware(): void
    {
        $middleware = Route::getRoutes()->getByName('filament.admin.pages.dashboard')->gatherMiddleware();

        $this->assertNotContains(InitializeTenantBySlug::class, $middleware);
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    private function data(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'attendance-');
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::create(['company_name' => 'Cliente']);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Sede', 'address' => 'Via Test', 'latitude' => 43.843, 'longitude' => 10.5079, 'allowed_radius_meters' => 150]);
        $user = TenantUser::create(['name' => 'Mario', 'email' => "{$slug}@test.local", 'password' => 'test-password', 'active' => true]);
        $operator = Operator::create(['tenant_user_id' => $user->id, 'name' => 'Mario', 'active' => true]);
        $intervention = Intervention::create(['site_id' => $site->id, 'operator_id' => $operator->id, 'title' => 'Pulizia', 'scheduled_start' => today()->setTime(9, 0), 'scheduled_end' => today()->setTime(12, 0)]);

        return [$tenant, $site, $operator, $user, $intervention];
    }
}
