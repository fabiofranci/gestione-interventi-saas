<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class MigrateTenants extends Command
{
    protected $signature = 'tenant:migrate {tenant? : Slug del tenant da migrare}';

    protected $description = 'Esegue esclusivamente le migration tenant';

    public function handle(TenantManager $tenantManager): int
    {
        $slug = $this->argument('tenant');
        $query = Tenant::query()->where('status', 'active');

        if ($slug !== null) {
            $query->where('slug', $slug);
        }

        $tenants = $query->orderBy('id')->get();

        if ($tenants->isEmpty()) {
            $this->error($slug === null
                ? 'Nessun tenant attivo trovato.'
                : "Tenant attivo [{$slug}] non trovato.");

            return self::FAILURE;
        }

        $succeeded = 0;
        $failed = 0;

        foreach ($tenants as $tenant) {
            $this->newLine();
            $this->info("Migrazione tenant: {$tenant->name} ({$tenant->slug})");

            try {
                $tenantManager->initialize($tenant);

                $exitCode = Artisan::call('migrate', [
                    '--database' => 'tenant',
                    '--path' => 'database/migrations/tenant',
                    '--force' => true,
                ]);

                $this->output->write(Artisan::output());
                $exitCode === self::SUCCESS ? $succeeded++ : $failed++;
            } catch (\Throwable $exception) {
                $failed++;
                $this->error($exception->getMessage());
            } finally {
                $tenantManager->forget();
            }
        }

        $this->newLine();
        $this->table(
            ['Tenant totali', 'Completati', 'Falliti'],
            [[$tenants->count(), $succeeded, $failed]],
        );

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
