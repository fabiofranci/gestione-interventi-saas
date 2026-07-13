<?php

namespace Tests\Feature;

use App\Filament\Tenant\Resources\Sites\Pages\EditSite;
use App\Models\Client;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\TenantManager;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class SiteCoordinatePersistenceTest extends TestCase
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

    public function test_sites_table_and_model_support_decimal_coordinates(): void
    {
        [, $site] = $this->tenantWithSite('coordinate-schema');

        $this->assertTrue(Schema::connection('tenant')->hasColumns('sites', ['latitude', 'longitude']));
        $this->assertContains('latitude', $site->getFillable());
        $this->assertContains('longitude', $site->getFillable());
        $this->assertSame('decimal:7', $site->getCasts()['latitude']);
        $this->assertSame('decimal:7', $site->getCasts()['longitude']);
    }

    public function test_manual_coordinates_are_saved_and_restored_in_the_edit_form(): void
    {
        [, $site] = $this->tenantWithSite('coordinate-manual');

        Livewire::test(EditSite::class, ['record' => $site->getKey()])
            ->fillForm([
                'latitude' => '43.12345678',
                'longitude' => '10.76543219',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('43.1234568', $site->refresh()->latitude);
        $this->assertSame('10.7654322', $site->longitude);

        Livewire::test(EditSite::class, ['record' => $site->getKey()])
            ->assertFormSet([
                'latitude' => '43.1234568',
                'longitude' => '10.7654322',
            ])
            ->assertSeeHtml('data-state-path="data"')
            ->assertSee('43.1234568, 10.7654322');
    }

    public function test_existing_coordinates_can_be_changed_to_zero_and_negative_values(): void
    {
        [, $site] = $this->tenantWithSite('coordinate-zero-negative', [
            'latitude' => '43.8430000',
            'longitude' => '10.5079000',
        ]);

        Livewire::test(EditSite::class, ['record' => $site->getKey()])
            ->fillForm([
                'latitude' => 0,
                'longitude' => '-73.9857000',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $site->refresh();
        $this->assertSame('0.0000000', $site->latitude);
        $this->assertSame('-73.9857000', $site->longitude);
    }

    public function test_coordinate_updates_are_isolated_to_the_initialized_tenant(): void
    {
        [$firstTenant, $firstSite, $firstAdmin] = $this->tenantWithSite('coordinate-isolation-a');
        app(TenantManager::class)->forget();
        [, $secondSite] = $this->tenantWithSite('coordinate-isolation-b');
        app(TenantManager::class)->forget();

        app(TenantManager::class)->initialize($firstTenant);
        URL::defaults(['tenant' => $firstTenant->slug]);
        $this->actingAs($firstAdmin, 'tenant_web');

        Livewire::test(EditSite::class, ['record' => $firstSite->getKey()])
            ->fillForm(['latitude' => '45.4642000', 'longitude' => '9.1900000'])
            ->call('save')
            ->assertHasNoFormErrors();

        app(TenantManager::class)->forget();
        $secondTenant = Tenant::query()->where('slug', 'coordinate-isolation-b')->firstOrFail();
        app(TenantManager::class)->initialize($secondTenant);

        $this->assertNull($secondSite->fresh()->latitude);
        $this->assertNull($secondSite->longitude);
    }

    public function test_leaflet_updates_livewire_state_and_dispatches_bubbling_dom_events(): void
    {
        $javascript = file_get_contents(resource_path('js/site-map.js'));

        $this->assertStringContainsString("root.dataset.statePath || 'data'", $javascript);
        $this->assertStringContainsString('wire?.$set(paths.latitude, latitude, false)', $javascript);
        $this->assertStringContainsString('wire?.$set(paths.longitude, longitude, false)', $javascript);
        $this->assertStringContainsString("new Event('input', { bubbles: true })", $javascript);
        $this->assertStringContainsString("new Event('change', { bubbles: true })", $javascript);
        $this->assertStringContainsString('const hasCoordinates =', $javascript);
    }

    /** @param array<string, mixed> $siteAttributes
     * @return array{Tenant, Site, TenantUser}
     */
    private function tenantWithSite(string $slug, array $siteAttributes = []): array
    {
        $database = tempnam(sys_get_temp_dir(), "site-coordinate-{$slug}-");
        $this->tenantDatabases[] = $database;
        $tenant = Tenant::create([
            'name' => "Tenant {$slug}",
            'slug' => $slug,
            'database_name' => $database,
            'status' => 'active',
        ]);

        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);

        $client = Client::create(['company_name' => 'Cliente coordinate']);
        $site = Site::create(array_merge([
            'client_id' => $client->id,
            'name' => 'Cantiere coordinate',
            'address' => 'Via delle Coordinate 1',
        ], $siteAttributes));
        $admin = TenantUser::create([
            'name' => 'Amministratore',
            'email' => "admin-{$slug}@example.test",
            'password' => 'password-test',
            'is_admin' => true,
            'active' => true,
        ]);

        URL::defaults(['tenant' => $tenant->slug]);
        Filament::setCurrentPanel(Filament::getPanel('tenant'));
        $this->actingAs($admin, 'tenant_web');

        return [$tenant, $site, $admin];
    }
}
