<?php

namespace App\Console\Commands;

use App\Models\Site;
use App\Models\Tenant;
use App\Services\AttendancePointTokenService;
use App\Services\TenantManager;
use Illuminate\Console\Command;
use Throwable;

class CreateAttendancePoint extends Command
{
    protected $signature = 'tenant:create-attendance-point {tenant : Slug tenant} {site : ID del cantiere} {--name=}';

    protected $description = 'Crea un punto di timbratura e mostra il token pubblico una sola volta';

    public function handle(TenantManager $manager, AttendancePointTokenService $tokens): int
    {
        $tenant = Tenant::query()->where('slug', $this->argument('tenant'))->where('status', 'active')->first();
        if (! $tenant) {
            $this->error('Tenant attivo non trovato.');

            return self::FAILURE;
        }
        try {
            $manager->initialize($tenant);
            $site = Site::query()->active()->find($this->argument('site'));
            if (! $site) {
                $this->error('Cantiere attivo non trovato.');
                $this->table(['ID', 'Cantiere'], Site::query()->active()->get(['id', 'name'])->map->only(['id', 'name'])->all());

                return self::FAILURE;
            }
            ['point' => $point, 'token' => $token] = $tokens->createForSite($site, ['name' => $this->option('name') ?: $site->name]);
            $base = url("/t/{$tenant->slug}/timbra/{$token}");
            $this->warn('Conserva ora il token: non sarà più recuperabile.');
            $this->table(['Punto', 'Token', 'URL', 'URL NFC', 'URL QR'], [[$point->name, $token, $base, $base.'?method=nfc', $base.'?method=qr']]);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $manager->forget();
        }
    }
}
