<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\InterventionTeamService;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterventionCalendarTest extends TestCase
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

    public function test_calendar_page_is_tenant_admin_only_and_uses_the_new_slug(): void
    {
        $data = $this->data('calendar-page');
        app(TenantManager::class)->forget();

        $this->get("/t/{$data['tenant']->slug}/admin/calendario")->assertRedirect("/t/{$data['tenant']->slug}/admin/login");
        $this->actingAs($data['admin'], 'tenant_web')->get("/t/{$data['tenant']->slug}/admin/calendario")
            ->assertOk()
            ->assertSee('Calendario interventi')
            ->assertSee('data-intervention-calendar', false);
        $this->get("/t/{$data['tenant']->slug}/admin/calendario-interventi")->assertNotFound();

        app(TenantManager::class)->initialize($data['tenant']);
        $nonAdmin = TenantUser::create(['name' => 'Operatore', 'email' => 'non-admin@test.local', 'password' => 'password', 'is_admin' => false, 'active' => true]);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($nonAdmin, 'tenant_web')->getJson("/t/{$data['tenant']->slug}/admin/calendar/interventions?start=2026-07-01&end=2026-08-01")->assertForbidden();
    }

    public function test_feed_filters_the_interval_operator_team_site_client_and_status_without_exposing_numeric_event_ids(): void
    {
        $data = $this->data('calendar-feed');
        $member = Operator::create(['name' => 'Membro', 'active' => true]);
        app(InterventionTeamService::class)->syncTeam($data['intervention'], $data['leader'], [$member->id]);
        $outside = Intervention::create(['site_id' => $data['site']->id, 'title' => 'Fuori intervallo', 'scheduled_start' => '2026-09-01 09:00:00', 'scheduled_end' => '2026-09-01 10:00:00', 'status' => 'scheduled']);
        app(TenantManager::class)->forget();

        $url = "/t/{$data['tenant']->slug}/admin/calendar/interventions?start=2026-07-01T00:00:00Z&end=2026-08-01T00:00:00Z";
        $response = $this->actingAs($data['admin'], 'tenant_web')->getJson($url)->assertOk()->assertJsonCount(1);
        $response->assertJsonPath('0.id', $data['intervention']->public_id)
            ->assertJsonPath('0.extendedProps.team_size', 2)
            ->assertJsonPath('0.extendedProps.client_name', $data['client']->company_name);
        $this->assertStringContainsString($data['intervention']->public_id, $response->json('0.url'));
        $this->assertStringNotContainsString('/'.$data['intervention']->id.'/edit', $response->json('0.url'));
        $this->assertDoesNotMatchRegularExpression('/^\d+$/', $response->json('0.id'));
        $this->get($response->json('0.url'))->assertOk();

        $this->getJson($url.'&operator_id='.$data['leader']->id)->assertOk()->assertJsonCount(1);
        $this->getJson($url.'&operator_id='.$member->id)->assertOk()->assertJsonCount(1);
        $this->getJson($url.'&operator_id=999999')->assertOk()->assertJsonCount(0);
        $this->getJson($url.'&site_id='.$data['site']->id)->assertOk()->assertJsonCount(1);
        $this->getJson($url.'&client_id='.$data['client']->id)->assertOk()->assertJsonCount(1);
        $this->getJson($url.'&status=scheduled')->assertOk()->assertJsonCount(1);
        $this->getJson($url.'&status=completed')->assertOk()->assertJsonCount(0);
        $this->getJson("/t/{$data['tenant']->slug}/admin/calendar/interventions?start=2025-01-01&end=2026-08-01")->assertUnprocessable();
        $this->assertNotNull($outside);
    }

    public function test_schedule_update_validates_status_dates_overlap_and_tenant_isolation(): void
    {
        $data = $this->data('calendar-update');
        app(InterventionTeamService::class)->syncTeam($data['intervention'], $data['leader'], []);
        $overlap = Intervention::create(['site_id' => $data['site']->id, 'operator_id' => $data['leader']->id, 'title' => 'Conflitto', 'scheduled_start' => '2026-07-20 11:00:00', 'scheduled_end' => '2026-07-20 13:00:00', 'status' => 'scheduled']);
        app(InterventionTeamService::class)->syncTeam($overlap, $data['leader'], []);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $url = "/t/{$data['tenant']->slug}/admin/calendar/interventions/{$data['intervention']->public_id}/schedule";

        $this->actingAs($data['admin'], 'tenant_web');
        $this->assertAuthenticatedAs($data['admin'], 'tenant_web');
        $this->patchJson($url, ['starts_at' => '2026-07-20T14:00:00Z', 'ends_at' => '2026-07-20T13:00:00Z'])->assertUnprocessable();
        $this->patchJson($url, ['starts_at' => '2026-07-20T11:30:00Z', 'ends_at' => '2026-07-20T12:30:00Z'])->assertStatus(409)->assertJsonPath('code', 'overlap_confirmation_required');
        $this->patchJson($url, ['starts_at' => '2026-07-20T11:30:00Z', 'ends_at' => '2026-07-20T12:30:00Z', 'confirm_overlap' => true])->assertOk()->assertJsonPath('overlap_warning', true);
        $this->patchJson($url, ['starts_at' => '2026-07-21T09:00:00Z', 'ends_at' => '2026-07-21T11:30:00Z'])->assertOk()->assertJsonPath('overlap_warning', false);

        app(TenantManager::class)->initialize($data['tenant']);
        $data['intervention']->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => 'Test']);
        app(TenantManager::class)->forget();
        $this->patchJson($url, ['starts_at' => '2026-07-22T09:00:00Z', 'ends_at' => '2026-07-22T11:00:00Z'])->assertUnprocessable();

        app(TenantManager::class)->initialize($data['tenant']);
        $completed = Intervention::create(['site_id' => $data['site']->id, 'title' => 'Completato', 'scheduled_start' => '2026-07-20 08:00:00', 'scheduled_end' => '2026-07-20 09:00:00', 'status' => 'completed']);
        app(TenantManager::class)->forget();
        $this->patchJson("/t/{$data['tenant']->slug}/admin/calendar/interventions/{$completed->public_id}/schedule", ['starts_at' => '2026-07-22T09:00:00Z', 'ends_at' => '2026-07-22T11:00:00Z'])->assertUnprocessable();

        $other = $this->data('calendar-other');
        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $this->actingAs($other['admin'], 'tenant_web')->patchJson("/t/{$other['tenant']->slug}/admin/calendar/interventions/{$data['intervention']->public_id}/schedule", ['starts_at' => '2026-07-22T09:00:00Z', 'ends_at' => '2026-07-22T11:00:00Z'])->assertNotFound();
    }

    public function test_calendar_create_query_prefills_only_valid_dates(): void
    {
        $data = $this->data('calendar-create');
        app(TenantManager::class)->forget();

        $this->actingAs($data['admin'], 'tenant_web')
            ->get("/t/{$data['tenant']->slug}/admin/interventions/create?calendar_start=2026-07-25T09%3A30%3A00Z&calendar_end=2026-07-25T11%3A00%3A00Z")
            ->assertOk()
            ->assertSee('2026-07-25 09:30')
            ->assertSee('2026-07-25 11:00');
    }

    private function data(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'calendar-');
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::create(['company_name' => 'Cliente '.$slug, 'active' => true]);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Cantiere '.$slug, 'address' => 'Via Test', 'active' => true]);
        $admin = TenantUser::create(['name' => 'Admin', 'email' => "admin-{$slug}@test.local", 'password' => 'password', 'is_admin' => true, 'active' => true]);
        $leader = Operator::create(['name' => 'Caposquadra', 'active' => true]);
        $intervention = Intervention::create(['site_id' => $site->id, 'operator_id' => $leader->id, 'title' => 'Intervento '.$slug, 'scheduled_start' => '2026-07-20 09:00:00', 'scheduled_end' => '2026-07-20 10:00:00', 'status' => 'scheduled']);

        return compact('tenant', 'client', 'site', 'admin', 'leader', 'intervention');
    }
}
