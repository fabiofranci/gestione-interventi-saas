<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperatorPwaBrandingTest extends TestCase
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
        app(TenantManager::class)->forget();

        foreach ($this->databases as $database) {
            if (file_exists($database)) {
                unlink($database);
            }
        }

        parent::tearDown();
    }

    public function test_operator_login_uses_local_brand_and_dynamic_tenant_name(): void
    {
        [$tenant] = $this->tenantData('pwa-login', 'Azienda Prova');
        app(TenantManager::class)->forget();

        $this->get("/t/{$tenant->slug}/operatore/login")
            ->assertOk()
            ->assertSee('Accesso operatore')
            ->assertSee('Azienda Prova')
            ->assertSee('/images/brand/logo.svg', false)
            ->assertDontSee('gestione-interventi.it/images', false);
    }

    public function test_tenant_manifest_is_installable_and_scoped_to_the_current_tenant(): void
    {
        [$tenant] = $this->tenantData('pwa-manifest', 'Tenant Manifest');
        app(TenantManager::class)->forget();

        $response = $this->get("/t/{$tenant->slug}/operatore/manifest.webmanifest")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json');

        $response
            ->assertJsonPath('name', 'Gestione Interventi – Tenant Manifest')
            ->assertJsonPath('short_name', 'Tenant Manifest')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('orientation', 'portrait')
            ->assertJsonPath('id', "/t/{$tenant->slug}/operatore")
            ->assertJsonPath('start_url', "/t/{$tenant->slug}/operatore")
            ->assertJsonPath('scope', "/t/{$tenant->slug}/operatore")
            ->assertJsonCount(4, 'icons');

        $this->get("/t/{$tenant->slug}/manifest.webmanifest")
            ->assertRedirect("/t/{$tenant->slug}/operatore/manifest.webmanifest");
        $this->get('/t/tenant-inesistente/operatore/manifest.webmanifest')->assertNotFound();
    }

    public function test_authenticated_operator_sees_branded_dashboard_for_the_right_tenant(): void
    {
        [$tenant, $user, $operator, $site] = $this->tenantData('pwa-dashboard', 'Impresa Alfa');
        Intervention::create([
            'site_id' => $site->id,
            'operator_id' => $operator->id,
            'title' => 'Pulizia uffici',
            'scheduled_start' => today()->setTime(9, 0),
            'scheduled_end' => today()->setTime(11, 0),
        ]);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $this->actingAs($user, 'tenant_web')->get("/t/{$tenant->slug}/operatore")
            ->assertOk()
            ->assertSee('Impresa Alfa')
            ->assertSee('Pulizia uffici')
            ->assertSee('Leggi NFC')
            ->assertSee('Scansiona QR')
            ->assertSee('Timbratura libera')
            ->assertSee("/t/{$tenant->slug}/operatore/manifest.webmanifest", false)
            ->assertSee('Installa app')
            ->assertDontSee('Modo Service');
    }

    public function test_local_icons_have_the_expected_dimensions_and_manifest_has_no_remote_assets(): void
    {
        $icons = [
            'favicon-32.png' => [32, 32],
            'apple-touch-icon.png' => [180, 180],
            'pwa-192.png' => [192, 192],
            'pwa-512.png' => [512, 512],
            'pwa-maskable-192.png' => [192, 192],
            'pwa-maskable-512.png' => [512, 512],
            'icon-192.png' => [192, 192],
            'icon-512.png' => [512, 512],
            'icon-maskable-192.png' => [192, 192],
            'icon-maskable-512.png' => [512, 512],
        ];

        foreach ($icons as $file => $expectedSize) {
            $path = public_path("images/brand/{$file}");
            $this->assertFileExists($path);
            $this->assertSame($expectedSize, array_slice(getimagesize($path), 0, 2));
        }

        $manifest = file_get_contents(public_path('manifest.webmanifest'));
        $this->assertJson($manifest);
        $this->assertStringNotContainsString('http://', $manifest);
        $this->assertStringNotContainsString('https://', $manifest);
        $this->assertFileExists(public_path('images/brand/logo.svg'));
        $this->assertFileExists(public_path('images/brand/logo-mark.svg'));
    }

    public function test_offline_shell_caches_brand_and_never_deletes_indexeddb(): void
    {
        $worker = file_get_contents(public_path('service-worker.js'));

        $this->get('/offline')
            ->assertOk()
            ->assertSee('Connessione assente')
            ->assertSee('/images/brand/logo.svg', false)
            ->assertDontSee('csrf-token');

        $this->assertStringContainsString('const cachePrefix = `gi-operator-${tenant}-`', $worker);
        $this->assertStringContainsString('key.startsWith(cachePrefix) && key !== cacheName', $worker);
        $this->assertStringContainsString("event.data?.type === 'SKIP_WAITING'", $worker);
        $this->assertStringContainsString('/images/brand/logo.svg', $worker);
        $this->assertStringContainsString('/images/brand/icon-512.png', $worker);
        $this->assertStringContainsString("'resources/js/operator-pwa.js'", $worker);
        $this->assertStringContainsString('/build/fonts-manifest.json', $worker);
        $this->assertStringContainsString("url.pathname.includes('/offline-data')", $worker);
        $this->assertStringContainsString('caches.open(cacheName)', $worker);
        $this->assertStringNotContainsString("caches.match('/offline')", $worker);
        $this->assertStringNotContainsString('indexedDB.deleteDatabase', $worker);
        $this->assertStringNotContainsString('pending_attendance_events', $worker);
    }

    public function test_pwa_install_and_update_management_is_operator_only(): void
    {
        $javascript = file_get_contents(resource_path('js/operator-pwa.js'));

        foreach (['beforeinstallprompt', 'appinstalled', 'display-mode: standalone', 'navigator.standalone', 'userChoice', 'getRegistrations', 'unregister', 'updatefound', 'controllerchange', 'SKIP_WAITING'] as $feature) {
            $this->assertStringContainsString($feature, $javascript);
        }

        $this->get('/admin/login')
            ->assertOk()
            ->assertDontSee('operator-pwa.js', false)
            ->assertDontSee('/operatore/manifest.webmanifest', false);
    }

    public function test_service_worker_is_publicly_accessible_with_the_required_scope_header(): void
    {
        $this->get('/service-worker.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript')
            ->assertHeader('Service-Worker-Allowed', '/');
    }

    public function test_manifest_and_cache_identity_are_isolated_between_tenants(): void
    {
        [$first] = $this->tenantData('tenant-primo', 'Tenant Primo');
        app(TenantManager::class)->forget();
        [$second] = $this->tenantData('tenant-secondo', 'Tenant Secondo');
        app(TenantManager::class)->forget();

        $firstManifest = $this->get("/t/{$first->slug}/operatore/manifest.webmanifest")->assertOk()->json();
        $secondManifest = $this->get("/t/{$second->slug}/operatore/manifest.webmanifest")->assertOk()->json();

        $this->assertNotSame($firstManifest['id'], $secondManifest['id']);
        $this->assertNotSame($firstManifest['name'], $secondManifest['name']);
        $this->assertStringNotContainsString('/admin', $firstManifest['scope']);
    }

    public function test_inactive_tenant_cannot_receive_an_installable_manifest(): void
    {
        Tenant::create([
            'name' => 'Tenant Inattivo',
            'slug' => 'tenant-inattivo',
            'database_name' => 'not-used',
            'status' => 'suspended',
        ]);

        $this->get('/t/tenant-inattivo/operatore/manifest.webmanifest')->assertNotFound();
    }

    private function tenantData(string $slug, string $name): array
    {
        $database = tempnam(sys_get_temp_dir(), 'pwa-brand-');
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => $name, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::create(['company_name' => 'Cliente Demo']);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Sede Centrale', 'address' => 'Via Roma 1', 'active' => true]);
        $user = TenantUser::create(['name' => 'Mario Rossi', 'email' => "{$slug}@test.local", 'password' => 'test-password', 'active' => true]);
        $operator = Operator::create(['tenant_user_id' => $user->id, 'name' => 'Mario Rossi', 'active' => true]);

        return [$tenant, $user, $operator, $site];
    }
}
