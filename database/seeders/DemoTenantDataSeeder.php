<?php

namespace Database\Seeders;

use App\Enums\InterventionPriority;
use App\Enums\InterventionStatus;
use App\Models\AttendancePoint;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\TenantUser;
use App\Services\AttendancePointTokenService;
use App\Services\InterventionTeamService;
use App\Services\TenantManager;
use Illuminate\Database\Seeder;
use LogicException;

class DemoTenantDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app(TenantManager::class)->hasCurrent()) {
            throw new LogicException('Inizializzare TenantManager prima di eseguire il seeder demo.');
        }

        $viaRoma = Client::query()->updateOrCreate(
            ['company_name' => 'Condominio Via Roma'],
            ['contact_name' => 'Amministratore Condominio', 'email' => 'amministratore@example.test', 'phone' => '0583000001', 'active' => true],
        );

        $romaSite = Site::query()->updateOrCreate(
            ['client_id' => $viaRoma->id, 'name' => 'Condominio Via Roma 25'],
            ['address' => 'Via Roma 25', 'city' => 'Lucca', 'province' => 'LU', 'postal_code' => '55100', 'allowed_radius_meters' => 150, 'require_gps' => true, 'allow_nfc' => true, 'allow_qr' => true, 'active' => true],
        );

        $viaVerdi = Client::query()->updateOrCreate(
            ['company_name' => 'Condominio Via Verdi'],
            ['active' => true],
        );

        $verdiSite = Site::query()->updateOrCreate(
            ['client_id' => $viaVerdi->id, 'name' => 'Condominio Via Verdi 12'],
            ['address' => 'Via Verdi 12', 'city' => 'Lucca', 'province' => 'LU', 'allowed_radius_meters' => 200, 'require_gps' => true, 'allow_nfc' => true, 'allow_qr' => true, 'active' => true],
        );

        foreach (['Mario Rossi', 'Laura Bianchi'] as $name) {
            Operator::query()->updateOrCreate(['name' => $name], ['active' => true]);
        }

        $mario = Operator::query()->where('name', 'Mario Rossi')->firstOrFail();
        $laura = Operator::query()->where('name', 'Laura Bianchi')->firstOrFail();

        $operatorPassword = env('DEMO_TENANT_OPERATOR_PASSWORD');
        if (filled($operatorPassword)) {
            $operatorUser = TenantUser::query()->updateOrCreate(
                ['email' => 'operatore@demo.gestione-interventi.it'],
                ['name' => 'Mario Rossi', 'password' => $operatorPassword, 'is_admin' => false, 'active' => true],
            );
            $mario->update(['tenant_user_id' => $operatorUser->id, 'email' => $operatorUser->email]);
            $lauraUser = TenantUser::query()->updateOrCreate(
                ['email' => 'laura.operatore@demo.gestione-interventi.it'],
                ['name' => 'Laura Bianchi', 'password' => $operatorPassword, 'is_admin' => false, 'active' => true],
            );
            $laura->update(['tenant_user_id' => $lauraUser->id, 'email' => $lauraUser->email]);
        }

        foreach ([$romaSite, $verdiSite] as $site) {
            $point = AttendancePoint::query()->where('site_id', $site->id)->first();
            if (! $point) {
                $point = app(AttendancePointTokenService::class)->createForSite($site, ['name' => 'Ingresso '.$site->name])['point'];
            } else {
                app(AttendancePointTokenService::class)->createCredentialsForPoint($point);
            }
        }

        $interventions = [
            [
                'title' => 'Pulizia scale', 'site_id' => $romaSite->id, 'operator_id' => $mario->id,
                'scheduled_start' => now()->subDay()->setTime(9, 0), 'scheduled_end' => now()->subDay()->setTime(11, 0),
                'actual_start' => now()->subDay()->setTime(9, 5), 'actual_end' => now()->subDay()->setTime(10, 50),
                'status' => InterventionStatus::Completed, 'priority' => InterventionPriority::Normal,
            ],
            [
                'title' => 'Pulizia ingresso', 'site_id' => $romaSite->id, 'operator_id' => $laura->id,
                'scheduled_start' => today()->setTime(14, 0), 'scheduled_end' => today()->setTime(15, 30),
                'actual_start' => null, 'actual_end' => null,
                'status' => InterventionStatus::Scheduled, 'priority' => InterventionPriority::High,
            ],
            [
                'title' => 'Controllo garage', 'site_id' => $verdiSite->id, 'operator_id' => null,
                'scheduled_start' => now()->subHour(), 'scheduled_end' => now()->addHour(),
                'actual_start' => now()->subMinutes(30), 'actual_end' => null,
                'status' => InterventionStatus::InProgress, 'priority' => InterventionPriority::Urgent,
            ],
            [
                'title' => 'Pulizia scale futura', 'site_id' => $romaSite->id, 'operator_id' => $mario->id,
                'scheduled_start' => now()->addDays(3)->setTime(9, 0), 'scheduled_end' => now()->addDays(3)->setTime(11, 0),
                'actual_start' => null, 'actual_end' => null,
                'status' => InterventionStatus::Scheduled, 'priority' => InterventionPriority::Low,
            ],
        ];

        foreach ($interventions as $intervention) {
            Intervention::query()->updateOrCreate(['title' => $intervention['title']], $intervention);
        }

        $teamIntervention = Intervention::query()->updateOrCreate(
            ['title' => 'Pulizia straordinaria condominio'],
            ['site_id' => $romaSite->id, 'operator_id' => $mario->id, 'scheduled_start' => today()->addDay()->setTime(9, 0), 'scheduled_end' => today()->addDay()->setTime(12, 0), 'status' => InterventionStatus::Scheduled, 'priority' => InterventionPriority::High],
        );
        app(InterventionTeamService::class)->syncTeam($teamIntervention, $mario, [$laura->id => ['role' => 'member']]);

        $completed = Intervention::query()->where('title', 'Pulizia scale')->firstOrFail();
        $romaPoint = AttendancePoint::query()->where('site_id', $romaSite->id)->firstOrFail();
        foreach ([['type' => 'start', 'recorded_at' => $completed->actual_start], ['type' => 'end', 'recorded_at' => $completed->actual_end]] as $attendance) {
            AttendanceRecord::query()->updateOrCreate(
                ['intervention_id' => $completed->id, 'type' => $attendance['type']],
                ['operator_id' => $mario->id, 'site_id' => $romaSite->id, 'attendance_point_id' => $romaPoint->id, 'method' => 'manual', 'recorded_at' => $attendance['recorded_at'], 'status' => 'valid'],
            );
        }
    }
}
