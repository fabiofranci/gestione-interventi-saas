<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MultitenancyTest extends TestCase
{
    use RefreshDatabase;

    private string $tenantDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantDatabase = tempnam(sys_get_temp_dir(), 'tenant-test-');

        config([
            'database.connections.tenant' => [
                'driver' => 'sqlite',
                'database' => null,
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->forget();

        if (isset($this->tenantDatabase) && file_exists($this->tenantDatabase)) {
            unlink($this->tenantDatabase);
        }

        parent::tearDown();
    }

    public function test_it_creates_a_tenant_with_an_automatic_uuid(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Modo Service Demo',
            'slug' => 'modo-service-demo',
            'database_name' => $this->tenantDatabase,
            'status' => 'active',
            'is_demo' => true,
        ]);

        $this->assertNotNull($tenant->uuid);
        $this->assertTrue($tenant->is_demo);
        $this->assertDatabaseHas('tenants', ['slug' => 'modo-service-demo']);
    }

    public function test_it_initializes_and_forgets_the_tenant_connection(): void
    {
        $tenant = $this->createTenant();
        $manager = app(TenantManager::class);

        $manager->initialize($tenant);

        $this->assertTrue($manager->hasCurrent());
        $this->assertTrue($manager->current()->is($tenant));
        $this->assertSame($this->tenantDatabase, config('database.connections.tenant.database'));
        $this->assertSame($this->tenantDatabase, DB::connection('tenant')->getDatabaseName());

        $manager->forget();

        $this->assertFalse($manager->hasCurrent());
        $this->assertNull(config('database.connections.tenant.database'));
    }

    public function test_tenant_middleware_returns_not_found_for_an_unknown_tenant(): void
    {
        Route::middleware('tenant')->get('/test-tenants/{tenant}', fn () => 'ok');

        $this->get('/test-tenants/missing')->assertNotFound();
    }

    public function test_tenant_migrate_runs_only_tenant_migrations_for_the_demo_tenant(): void
    {
        $this->createTenant();

        $this->artisan('tenant:migrate', ['tenant' => 'modo-service-demo'])
            ->expectsOutputToContain('Migrazione tenant: Modo Service Demo (modo-service-demo)')
            ->assertSuccessful();

        app(TenantManager::class)->initialize(Tenant::query()->firstOrFail());

        $this->assertTrue(Schema::connection('tenant')->hasTable('tenant_settings'));
        $this->assertFalse(Schema::connection('tenant')->hasTable('tenants'));
    }

    private function createTenant(): Tenant
    {
        return Tenant::query()->create([
            'name' => 'Modo Service Demo',
            'slug' => 'modo-service-demo',
            'database_name' => $this->tenantDatabase,
            'status' => 'active',
            'is_demo' => true,
        ]);
    }
}
