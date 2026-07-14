<?php

namespace Tests\Feature;

use App\Enums\InterventionStatus;
use App\Exceptions\InvalidInterventionTransition;
use App\Filament\Tenant\Pages\CalendarioInterventi;
use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Filament\Tenant\Widgets\InterventionStatsWidget;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\InterventionService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Database\Seeders\DemoTenantDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class InterventionManagementTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string> */
    private array $databases = [];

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
        Carbon::setTestNow();
        app(TenantManager::class)->forget();

        foreach ($this->databases as $database) {
            if (file_exists($database)) {
                unlink($database);
            }
        }

        parent::tearDown();
    }

    public function test_intervention_uses_tenant_connection_and_relationships(): void
    {
        [$site, $operator] = $this->initializeTenantWithDirectoryData('relations');
        $intervention = $this->createIntervention($site, $operator);

        $this->assertSame('tenant', $intervention->getConnectionName());
        $this->assertTrue($intervention->site->is($site));
        $this->assertTrue($intervention->operator->is($operator));
        $this->assertTrue($site->interventions->first()->is($intervention));
    }

    public function test_scheduled_end_must_follow_scheduled_start(): void
    {
        [$site] = $this->initializeTenantWithDirectoryData('dates');

        $this->expectException(InvalidInterventionTransition::class);
        $this->createIntervention($site, null, [
            'scheduled_start' => now()->addHour(),
            'scheduled_end' => now(),
        ]);
    }

    public function test_service_starts_and_completes_using_server_times(): void
    {
        Carbon::setTestNow('2026-07-11 10:00:00');
        [$site, $operator, $user] = $this->initializeTenantWithDirectoryData('service');
        $intervention = $this->createIntervention($site, $operator);
        $service = app(InterventionService::class);

        $started = $service->start($intervention, $user);
        $this->assertSame(InterventionStatus::InProgress, $started->status);
        $this->assertTrue($started->actual_start->equalTo(now()));
        $this->assertSame($user->id, $started->updated_by);

        Carbon::setTestNow('2026-07-11 11:15:00');
        $completed = $service->complete($started, 'Eseguito regolarmente', $user);
        $this->assertSame(InterventionStatus::Completed, $completed->status);
        $this->assertTrue($completed->actual_end->equalTo(now()));
        $this->assertSame(75, $completed->actual_duration_minutes);
    }

    public function test_invalid_transitions_are_rejected(): void
    {
        [$site] = $this->initializeTenantWithDirectoryData('invalid-transition');
        $intervention = $this->createIntervention($site, null, ['status' => InterventionStatus::Completed]);

        $this->expectException(InvalidInterventionTransition::class);
        app(InterventionService::class)->start($intervention);
    }

    public function test_cancellation_requires_a_reason(): void
    {
        [$site] = $this->initializeTenantWithDirectoryData('cancel');
        $intervention = $this->createIntervention($site);

        $this->expectException(InvalidInterventionTransition::class);
        app(InterventionService::class)->cancel($intervention, '   ');
    }

    public function test_demo_seed_is_idempotent_and_includes_interventions(): void
    {
        $this->initializeTenant('seed');

        app(DemoTenantDataSeeder::class)->run();
        app(DemoTenantDataSeeder::class)->run();

        $this->assertSame(5, Intervention::count());
        $team = Intervention::query()->where('title', 'Pulizia straordinaria condominio')->firstOrFail();
        $this->assertSame(2, $team->teamSize());
        $this->assertSame('Mario Rossi', $team->teamLeader()?->name);
        $this->assertSame(1, Intervention::query()->status(InterventionStatus::Completed)->count());
        $this->assertSame(1, Intervention::query()->status(InterventionStatus::InProgress)->count());
    }

    public function test_resource_calendar_and_dashboard_are_tenant_only_and_accessible(): void
    {
        [, , $admin, $tenant] = $this->initializeTenantWithDirectoryData('filament');

        $this->assertContains(InterventionResource::class, Filament::getPanel('tenant')->getResources());
        $this->assertNotContains(InterventionResource::class, Filament::getPanel('admin')->getResources());
        $this->assertContains(CalendarioInterventi::class, Filament::getPanel('tenant')->getPages());
        $this->assertContains(InterventionStatsWidget::class, Filament::getPanel('tenant')->getWidgets());

        app(TenantManager::class)->forget();
        $this->actingAs($admin, 'tenant_web');
        $this->get("/t/{$tenant->slug}/admin/interventions")->assertOk();
        app(TenantManager::class)->initialize($tenant);
        $intervention = $this->createIntervention(Site::query()->firstOrFail(), Operator::query()->firstOrFail());
        app(TenantManager::class)->forget();
        $this->get("/t/{$tenant->slug}/admin/interventions/{$intervention->public_id}/edit")->assertOk()->assertSee('Consuntivo')->assertSee('Durata cronologica')->assertSee('Ore uomo')->assertSee('Operatori previsti')->assertSee('Presenze aperte');
        $this->get("/t/{$tenant->slug}/admin/calendario")->assertOk();
        $this->get("/t/{$tenant->slug}/admin")->assertOk();
    }

    public function test_interventions_are_isolated_between_tenants(): void
    {
        [$site] = $this->initializeTenantWithDirectoryData('isolation-a');
        $this->createIntervention($site, null, ['title' => 'Solo tenant A']);
        app(TenantManager::class)->forget();

        $this->initializeTenant('isolation-b');
        $this->assertFalse(Intervention::query()->where('title', 'Solo tenant A')->exists());
    }

    public function test_overdue_scope_identifies_only_late_scheduled_interventions(): void
    {
        [$site] = $this->initializeTenantWithDirectoryData('overdue');
        $this->createIntervention($site, null, ['title' => 'In ritardo', 'scheduled_start' => now()->subHours(2), 'scheduled_end' => now()->subHour()]);
        $this->createIntervention($site, null, ['title' => 'Futuro', 'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2)]);
        $this->createIntervention($site, null, ['title' => 'Completato', 'scheduled_start' => now()->subHours(2), 'scheduled_end' => now()->subHour(), 'status' => InterventionStatus::Completed]);

        $this->assertSame(['In ritardo'], Intervention::query()->overdue()->pluck('title')->all());
    }

    public function test_calendar_and_widget_queries_fail_without_a_tenant_context(): void
    {
        $this->expectException(LogicException::class);
        Intervention::query()->count();
    }

    private function initializeTenant(string $slug): Tenant
    {
        $database = tempnam(sys_get_temp_dir(), "intervention-{$slug}-");
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => "Tenant {$slug}", 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);

        return $tenant;
    }

    /** @return array{Site, Operator, TenantUser, Tenant} */
    private function initializeTenantWithDirectoryData(string $slug): array
    {
        $tenant = $this->initializeTenant($slug);
        $client = Client::create(['company_name' => 'Cliente Test']);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Cantiere Test', 'address' => 'Via Test 1']);
        $operator = Operator::create(['name' => 'Operatore Test']);
        $user = TenantUser::create(['name' => 'Admin', 'email' => "admin-{$slug}@example.test", 'password' => 'password', 'is_admin' => true, 'active' => true]);

        return [$site, $operator, $user, $tenant];
    }

    /** @param array<string, mixed> $attributes */
    private function createIntervention(Site $site, ?Operator $operator = null, array $attributes = []): Intervention
    {
        return Intervention::create(array_merge([
            'site_id' => $site->id,
            'operator_id' => $operator?->id,
            'title' => 'Intervento Test',
            'scheduled_start' => now()->addHour(),
            'scheduled_end' => now()->addHours(2),
            'status' => InterventionStatus::Scheduled,
        ], $attributes));
    }
}
