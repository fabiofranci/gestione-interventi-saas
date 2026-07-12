<?php

namespace Tests\Feature;

use App\Filament\Tenant\Resources\Clients\ClientResource;
use App\Filament\Tenant\Resources\Operators\OperatorResource;
use App\Filament\Tenant\Resources\Sites\SiteResource;
use App\Models\Client;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\TenantManager;
use Database\Seeders\DemoTenantDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TenantDirectoriesTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string> */
    private array $tenantDatabases = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.tenant' => [
            'driver' => 'sqlite',
            'database' => null,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->forget();

        foreach ($this->tenantDatabases as $database) {
            if (file_exists($database)) {
                unlink($database);
            }
        }

        parent::tearDown();
    }

    public function test_operational_models_use_only_the_tenant_connection(): void
    {
        $this->assertSame('tenant', (new Operator)->getConnectionName());
        $this->assertSame('tenant', (new Client)->getConnectionName());
        $this->assertSame('tenant', (new Site)->getConnectionName());
    }

    public function test_client_site_relationships_and_restricted_deletion(): void
    {
        $tenant = $this->createMigratedTenant('relations');
        app(TenantManager::class)->initialize($tenant);

        $client = Client::create(['company_name' => 'Cliente Test']);
        $site = $client->sites()->create(['name' => 'Sede', 'address' => 'Via Test 1']);

        $this->assertTrue($client->sites->first()->is($site));
        $this->assertTrue($site->client->is($client));

        $this->expectException(LogicException::class);
        $client->delete();
    }

    public function test_demo_seeder_is_idempotent(): void
    {
        $tenant = $this->createMigratedTenant('seed');
        app(TenantManager::class)->initialize($tenant);

        app(DemoTenantDataSeeder::class)->run();
        app(DemoTenantDataSeeder::class)->run();

        $this->assertSame(2, Client::count());
        $this->assertSame(2, Site::count());
        $this->assertSame(2, Operator::count());
    }

    public function test_seed_command_populates_only_the_selected_tenant_and_forgets_it(): void
    {
        $first = $this->createMigratedTenant('first');
        $second = $this->createMigratedTenant('second');

        $this->artisan('tenant:seed-demo', ['tenant' => $first->slug])->assertSuccessful();
        $this->assertFalse(app(TenantManager::class)->hasCurrent());

        app(TenantManager::class)->initialize($first);
        $this->assertSame(2, Client::count());
        app(TenantManager::class)->forget();

        app(TenantManager::class)->initialize($second);
        $this->assertSame(0, Client::count());
    }

    public function test_resources_are_registered_only_in_the_tenant_panel(): void
    {
        $resources = [ClientResource::class, SiteResource::class, OperatorResource::class];

        foreach ($resources as $resource) {
            $this->assertContains($resource, Filament::getPanel('tenant')->getResources());
            $this->assertNotContains($resource, Filament::getPanel('admin')->getResources());
        }

        $admin = new TenantUser(['is_admin' => true, 'active' => true]);
        $this->assertTrue($admin->canAccessPanel(Filament::getPanel('tenant')));
    }

    public function test_tenant_resources_are_accessible_to_an_admin_tenant_user(): void
    {
        $tenant = $this->createMigratedTenant('resource-access');
        app(TenantManager::class)->initialize($tenant);
        $admin = TenantUser::create([
            'name' => 'Amministratore',
            'email' => 'resource-admin@example.test',
            'password' => 'password-test',
            'is_admin' => true,
            'active' => true,
        ]);
        app(TenantManager::class)->forget();

        $this->actingAs($admin, 'tenant_web');

        foreach (['clients', 'sites', 'operators'] as $resource) {
            $this->get("/t/{$tenant->slug}/admin/{$resource}")->assertOk();
        }
    }

    public function test_operational_query_without_initialized_tenant_is_rejected(): void
    {
        $this->expectException(LogicException::class);
        Client::query()->count();
    }

    public function test_data_is_isolated_between_two_tenant_databases(): void
    {
        $first = $this->createMigratedTenant('isolated-a');
        $second = $this->createMigratedTenant('isolated-b');

        app(TenantManager::class)->initialize($first);
        Client::create(['company_name' => 'Visibile solo in A']);
        app(TenantManager::class)->forget();

        app(TenantManager::class)->initialize($second);
        $this->assertFalse(Client::where('company_name', 'Visibile solo in A')->exists());
    }

    private function createMigratedTenant(string $slug): Tenant
    {
        $database = tempnam(sys_get_temp_dir(), "tenant-{$slug}-");
        $this->tenantDatabases[] = $database;

        $tenant = Tenant::create([
            'name' => "Tenant {$slug}",
            'slug' => $slug,
            'database_name' => $database,
            'status' => 'active',
        ]);

        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();

        return $tenant;
    }
}
