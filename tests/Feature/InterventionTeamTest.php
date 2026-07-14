<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\AttendancePointTokenService;
use App\Services\AttendanceService;
use App\Services\InterventionTeamService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tests\TestCase;

class InterventionTeamTest extends TestCase
{
    use RefreshDatabase;

    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Carbon::setTestNow('2026-07-12 10:00:00');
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

    public function test_team_service_keeps_one_leader_roles_and_operator_id_consistent(): void
    {
        $data = $this->data('team-service');
        $service = app(InterventionTeamService::class);
        $service->syncTeam($data['intervention'], $data['leader'], [$data['member']->id => ['role' => 'member'], $data['support']->id => ['role' => 'support']]);
        $intervention = $data['intervention']->refresh()->load('teamOperators');

        $this->assertSame($data['leader']->id, $intervention->operator_id);
        $this->assertSame(3, $intervention->teamSize());
        $this->assertSame(1, $intervention->teamOperators->where('pivot.is_leader', true)->count());
        $this->assertTrue($intervention->isAssignedTo($data['member']));
        $this->assertTrue($intervention->isAssignedTo($data['support']));
        $this->assertFalse($intervention->isAssignedTo(Operator::create(['name' => 'Estraneo', 'active' => true])));
        $this->assertSame(1, Intervention::query()->assignedTo($data['member'])->count());
        $service->assignLeader($intervention, $data['member']);
        $intervention->refresh()->load('teamOperators');
        $this->assertSame($data['member']->id, $intervention->operator_id);
        $this->assertSame(1, $intervention->teamOperators->where('pivot.is_leader', true)->count());
        $this->assertSame('member', $intervention->teamOperators->firstWhere('id', $data['leader']->id)->pivot->role);
        $overlap = Intervention::create(['site_id' => $data['site']->id, 'operator_id' => null, 'title' => 'Sovrapposto', 'scheduled_start' => now(), 'scheduled_end' => now()->addHour(), 'status' => 'scheduled']);
        $service->syncTeam($overlap, null, [$data['member']->id => ['role' => 'member']]);
        $this->assertNotEmpty($service->validateOverlaps($data['intervention'], [$data['member']->id]));
        $migration = file_get_contents(database_path('migrations/tenant/2026_07_12_000014_create_intervention_operator_table.php'));
        $this->assertStringContainsString('updateOrInsert', $migration);

        $this->expectException(QueryException::class);
        $intervention->teamOperators()->attach($data['member']->id, ['role' => 'member']);
    }

    public function test_team_members_see_online_and_offline_data_without_duplicates(): void
    {
        $data = $this->data('team-dataset');
        app(InterventionTeamService::class)->syncTeam($data['intervention'], $data['leader'], [$data['member']->id => ['role' => 'member']]);
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $this->actingAs($data['member_user'], 'tenant_web')->get("/t/{$data['tenant']->slug}/operatore")->assertOk()->assertSee($data['intervention']->title)->assertSee('member');
        $offline = $this->postJson("/t/{$data['tenant']->slug}/operatore/offline-data/sync", ['device_token' => str_repeat('m', 64)])->assertOk();
        $offline->assertJsonCount(1, 'interventions')->assertJsonPath('interventions.0.current_operator_role', 'member')->assertJsonPath('interventions.0.team_size', 2)->assertJsonPath('interventions.0.leader_name', $data['leader']->name)->assertJsonCount(2, 'interventions.0.team_members');
    }

    public function test_team_intervention_completes_only_after_every_assigned_operator_has_ended(): void
    {
        $data = $this->data('team-attendance');
        app(InterventionTeamService::class)->syncTeam($data['intervention'], $data['leader'], [$data['member']->id => ['role' => 'member']]);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $data['leader_user']);
        app(AttendanceService::class)->start($data['intervention'], $data['leader'], 'nfc', $data['point'], 43.843, 10.5079, 10, null, $request);
        $request->setUserResolver(fn () => $data['member_user']);
        app(AttendanceService::class)->start($data['intervention']->refresh(), $data['member'], 'nfc', $data['point'], 43.843, 10.5079, 10, null, $request);
        $request->setUserResolver(fn () => $data['leader_user']);
        app(AttendanceService::class)->end($data['intervention']->refresh(), $data['leader'], 'nfc', $data['point'], 43.843, 10.5079, 10, null, $request);

        $this->assertSame('in_progress', $data['intervention']->refresh()->status->value);
        $this->assertSame(['start', 'end'], AttendanceRecord::query()->where('operator_id', $data['leader']->id)->orderBy('recorded_at')->orderBy('id')->pluck('type')->all());
        $this->assertSame(['start'], AttendanceRecord::query()->where('operator_id', $data['member']->id)->pluck('type')->all());

        app(TenantManager::class)->forget();
        auth()->forgetGuards();
        $offline = $this->actingAs($data['member_user'], 'tenant_web')->postJson("/t/{$data['tenant']->slug}/operatore/offline-data/sync", ['device_token' => str_repeat('o', 64)])->assertOk()->json();
        $event = ['client_event_uuid' => (string) Str::uuid(), 'intervention_public_id' => $data['intervention']->public_id, 'site_public_id' => $data['site']->public_id, 'attendance_point_public_id' => $data['point']->public_id, 'credential_type' => 'nfc', 'credential_hash' => $data['point']->nfc_token_hash, 'type' => 'end', 'client_recorded_at' => '2026-07-12T10:01:00+00:00', 'client_timezone' => 'UTC', 'client_utc_offset_minutes' => 0, 'latitude' => 43.843, 'longitude' => 10.5079, 'accuracy' => 10, 'local_sequence' => 1, 'last_server_time' => '2026-07-12T10:00:00+00:00', 'last_sync_at' => '2026-07-12T10:00:00+00:00'];
        $this->postJson("/t/{$data['tenant']->slug}/operatore/offline-attendance/sync", ['offline_authorization' => $offline['authorization']['token'], 'device_public_id' => $offline['profile']['device_public_id'], 'events' => [$event]])->assertOk()->assertJsonPath('results.0.status', 'synced');
        app(TenantManager::class)->initialize($data['tenant']);
        $this->assertSame('completed', $data['intervention']->refresh()->status->value);
        $this->assertNotNull($data['intervention']->actual_end);
        $this->assertSame(60, $data['intervention']->total_work_seconds);
        $this->assertSame(60, $data['intervention']->total_operator_seconds);
        $this->assertSame(2, $data['intervention']->operators_started_count);
        $this->assertSame(2, $data['intervention']->operators_completed_count);
        $this->assertSame(0, $data['intervention']->open_attendances_count);
    }

    public function test_assigned_operator_who_never_started_does_not_block_completion(): void
    {
        $data = $this->data('team-never-started');
        app(InterventionTeamService::class)->syncTeam($data['intervention'], $data['leader'], [$data['member']->id => ['role' => 'member']]);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $data['leader_user']);
        Carbon::setTestNow('2026-07-12 08:00:00');
        app(AttendanceService::class)->start($data['intervention'], $data['leader'], 'qr', $data['point'], 43.843, 10.5079, 10, null, $request);
        Carbon::setTestNow('2026-07-12 10:00:00');
        $end = app(AttendanceService::class)->end($data['intervention']->refresh(), $data['leader'], 'qr', $data['point'], 43.843, 10.5079, 10, null, $request);

        $intervention = $data['intervention']->refresh();
        $this->assertSame('completed', $intervention->status->value);
        $this->assertSame(7200, $end->duration_seconds);
        $this->assertSame(1, $intervention->operators_started_count);
        $this->assertSame(1, $intervention->operators_completed_count);
        $this->assertSame(2, $intervention->teamSize());
    }

    public function test_overlapping_attendances_distinguish_chronological_duration_and_operator_hours(): void
    {
        $data = $this->data('team-overlapping-actuals');
        app(InterventionTeamService::class)->syncTeam($data['intervention'], $data['leader'], [$data['member']->id => ['role' => 'member']]);
        $request = Request::create('/');

        Carbon::setTestNow('2026-07-12 08:00:00');
        $request->setUserResolver(fn () => $data['leader_user']);
        app(AttendanceService::class)->start($data['intervention'], $data['leader'], 'nfc', $data['point'], 43.843, 10.5079, 10, null, $request);

        Carbon::setTestNow('2026-07-12 08:30:00');
        $request->setUserResolver(fn () => $data['member_user']);
        app(AttendanceService::class)->start($data['intervention']->refresh(), $data['member'], 'qr', $data['point'], 43.843, 10.5079, 10, null, $request);

        Carbon::setTestNow('2026-07-12 10:00:00');
        $request->setUserResolver(fn () => $data['leader_user']);
        $leaderEnd = app(AttendanceService::class)->end($data['intervention']->refresh(), $data['leader'], 'nfc', $data['point'], 43.843, 10.5079, 10, null, $request);
        $this->assertSame('in_progress', $data['intervention']->refresh()->status->value);
        $this->assertSame(1, $data['intervention']->open_attendances_count);
        $this->assertSame('2026-07-12 10:00:00', $data['intervention']->last_ended_at->format('Y-m-d H:i:s'));
        $this->assertNull($data['intervention']->actual_end);

        $request->setUserResolver(fn () => $data['member_user']);
        $memberEnd = app(AttendanceService::class)->end($data['intervention']->refresh(), $data['member'], 'qr', $data['point'], 43.843, 10.5079, 10, null, $request);
        $intervention = $data['intervention']->refresh();

        $this->assertSame(7200, $leaderEnd->duration_seconds);
        $this->assertSame(5400, $memberEnd->duration_seconds);
        $this->assertSame(7200, $intervention->total_work_seconds);
        $this->assertSame(12600, $intervention->total_operator_seconds);
        $this->assertSame('completed', $intervention->status->value);
        $this->assertSame(0, $intervention->open_attendances_count);
    }

    private function data(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'team-');
        $this->databases[] = $database;
        $tenant = Tenant::create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::create(['company_name' => 'Cliente']);
        $site = Site::create(['client_id' => $client->id, 'name' => 'Sede', 'address' => 'Via Test', 'latitude' => 43.843, 'longitude' => 10.5079, 'allowed_radius_meters' => 150, 'active' => true]);
        $leaderUser = TenantUser::create(['name' => 'Mario', 'email' => "leader-{$slug}@test.local", 'password' => 'password-test', 'active' => true]);
        $memberUser = TenantUser::create(['name' => 'Laura', 'email' => "member-{$slug}@test.local", 'password' => 'password-test', 'active' => true]);
        $leader = Operator::create(['tenant_user_id' => $leaderUser->id, 'name' => 'Mario', 'active' => true]);
        $member = Operator::create(['tenant_user_id' => $memberUser->id, 'name' => 'Laura', 'active' => true]);
        $support = Operator::create(['name' => 'Supporto', 'active' => true]);
        $intervention = Intervention::create(['site_id' => $site->id, 'operator_id' => $leader->id, 'title' => 'Pulizia squadra', 'scheduled_start' => now()->subHour(), 'scheduled_end' => now()->addHours(2), 'status' => 'scheduled']);
        ['point' => $point] = app(AttendancePointTokenService::class)->createForSite($site);

        return compact('tenant', 'site', 'leader', 'member', 'support', 'intervention', 'point') + ['leader_user' => $leaderUser, 'member_user' => $memberUser];
    }
}
