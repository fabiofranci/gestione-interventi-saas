<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AttendancePointTokenService;
use App\Services\OfflineAuthorizationService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class OperatorOfflineDataTest extends TestCase
{
    use RefreshDatabase;

    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Carbon::setTestNow('2026-07-12 09:30:00');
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

    public function test_endpoint_requires_authentication_and_an_associated_active_operator(): void
    {
        [$tenant, $user] = $this->tenantData('offline-auth');
        $url = "/t/{$tenant->slug}/operatore/offline-data/sync";
        app(TenantManager::class)->forget();

        $this->postJson($url, ['device_token' => str_repeat('a', 64)])->assertRedirect("/t/{$tenant->slug}/operatore/login");
        app(TenantManager::class)->initialize($tenant);
        $unassociated = TenantUser::create(['name' => 'Senza operatore', 'email' => 'none@test.local', 'password' => 'password-test', 'active' => true]);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($unassociated, 'tenant_web')->postJson($url, ['device_token' => str_repeat('a', 64)])->assertForbidden();
    }

    public function test_dataset_contains_only_assigned_current_data_and_hashed_credentials(): void
    {
        [$tenant, $user, $operator, $site] = $this->tenantData('offline-dataset');
        $otherSite = Site::create(['client_id' => $site->client_id, 'name' => 'Estraneo', 'address' => 'Altrove', 'active' => true]);
        $other = Operator::create(['name' => 'Altro', 'active' => true]);
        $today = $this->intervention($site, $operator, 'Oggi', now()->addHour());
        $tomorrow = $this->intervention($site, $operator, 'Domani', now()->addDay());
        $inProgress = $this->intervention($site, $operator, 'In corso precedente', now()->subDays(2), 'in_progress');
        $this->intervention($site, $operator, 'Dopodomani', now()->addDays(2));
        $this->intervention($otherSite, $other, 'Altro operatore', now());
        $tokens = app(AttendancePointTokenService::class)->createForSite($site);
        $rawNfc = $tokens['nfc_token'];
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $response = $this->actingAs($user, 'tenant_web')->postJson("/t/{$tenant->slug}/operatore/offline-data/sync", ['device_token' => str_repeat('b', 64)])->assertOk();

        $response->assertJsonPath('profile.tenant', $tenant->slug)->assertJsonPath('profile.tenant_name', $tenant->name)->assertJsonCount(3, 'interventions')->assertJsonCount(1, 'sites')->assertJsonCount(1, 'attendance_points')->assertJsonCount(2, 'credentials');
        $ids = collect($response->json('interventions'))->pluck('public_id');
        $this->assertEqualsCanonicalizing([$today->public_id, $tomorrow->public_id, $inProgress->public_id], $ids->all());
        $this->assertStringNotContainsString($rawNfc, $response->content());
        $this->assertStringNotContainsString('"id":', $response->content());
        $this->assertSame(64, strlen($response->json('credentials.0.hash')));
        $this->assertDoesNotMatchRegularExpression('/^\d+$/', $operator->public_id);
    }

    public function test_daily_authorization_is_signed_and_bound_to_tenant_operator_and_device(): void
    {
        [$tenant, $user, $operator] = $this->tenantData('offline-signature');
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $response = $this->actingAs($user, 'tenant_web')->postJson("/t/{$tenant->slug}/operatore/offline-data/sync", ['device_token' => str_repeat('c', 64)])->assertOk();
        $payload = app(OfflineAuthorizationService::class)->verify($response->json('authorization.token'));

        $this->assertSame($tenant->slug, $payload['tenant']);
        $this->assertSame($operator->public_id, $payload['operator']);
        $this->assertSame($response->json('profile.device_public_id'), $payload['device']);
        $this->assertSame('2026-07-12', $payload['date']);
        $this->assertSame('2026-07-12T23:59:59+00:00', $response->json('authorization.expires_at'));
        $this->expectException(\RuntimeException::class);
        app(OfflineAuthorizationService::class)->verify($response->json('authorization.token').'altered');
    }

    public function test_endpoint_is_tenant_scoped_and_not_exposed_by_the_central_panel(): void
    {
        [$tenant] = $this->tenantData('offline-route');
        $route = Route::getRoutes()->getByName('operator.offline-data.sync');

        $this->assertSame('t/{tenant}/operatore/offline-data/sync', $route->uri());
        app(TenantManager::class)->forget();
        $this->postJson('/admin/operatore/offline-data/sync', ['device_token' => str_repeat('d', 64)])->assertNotFound();
        $this->postJson('/t/tenant-inesistente/operatore/offline-data/sync', ['device_token' => str_repeat('d', 64)])->assertNotFound();
    }

    public function test_frontend_offline_module_has_versioned_stores_and_attendance_queue(): void
    {
        $javascript = file_get_contents(resource_path('js/operator-offline.js'));
        $worker = file_get_contents(public_path('service-worker.js'));

        foreach (['offline_profile', 'offline_authorization', 'offline_interventions', 'offline_sites', 'offline_attendance_points', 'offline_credentials', 'sync_metadata'] as $store) {
            $this->assertStringContainsString($store, $javascript);
        }
        foreach (['parseCredentialPayload', 'extractCredentialCode', 'hashCredentialCode', 'resolveOfflineCredential', 'findCompatibleInterventions'] as $function) {
            $this->assertStringContainsString("function {$function}", $javascript);
        }
        foreach (['enqueuePendingAttendanceEvent', 'listPendingAttendanceEvents', 'updatePendingEventStatus', 'deriveLocalInterventionState', 'validateLocalSequence', 'buildSyncBatch', 'applySyncResults'] as $function) {
            $this->assertStringContainsString("function {$function}", $javascript);
        }
        $this->assertStringContainsString('DB_VERSION = 2', $javascript);
        $this->assertStringContainsString('pending_attendance_events', $javascript);
        $this->assertStringContainsString('function offlineOverview', $javascript);
        $this->assertStringNotContainsString('indexedDB', $worker);
        $this->assertStringNotContainsString('pending_attendance_events', $worker);
        $this->assertStringContainsString('content-type', $javascript);
        $this->assertStringContainsString('Sessione scaduta. Accedi nuovamente online.', $javascript);
        $this->assertStringNotContainsString('watchPosition', $javascript);
        $this->assertStringContainsString("url.pathname.includes('/offline-data')", $worker);
        $this->assertStringContainsString("url.pathname.includes('/admin')", $worker);
    }

    public function test_operator_home_prioritizes_work_and_only_shows_offline_details_when_needed(): void
    {
        $blade = file_get_contents(resource_path('views/operator/home.blade.php'));

        $this->assertStringNotContainsString('Dati disponibili offline', $blade);
        $this->assertStringNotContainsString('Ultimo accesso online', $blade);
        $this->assertStringNotContainsString('Ultima sincronizzazione', $blade);
        $this->assertStringContainsString('id="offline-status-panel" class="card card--warning" hidden', $blade);
        $this->assertStringContainsString('id="offline-queue-card" class="card card--warning" hidden', $blade);
        $this->assertStringContainsString('Intervento corrente', $blade);
        $this->assertStringContainsString('Prossimo intervento', $blade);
        $this->assertStringContainsString('Timbratura libera', $blade);
        $this->assertStringContainsString("Intl.DateTimeFormat('it-IT'", $blade);
        $this->assertStringContainsString('id="free-message"', $blade);
        $this->assertStringContainsString('Seleziona prima l’intervento da iniziare o terminare.', $blade);
        $this->assertStringNotContainsString('id="free-submit" class="btn" type="button" disabled', $blade);
    }

    private function tenantData(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'offline-');
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::create(['company_name' => 'Cliente']);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Sede', 'address' => 'Via Test', 'latitude' => 43.843, 'longitude' => 10.5079, 'allowed_radius_meters' => 150, 'active' => true]);
        $user = TenantUser::create(['name' => 'Mario', 'email' => "{$slug}@test.local", 'password' => 'test-password', 'active' => true]);
        $operator = Operator::create(['tenant_user_id' => $user->id, 'name' => 'Mario', 'active' => true]);

        return [$tenant, $user, $operator, $site];
    }

    private function intervention(Site $site, Operator $operator, string $title, Carbon $start, string $status = 'scheduled'): Intervention
    {
        return Intervention::create(['site_id' => $site->id, 'operator_id' => $operator->id, 'title' => $title, 'scheduled_start' => $start, 'scheduled_end' => $start->copy()->addHour(), 'actual_start' => $status === 'in_progress' ? $start : null, 'status' => $status]);
    }
}
