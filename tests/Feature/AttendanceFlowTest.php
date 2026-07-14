<?php

namespace Tests\Feature;

use App\Exceptions\InvalidAttendance;
use App\Filament\Tenant\Pages\DemoPreparation;
use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use App\Filament\Tenant\Resources\AttendanceRecords\AttendanceRecordResource;
use App\Filament\Tenant\Resources\AttendanceScans\AttendanceScanResource;
use App\Filament\Tenant\Resources\TenantUsers\TenantUserResource;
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
use App\Services\GeocodingService;
use App\Services\GeoDistanceService;
use App\Services\QrCodeService;
use App\Services\TenantManager;
use App\Services\TenantUserAccessService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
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

    public function test_versioned_payloads_are_distinct_parsed_and_type_safe(): void
    {
        [, $site] = $this->data('payloads');
        $service = app(AttendancePointTokenService::class);
        ['point' => $point] = $service->createForSite($site);
        $nfc = $service->regenerateNfcPayload($point);
        $qr = $service->regenerateQrPayload($point);

        $this->assertMatchesRegularExpression('/^GI1:N:[23456789ABCDEFGHJKMNPQRSTVWXYZ]{32}$/', $nfc);
        $this->assertMatchesRegularExpression('/^GI1:Q:[23456789ABCDEFGHJKMNPQRSTVWXYZ]{32}$/', $qr);
        $this->assertSame('nfc', $service->parsePayload($nfc)['type']);
        $this->assertTrue($service->resolveNfcPayload($nfc)->is($point));
        $this->assertNull($service->resolveNfcPayload($qr));
        $this->assertNull($service->resolveQrPayload($nfc));
        $altered = substr($nfc, 0, -1).(str_ends_with($nfc, '2') ? '3' : '2');
        $this->assertNull($service->resolveNfcPayload($altered));
        $this->assertDatabaseMissing('attendance_points', ['nfc_token_hash' => $nfc], 'tenant');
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
        $this->assertSame($record->id, $end->paired_record_id);
        $this->assertSame('2026-07-12 10:00:00', $end->started_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-12 11:00:00', $end->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame(3600, $end->duration_seconds);
        $this->assertSame(60.0, $end->duration_minutes);
        $this->assertSame('completed', $intervention->refresh()->status->value);
        $this->assertSame(3600, $intervention->total_work_seconds);
        $this->assertSame(3600, $intervention->total_operator_seconds);
        $this->assertSame('2026-07-12 10:00:00', $intervention->first_started_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-12 11:00:00', $intervention->last_ended_at->format('Y-m-d H:i:s'));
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

    public function test_qr_generator_accepts_text_payload_without_url(): void
    {
        $payload = app(AttendancePointTokenService::class)->generateQrPayload();
        $svg = app(QrCodeService::class)->svg($payload);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringNotContainsString('https://', $payload);
    }

    public function test_printable_label_requires_tenant_admin(): void
    {
        [$tenant, $site, , $user] = $this->data('label');
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);
        app(TenantManager::class)->forget();
        $url = "/t/{$tenant->slug}/admin/attendance-points/{$point->id}/label";
        $this->actingAs($user, 'tenant_web')->get($url)->assertForbidden();
        app(TenantManager::class)->initialize($tenant);
        $user->update(['is_admin' => true]);
        $admin = $user->refresh();
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($admin, 'tenant_web')
            ->get($url)
            ->assertOk()
            ->assertSeeInOrder(['Gestione Interventi', 'Sede', 'Via Test'])
            ->assertSee('Apri l’app Gestione Interventi');
    }

    public function test_attendance_and_tenant_user_resource_labels_are_localized(): void
    {
        $this->assertSame('punti di timbratura', AttendancePointResource::getPluralModelLabel());
        $this->assertSame('scansioni NFC/QR', AttendanceScanResource::getPluralModelLabel());
        $this->assertSame('timbrature', AttendanceRecordResource::getPluralModelLabel());
        $this->assertSame('utenti e accessi', TenantUserResource::getPluralModelLabel());
    }

    public function test_payload_resolution_endpoint_requires_auth_and_creates_only_preview(): void
    {
        [$tenant, $site, , $user] = $this->data('resolve');
        ['nfc_payload' => $payload] = app(AttendancePointTokenService::class)->createForSite($site);
        app(TenantManager::class)->forget();
        $url = "/t/{$tenant->slug}/operatore/credentials/resolve";
        $this->postJson($url, ['payload' => $payload])->assertRedirect("/t/{$tenant->slug}/operatore/login");
        auth()->forgetGuards();
        $this->actingAs($user, 'tenant_web')->postJson($url, ['payload' => $payload])->assertOk()->assertJsonPath('credential_type', 'nfc')->assertJsonPath('site.name', 'Sede');
        app(TenantManager::class)->initialize($tenant);
        $this->assertSame(1, AttendanceScan::count());
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_payload_resolution_rejects_user_without_operator_and_inactive_point(): void
    {
        [$tenant, $site, , $user] = $this->data('resolve-errors');
        ['point' => $point, 'qr_payload' => $payload] = app(AttendancePointTokenService::class)->createForSite($site);
        $orphan = TenantUser::create(['name' => 'Orfano', 'email' => 'orphan@test.local', 'password' => 'test-password', 'active' => true]);
        app(TenantManager::class)->forget();
        $url = "/t/{$tenant->slug}/operatore/credentials/resolve";
        $this->actingAs($orphan, 'tenant_web')->postJson($url, ['payload' => $payload])->assertForbidden();
        app(TenantManager::class)->initialize($tenant);
        $point->update(['active' => false]);
        $activeUser = $user->refresh();
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($activeUser, 'tenant_web')->postJson($url, ['payload' => $payload])->assertStatus(410);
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
            'device_token' => str_repeat('d', 64),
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

    public function test_admin_can_create_hashed_tenant_user_and_operator_access_together(): void
    {
        $this->data('access-service');
        $user = TenantUser::create(['name' => 'Utente', 'email' => 'utente@test.local', 'password' => 'secret-password', 'active' => true]);
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertNotSame('secret-password', $user->password);

        $operator = app(TenantUserAccessService::class)->createOperatorAndAccess(['name' => 'Nuovo Operatore', 'email' => 'accesso@test.local', 'password' => 'another-password', 'active' => true], ['phone' => '3331234567']);
        $this->assertNotNull($operator->tenant_user_id);
        $this->assertSame('accesso@test.local', $operator->tenantUser->email);
        $this->assertTrue(Hash::check('another-password', $operator->tenantUser->password));
    }

    public function test_duplicate_access_email_is_rejected_and_access_can_be_disabled(): void
    {
        $this->data('access-rules');
        $operator = Operator::create(['name' => 'Operatore senza accesso', 'active' => true]);
        TenantUser::create(['name' => 'Esistente', 'email' => 'duplicate@test.local', 'password' => 'password-test', 'active' => true]);
        try {
            app(TenantUserAccessService::class)->createAccessForOperator($operator, ['name' => $operator->name, 'email' => 'duplicate@test.local', 'password' => 'password-test', 'active' => true]);
            $this->fail('Email duplicata accettata.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $access = app(TenantUserAccessService::class)->createAccessForOperator($operator, ['name' => $operator->name, 'email' => 'operator-access@test.local', 'password' => 'password-test', 'active' => true]);
        app(TenantUserAccessService::class)->disable($operator->refresh());
        $this->assertFalse($access->refresh()->active);
        $this->assertFalse($operator->refresh()->active);
    }

    public function test_demo_preparation_checklist_and_resources_are_tenant_only(): void
    {
        [$tenant, $site] = $this->data('demo-checklist');
        app(AttendancePointTokenService::class)->createForSite($site);
        URL::defaults(['tenant' => $tenant->slug]);
        Filament::setCurrentPanel(Filament::getPanel('tenant'));
        $items = app(DemoPreparation::class)->checklist();
        $this->assertCount(10, $items);
        $this->assertTrue(collect($items)->contains(fn (array $item): bool => $item['label'] === 'Almeno un payload NFC' && $item['complete']));
        $this->assertContains(TenantUserResource::class, Filament::getPanel('tenant')->getResources());
        $this->assertNotContains(TenantUserResource::class, Filament::getPanel('admin')->getResources());
    }

    public function test_geocoding_service_uses_structured_cached_nominatim_query_and_limits_results(): void
    {
        Cache::flush();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(collect(range(1, 7))->map(fn (int $id): array => ['lat' => '43.84', 'lon' => '10.50', 'display_name' => "Risultato {$id}", 'place_id' => $id, 'osm_type' => 'way', 'osm_id' => $id, 'importance' => .8, 'address' => ['city' => 'Lucca']])->all())]);
        $service = app(GeocodingService::class);
        $query = ['street' => 'Via Roma 25', 'city' => 'Lucca', 'postalcode' => '55100', 'state' => 'LU'];
        $this->assertCount(5, $service->search($query));
        $this->assertCount(5, $service->search($query));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request): bool => $request['street'] === 'Via Roma 25' && $request['city'] === 'Lucca' && $request['limit'] === 5 && $request['countrycodes'] === 'it' && $request->hasHeader('User-Agent'));
    }

    public function test_geocoding_endpoints_require_admin_and_update_only_current_tenant_site(): void
    {
        [$tenant, $site, , $user] = $this->data('geocoding-endpoint');
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['lat' => '43.8500', 'lon' => '10.5100', 'display_name' => 'Via rilevata, Lucca', 'place_id' => 1, 'osm_type' => 'way', 'osm_id' => 2, 'importance' => .9, 'address' => ['road' => 'Via rilevata', 'city' => 'Lucca']])]);
        app(TenantManager::class)->forget();
        $base = "/t/{$tenant->slug}/admin/sites/{$site->id}";
        $this->actingAs($user, 'tenant_web')->postJson("{$base}/geocoding/search")->assertForbidden();
        app(TenantManager::class)->initialize($tenant);
        $user->update(['is_admin' => true]);
        $admin = $user->refresh();
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($admin, 'tenant_web')->postJson("{$base}/coordinates", ['latitude' => 43.85, 'longitude' => 10.51, 'source' => 'map_marker', 'verify' => true])->assertOk();
        app(TenantManager::class)->initialize($tenant);
        $this->assertSame('43.8500000', $site->refresh()->latitude);
        $this->assertSame('map_marker', $site->coordinates_source);
        $this->assertNotNull($site->coordinates_verified_at);
    }

    public function test_address_change_and_reverse_geocoding_do_not_silently_replace_coordinates_or_address(): void
    {
        [, $site] = $this->data('geocoding-address');
        $site->update(['latitude' => 43.84, 'longitude' => 10.50, 'geocoded_at' => now(), 'coordinates_verified_at' => now(), 'address' => 'Via Originale 1']);
        $site->update(['address' => 'Via Nuova 2']);
        $this->assertSame('43.8400000', $site->refresh()->latitude);
        $this->assertNull($site->coordinates_verified_at);
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['lat' => '43.84', 'lon' => '10.50', 'display_name' => 'Altro indirizzo', 'address' => ['road' => 'Altro']])]);
        app(GeocodingService::class)->reverse(43.84, 10.50);
        $this->assertSame('Via Nuova 2', $site->refresh()->address);
    }

    public function test_geocoding_reports_unsupported_provider_and_remote_failure(): void
    {
        Cache::flush();
        config(['geocoding.provider' => 'unsupported']);

        try {
            app(GeocodingService::class)->search(['street' => 'Via Roma 1', 'city' => 'Lucca']);
            $this->fail('Provider non supportato accettato.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Provider di geocodifica non supportato.', $exception->getMessage());
        }

        config(['geocoding.provider' => 'nominatim']);
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([], 503)]);

        try {
            app(GeocodingService::class)->search(['street' => 'Via Roma 2', 'city' => 'Lucca']);
            $this->fail('Errore remoto non segnalato.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Servizio di geocodifica temporaneamente non disponibile.', $exception->getMessage());
        }
    }

    public function test_geocoding_routes_are_tenant_admin_only_rate_limited_and_absent_from_central_panel(): void
    {
        [$tenant, $site, , $user] = $this->data('geocoding-routes');
        $user->update(['is_admin' => true]);
        $admin = $user->refresh();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $url = "/t/{$tenant->slug}/admin/sites/{$site->id}/geocoding/search";
        $this->actingAs($admin, 'tenant_web');

        foreach (range(1, 10) as $request) {
            $this->postJson($url)->assertOk();
        }
        $this->postJson($url)->assertTooManyRequests();
        $this->postJson("/admin/sites/{$site->id}/geocoding/search")->assertNotFound();
    }

    public function test_site_map_has_no_autocomplete_or_automatic_reverse_geocoding(): void
    {
        $javascript = file_get_contents(resource_path('js/site-map.js'));

        $this->assertStringNotContainsString("addEventListener('input'", $javascript);
        $this->assertStringContainsString("marker.on('dragend', event => setPosition", $javascript);
        $this->assertStringContainsString("root.querySelector('[data-reverse]').addEventListener('click'", $javascript);
        $this->assertStringNotContainsString('watchPosition', $javascript);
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
