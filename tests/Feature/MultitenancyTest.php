<?php

namespace Tests\Feature;

use App\Http\Middleware\InitializeTenantBySlug;
use App\Http\Responses\TenantAwareLoginResponse;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\TenantManager;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        $compiledViews = sys_get_temp_dir().'/gestione-interventi-compiled-views';

        if (! is_dir($compiledViews)) {
            mkdir($compiledViews, 0755, true);
        }

        config(['view.compiled' => $compiledViews]);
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

    public function test_tenant_user_uses_the_tenant_connection(): void
    {
        $this->assertSame('tenant', (new TenantUser)->getConnectionName());
    }

    public function test_active_admin_can_access_the_tenant_panel(): void
    {
        $user = new TenantUser(['is_admin' => true, 'active' => true]);

        $this->assertTrue($user->canAccessPanel(Filament::getPanel('tenant')));
    }

    public function test_non_admin_cannot_access_the_tenant_panel(): void
    {
        $user = new TenantUser(['is_admin' => false, 'active' => true]);

        $this->assertFalse($user->canAccessPanel(Filament::getPanel('tenant')));
    }

    public function test_unknown_tenant_panel_returns_not_found(): void
    {
        $this->get('/t/missing/admin')->assertNotFound();
    }

    public function test_unauthenticated_tenant_admin_redirects_to_the_tenant_login(): void
    {
        $this->createTenant();

        $this->get('/t/modo-service-demo/admin')
            ->assertRedirect('/t/modo-service-demo/admin/login');
    }

    public function test_tenant_login_page_responds(): void
    {
        $this->createTenant();

        $this->get('/t/modo-service-demo/admin/login')->assertOk()->assertSessionHas('tenant_slug', 'modo-service-demo');
    }

    public function test_nested_tenant_middleware_does_not_forget_outer_context(): void
    {
        $tenant = $this->createTenant();
        $this->artisan('tenant:migrate', ['tenant' => $tenant->slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $request = Request::create('/t/modo-service-demo/admin/login');
        $request->setRouteResolver(function () {
            $route = new \Illuminate\Routing\Route('GET', 't/{tenant}/admin/login', fn () => null);
            $route->bind(request());
            $route->setParameter('tenant', 'modo-service-demo');

            return $route;
        });

        app(InitializeTenantBySlug::class)->handle($request, function () use ($tenant) {
            $this->assertSame($tenant->database_name, DB::connection('tenant')->getDatabaseName());

            return response()->noContent();
        });

        $this->assertTrue(app(TenantManager::class)->hasCurrent());
        $this->assertSame($tenant->slug, app(TenantManager::class)->current()?->slug);
    }

    public function test_tenant_login_response_redirects_to_dashboard_with_the_tenant_slug(): void
    {
        $tenant = $this->createTenant();
        app(TenantManager::class)->initialize($tenant);
        Filament::setCurrentPanel(Filament::getPanel('tenant'));

        $response = app(LoginResponse::class)->toResponse(request());

        $this->assertInstanceOf(TenantAwareLoginResponse::class, app(LoginResponse::class));
        $this->assertSame(
            url('/t/modo-service-demo/admin'),
            $response->getTargetUrl(),
        );
    }

    public function test_livewire_request_resolves_tenant_from_referer_and_stores_it_in_session(): void
    {
        $tenant = $this->createTenant();
        $this->artisan('tenant:migrate', ['tenant' => $tenant->slug])->assertSuccessful();

        Route::middleware([
            StartSession::class,
            InitializeTenantBySlug::class,
        ])->post('/livewire-test/update', function () {
            return response()->json([
                'tenant' => app(TenantManager::class)->current()?->slug,
                'database' => DB::connection('tenant')->getDatabaseName(),
                'users' => TenantUser::query()->count(),
            ]);
        })->name('test.livewire.update');

        $this->withSession(['tenant_slug' => 'modo-service-demo'])
            ->withHeader('X-Livewire', 'true')
            ->withHeader('Referer', url('/t/modo-service-demo/admin/login'))
            ->post('/livewire-test/update')
            ->assertOk()
            ->assertJson([
                'tenant' => 'modo-service-demo',
                'database' => $tenant->database_name,
                'users' => 0,
            ])
            ->assertSessionHas('tenant_slug', 'modo-service-demo');

        $this->assertNull(config('database.connections.tenant.database'));
    }

    public function test_livewire_request_can_fall_back_to_tenant_session(): void
    {
        $tenant = $this->createTenant();

        Route::middleware([
            StartSession::class,
            InitializeTenantBySlug::class,
        ])->post('/livewire-test/update', function () use ($tenant) {
            $this->assertSame($tenant->database_name, config('database.connections.tenant.database'));

            return response()->noContent();
        });

        $this->withSession(['tenant_slug' => 'modo-service-demo'])
            ->withHeader('X-Livewire', 'true')
            ->post('/livewire-test/update')
            ->assertNoContent();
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

    public function test_tenant_make_user_creates_an_admin_in_the_tenant_database(): void
    {
        $tenant = $this->createTenant();

        $this->artisan('tenant:migrate', ['tenant' => $tenant->slug])->assertSuccessful();

        $this->artisan('tenant:make-user', ['tenant' => $tenant->slug])
            ->expectsQuestion('Nome', 'Amministratore Test')
            ->expectsQuestion('Email', 'admin@example.test')
            ->expectsQuestion('Password', 'password-sicura')
            ->assertSuccessful();

        app(TenantManager::class)->initialize($tenant);
        $user = TenantUser::query()->where('email', 'admin@example.test')->firstOrFail();

        $this->assertTrue($user->is_admin);
        $this->assertTrue($user->active);
        $this->assertTrue(Hash::check('password-sicura', $user->password));
        $this->assertDatabaseMissing('users', ['email' => 'admin@example.test']);
    }

    public function test_central_admin_panel_still_responds(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk();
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
