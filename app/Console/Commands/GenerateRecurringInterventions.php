<?php

namespace App\Console\Commands;

use App\Models\RecurringInterventionSeries;
use App\Models\Tenant;
use App\Services\RecurringInterventionGeneratorService;
use App\Services\TenantManager;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class GenerateRecurringInterventions extends Command
{
    protected $signature = 'tenant:generate-recurring-interventions
        {tenant? : Slug del tenant; omettere per tutti i tenant attivi}
        {--until= : Data massima inclusa in formato YYYY-MM-DD}
        {--dry-run : Calcola senza creare interventi né aggiornare la serie}';

    protected $description = 'Genera le occorrenze future delle serie ricorrenti tenant';

    public function handle(TenantManager $tenants, RecurringInterventionGeneratorService $generator): int
    {
        $slug = $this->argument('tenant');
        $until = $this->until();
        if ($this->option('until') && ! $until) {
            return self::FAILURE;
        }

        $query = Tenant::query()->where('status', 'active')->when($slug, fn ($query) => $query->where('slug', $slug));
        $items = $query->orderBy('id')->get();
        if ($items->isEmpty()) {
            $this->error($slug ? "Tenant attivo [{$slug}] non trovato." : 'Nessun tenant attivo trovato.');

            return self::FAILURE;
        }

        $totals = ['created' => 0, 'skipped' => 0, 'ignored' => 0, 'errors' => 0];
        foreach ($items as $tenant) {
            try {
                $tenants->initialize($tenant);
                $this->info("Tenant: {$tenant->name} ({$tenant->slug})");
                $series = RecurringInterventionSeries::query()->active()->orderBy('id')->get();
                foreach ($series as $item) {
                    $result = $generator->generate($item, $until, (bool) $this->option('dry-run'));
                    foreach (array_keys($totals) as $key) {
                        $totals[$key] += $key === 'errors' ? count($result['errors']) : $result[$key];
                    }
                    $this->line(sprintf(
                        '%s: %s %d, esistenti %d, ignorati %d, errori %d',
                        $item->title,
                        $this->option('dry-run') ? 'da creare' : 'creati',
                        $result['created'],
                        $result['skipped'],
                        $result['ignored'],
                        count($result['errors']),
                    ));
                }
            } catch (Throwable $exception) {
                $totals['errors']++;
                $this->error("Generazione non riuscita per il tenant {$tenant->slug}: {$exception->getMessage()}");
            } finally {
                $tenants->forget();
            }
        }

        $this->table(['Modalità', 'Creati/da creare', 'Già esistenti', 'Ignorati', 'Errori'], [[
            $this->option('dry-run') ? 'Simulazione' : 'Generazione',
            $totals['created'],
            $totals['skipped'],
            $totals['ignored'],
            $totals['errors'],
        ]]);

        return $totals['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function until(): ?CarbonImmutable
    {
        $value = $this->option('until');
        if (! $value) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $value);
            if (! $date || $date->format('Y-m-d') !== $value) {
                throw new \RuntimeException;
            }

            return $date;
        } catch (Throwable) {
            $this->error('L’opzione --until deve usare il formato YYYY-MM-DD.');

            return null;
        }
    }
}
