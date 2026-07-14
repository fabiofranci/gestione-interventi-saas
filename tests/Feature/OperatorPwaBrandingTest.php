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

        $response = $this->get("/t/{$tenant->slug}/manifest.webmanifest")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json');

        $response
            ->assertJsonPath('name', 'Gestione Interventi')
            ->assertJsonPath('short_name', 'Interventi')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('orientation', 'portrait-primary')
            ->assertJsonPath('start_url', "/t/{$tenant->slug}/operatore")
            ->assertJsonPath('scope', "/t/{$tenant->slug}/")
            ->assertJsonCount(4, 'icons');

        $this->get('/t/tenant-inesistente/manifest.webmanifest')->assertNotFound();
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
            ->assertSee("/t/{$tenant->slug}/manifest.webmanifest", false)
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
            ->assertSee('/images/brand/logo.svg', false);

        $this->assertStringContainsString("const CACHE = 'gi-static-v3'", $worker);
        $this->assertStringContainsString('/images/brand/logo.svg', $worker);
        $this->assertStringContainsString('/images/brand/pwa-512.png', $worker);
        $this->assertStringContainsString("manifest['resources/css/operator.css']", $worker);
        $this->assertStringContainsString('/build/fonts-manifest.json', $worker);
        $this->assertStringNotContainsString('indexedDB.deleteDatabase', $worker);
        $this->assertStringNotContainsString('pending_attendance_events', $worker);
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
