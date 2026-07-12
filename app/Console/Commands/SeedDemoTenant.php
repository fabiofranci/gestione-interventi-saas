<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Models\Tenant;
use App\Services\TenantManager;
use Database\Seeders\DemoTenantDataSeeder;
use Illuminate\Console\Command;
use Throwable;

class SeedDemoTenant extends Command
{
    protected $signature = 'tenant:seed-demo {tenant : Slug del tenant}';

    protected $description = 'Inserisce o aggiorna i dati dimostrativi nel database tenant';

    public function handle(TenantManager $tenantManager): int
    {
        $slug = (string) $this->argument('tenant');
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null) {
            $this->error("Tenant [{$slug}] non trovato.");

            return self::FAILURE;
        }

        if (! $tenant->isActive()) {
            $this->error("Tenant [{$slug}] non attivo.");

            return self::FAILURE;
        }

        try {
            $tenantManager->initialize($tenant);
            app(DemoTenantDataSeeder::class)->run();

            $this->info("Dati demo aggiornati per [{$slug}].");
            $this->table(['Clienti', 'Cantieri', 'Operatori', 'Interventi'], [[Client::count(), Site::count(), Operator::count(), Intervention::count()]]);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error("Impossibile popolare [{$slug}]: {$exception->getMessage()}");

            return self::FAILURE;
        } finally {
            $tenantManager->forget();
        }
    }
}
