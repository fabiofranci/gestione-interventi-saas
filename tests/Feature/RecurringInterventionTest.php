<?php

namespace Tests\Feature;

use App\Filament\Tenant\Resources\Interventions\Pages\EditIntervention;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\RecurringInterventionSeries;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\RecurringInterventionGeneratorService;
use App\Services\RecurringInterventionOccurrenceService;
use App\Services\RecurringInterventionTeamService;
use App\Services\TenantManager;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RecurringInterventionTest extends TestCase
{
    use RefreshDatabase;

    private array $databases = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.tenant' => ['driver' => 'sqlite', 'database' => null, 'prefix' => '', 'foreign_key_constraints' => true]]);
        Carbon::setTestNow('2026-07-13 08:00:00');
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

    public function test_weekly_multiple_days_interval_reference_end_date_and_horizon_are_calculated(): void
    {
        $data = $this->data('recurrence-dates');
        $generator = app(RecurringInterventionGeneratorService::class);
        $weekly = $this->series($data, ['weekdays' => [1]]);
        $this->assertSame(['2026-07-13', '2026-07-20', '2026-07-27'], array_slice($generator->preview($weekly), 0, 3));

        $weekly->update(['weekdays' => [1, 4]]);
        $this->assertSame(['2026-07-13', '2026-07-16', '2026-07-20', '2026-07-23'], array_slice($generator->preview($weekly->refresh()), 0, 4));

        $weekly->update(['weekdays' => [1], 'interval' => 2]);
        $this->assertSame(['2026-07-20', '2026-08-03', '2026-08-17'], array_slice($generator->preview($weekly->refresh()), 0, 3));

        $weekly->update(['end_date' => '2026-08-03']);
        $this->assertSame(['2026-07-20', '2026-08-03'], $generator->preview($weekly->refresh()));

        $weekly->update(['end_date' => null, 'interval' => 1, 'generation_horizon_days' => 90]);
        $dates = $generator->dates($weekly->refresh());
        $this->assertSame('2026-07-13', $dates[0]->toDateString());
        $this->assertLessThanOrEqual('2026-10-11', end($dates)->toDateString());
    }

    public function test_generation_is_idempotent_links_occurrences_and_copies_team(): void
    {
        $data = $this->data('recurrence-generation');
        $series = $this->series($data, ['end_date' => '2026-07-20']);
        app(RecurringInterventionTeamService::class)->sync($series, $data['leader'], [$data['member']->id => ['role' => 'support']]);
        $generator = app(RecurringInterventionGeneratorService::class);

        $first = $generator->generate($series);
        $second = $generator->generate($series);
        $this->assertSame(2, $first['created']);
        $this->assertSame(0, $second['created']);
        $this->assertSame(2, $second['skipped']);
        $this->assertSame(2, Intervention::count());

        $occurrence = Intervention::query()->with('teamOperators')->firstOrFail();
        $this->assertTrue($occurrence->recurringSeries->is($series));
        $this->assertSame($series->public_id.':'.$occurrence->recurrence_date->toDateString(), $occurrence->recurrence_key);
        $this->assertSame($data['leader']->id, $occurrence->operator_id);
        $this->assertSame(2, $occurrence->teamOperators->count());
        $this->assertSame('support', $occurrence->teamOperators->firstWhere('id', $data['member']->id)->pivot->role);
        $this->assertSame(1, $occurrence->teamOperators->where('pivot.is_leader', true)->count());
        $this->assertDoesNotMatchRegularExpression('/^\d+$/', $occurrence->public_id);

        $this->expectException(QueryException::class);
        Intervention::query()->create(['site_id' => $data['site']->id, 'title' => 'Duplicato', 'scheduled_start' => '2026-07-13 11:00:00', 'scheduled_end' => '2026-07-13 12:00:00', 'recurring_series_id' => $series->id, 'recurrence_date' => '2026-07-13', 'recurrence_key' => 'other-key']);
    }

    public function test_inactive_operators_are_rejected_and_inactive_series_does_not_generate(): void
    {
        $data = $this->data('recurrence-active');
        $series = $this->series($data);
        $data['member']->update(['active' => false]);
        try {
            app(RecurringInterventionTeamService::class)->sync($series, $data['leader'], [$data['member']->id]);
            $this->fail('Operatore inattivo assegnato.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $series->update(['status' => 'inactive']);
        $result = app(RecurringInterventionGeneratorService::class)->generate($series->refresh());
        $this->assertSame(1, $result['ignored']);
        $this->assertSame(0, Intervention::count());
    }

    public function test_editing_one_occurrence_marks_exception_and_future_update_preserves_it(): void
    {
        $data = $this->data('recurrence-exception');
        $series = $this->series($data, ['end_date' => '2026-07-20']);
        app(RecurringInterventionTeamService::class)->sync($series, $data['leader'], [$data['member']->id]);
        app(RecurringInterventionGeneratorService::class)->generate($series);
        $occurrence = Intervention::query()->orderBy('recurrence_date')->firstOrFail();

        URL::defaults(['tenant' => $data['tenant']->slug]);
        Filament::setCurrentPanel(Filament::getPanel('tenant'));
        $this->actingAs($data['admin'], 'tenant_web');
        Livewire::test(EditIntervention::class, ['record' => $occurrence->public_id])
            ->fillForm(['title' => 'Titolo eccezione', 'recurrence_exception_reason' => 'Richiesta cliente'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($occurrence->refresh()->is_recurrence_exception);
        $series->update(['title' => 'Titolo serie aggiornato', 'starts_at_time' => '09:00:00', 'ends_at_time' => '11:00:00']);
        $updated = app(RecurringInterventionOccurrenceService::class)->updateFutureUnmodified($series->refresh());
        $this->assertSame(1, $updated);
        $this->assertSame('Titolo eccezione', $occurrence->refresh()->title);
        $this->assertSame('Titolo serie aggiornato', Intervention::query()->where('is_recurrence_exception', false)->firstOrFail()->title);
    }

    public function test_operator_substitution_changes_only_one_occurrence_and_preserves_series_defaults(): void
    {
        $data = $this->data('recurrence-substitution');
        $replacement = Operator::query()->create(['name' => 'Sostituto', 'active' => true]);
        $series = $this->series($data, ['end_date' => '2026-07-20']);
        app(RecurringInterventionTeamService::class)->sync($series, $data['leader'], [$data['member']->id]);
        app(RecurringInterventionGeneratorService::class)->generate($series);
        $first = Intervention::query()->with('teamOperators')->orderBy('recurrence_date')->firstOrFail();

        app(RecurringInterventionOccurrenceService::class)->substituteOperator($first, $data['leader'], $replacement, 'Ferie', true);
        $this->assertTrue($first->refresh()->is_recurrence_exception);
        $this->assertSame($replacement->id, $first->operator_id);
        $this->assertSame('Ferie', $first->recurrence_exception_reason);
        $next = Intervention::query()->with('teamOperators')->whereKeyNot($first->id)->firstOrFail();
        $this->assertSame($data['leader']->id, $next->operator_id);
        $this->assertTrue($series->refresh()->defaultOperators->contains($data['leader']));
        $this->assertFalse($series->defaultOperators->contains($replacement));
    }

    public function test_future_cancellation_skips_completed_and_exceptions_without_deleting(): void
    {
        $data = $this->data('recurrence-cancel');
        $series = $this->series($data, ['weekdays' => [1, 4], 'end_date' => '2026-07-20']);
        app(RecurringInterventionGeneratorService::class)->generate($series);
        $items = Intervention::query()->orderBy('recurrence_date')->get();
        $items[0]->update(['is_recurrence_exception' => true]);
        $items[1]->update(['status' => 'in_progress']);
        $items[1]->update(['status' => 'completed']);

        $count = app(RecurringInterventionOccurrenceService::class)->cancelFutureUnmodified($series);
        $this->assertSame(1, $count);
        $this->assertSame('scheduled', $items[0]->refresh()->status->value);
        $this->assertSame('completed', $items[1]->refresh()->status->value);
        $this->assertSame('cancelled', $items[2]->refresh()->status->value);
        $this->assertSame(3, Intervention::count());
    }

    public function test_calendar_pwa_and_offline_use_generated_occurrence_metadata_and_team(): void
    {
        $data = $this->data('recurrence-operational');
        $series = $this->series($data, ['end_date' => '2026-07-13']);
        app(RecurringInterventionTeamService::class)->sync($series, $data['leader'], [$data['member']->id]);
        app(RecurringInterventionGeneratorService::class)->generate($series);
        $occurrence = Intervention::query()->firstOrFail();
        app(TenantManager::class)->forget();
        auth()->forgetGuards();

        $calendar = $this->actingAs($data['admin'], 'tenant_web')->getJson("/t/{$data['tenant']->slug}/admin/calendar/interventions?start=2026-07-13&end=2026-07-14")->assertOk();
        $calendar->assertJsonPath('0.extendedProps.is_recurring', true)->assertJsonPath('0.extendedProps.recurring_series_public_id', $series->public_id);

        auth()->forgetGuards();
        $this->actingAs($data['member_user'], 'tenant_web')->get("/t/{$data['tenant']->slug}/operatore")->assertOk()->assertSee($occurrence->title);
        $offline = $this->postJson("/t/{$data['tenant']->slug}/operatore/offline-data/sync", ['device_token' => str_repeat('r', 64)])->assertOk();
        $offline->assertJsonCount(1, 'interventions')->assertJsonPath('interventions.0.public_id', $occurrence->public_id)->assertJsonPath('interventions.0.current_operator_role', 'member');
    }

    public function test_command_supports_dry_run_and_tenant_isolation(): void
    {
        $first = $this->data('recurrence-command-a');
        $this->series($first, ['end_date' => '2026-07-13']);
        app(TenantManager::class)->forget();
        $second = $this->data('recurrence-command-b');
        $this->series($second, ['end_date' => '2026-07-13']);
        app(TenantManager::class)->forget();

        $this->artisan('tenant:generate-recurring-interventions', ['tenant' => $first['tenant']->slug, '--dry-run' => true])->assertSuccessful();
        app(TenantManager::class)->initialize($first['tenant']);
        $this->assertSame(0, Intervention::count());
        app(TenantManager::class)->forget();
        $this->artisan('tenant:generate-recurring-interventions', ['tenant' => $first['tenant']->slug, '--until' => '2026-07-13'])->assertSuccessful();
        app(TenantManager::class)->initialize($first['tenant']);
        $this->assertSame(1, Intervention::count());
        app(TenantManager::class)->forget();
        app(TenantManager::class)->initialize($second['tenant']);
        $this->assertSame(0, Intervention::count());
    }

    public function test_filament_resource_is_tenant_only_and_exposes_preview_fields(): void
    {
        $data = $this->data('recurrence-filament');
        app(TenantManager::class)->forget();

        $this->get("/t/{$data['tenant']->slug}/admin/recurring-intervention-series")->assertRedirect();
        auth()->forgetGuards();
        $this->actingAs($data['admin'], 'tenant_web')
            ->get("/t/{$data['tenant']->slug}/admin/recurring-intervention-series/create")
            ->assertOk()
            ->assertSee('Interventi ricorrenti')
            ->assertSee('Prossime 10 date');
        $this->get('/admin/recurring-intervention-series')->assertNotFound();
    }

    private function data(string $slug): array
    {
        $database = tempnam(sys_get_temp_dir(), 'recurrence-');
        $this->databases[] = $database;
        $tenant = Tenant::query()->create(['name' => $slug, 'slug' => $slug, 'database_name' => $database, 'status' => 'active']);
        $this->artisan('tenant:migrate', ['tenant' => $slug])->assertSuccessful();
        app(TenantManager::class)->initialize($tenant);
        $client = Client::query()->create(['company_name' => 'Cliente', 'active' => true]);
        $site = Site::query()->create(['client_id' => $client->id, 'name' => 'Sede', 'address' => 'Via Test', 'active' => true]);
        $admin = TenantUser::query()->create(['name' => 'Admin', 'email' => "admin-{$slug}@test.local", 'password' => 'password', 'is_admin' => true, 'active' => true]);
        $leaderUser = TenantUser::query()->create(['name' => 'Leader', 'email' => "leader-{$slug}@test.local", 'password' => 'password', 'active' => true]);
        $memberUser = TenantUser::query()->create(['name' => 'Membro', 'email' => "member-{$slug}@test.local", 'password' => 'password', 'active' => true]);
        $leader = Operator::query()->create(['tenant_user_id' => $leaderUser->id, 'name' => 'Leader', 'active' => true]);
        $member = Operator::query()->create(['tenant_user_id' => $memberUser->id, 'name' => 'Membro', 'active' => true]);

        return compact('tenant', 'client', 'site', 'admin', 'leader', 'member') + ['member_user' => $memberUser];
    }

    private function series(array $data, array $attributes = []): RecurringInterventionSeries
    {
        return RecurringInterventionSeries::query()->create(array_merge([
            'client_id' => $data['client']->id,
            'site_id' => $data['site']->id,
            'title' => 'Pulizia ricorrente',
            'start_date' => '2026-07-06',
            'starts_at_time' => '08:00:00',
            'ends_at_time' => '10:00:00',
            'frequency' => 'weekly',
            'interval' => 1,
            'weekdays' => [1],
            'default_leader_operator_id' => $data['leader']->id,
            'status' => 'active',
            'generation_horizon_days' => 90,
        ], $attributes));
    }
}
