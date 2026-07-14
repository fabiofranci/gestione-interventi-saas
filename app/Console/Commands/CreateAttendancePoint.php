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

    protected $description = 'Crea un punto di timbratura con credenziali cifrate ristampabili';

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
            ['point' => $point, 'nfc_token' => $nfc, 'qr_token' => $qr] = $tokens->createForSite($site, ['name' => $this->option('name') ?: $site->name]);
            $nfcPayload = 'GI1:N:'.$nfc;
            $qrPayload = 'GI1:Q:'.$qr;
            $nfcUrl = url("/t/{$tenant->slug}/timbra/nfc/{$nfc}");
            $qrUrl = url("/t/{$tenant->slug}/timbra/qr/{$qr}");
            $label = url("/t/{$tenant->slug}/admin/attendance-points/{$point->id}/label");
            $this->info('Le credenziali sono salvate cifrate e restano ristampabili dagli amministratori tenant autorizzati.');
            $this->table(['Punto', 'Payload NFC', 'Byte', 'Payload QR', 'Byte', 'URL legacy NFC', 'URL legacy QR', 'Targhetta admin'], [[$point->name, $nfcPayload, strlen($nfcPayload), $qrPayload, strlen($qrPayload), $nfcUrl, $qrUrl, $label]]);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $manager->forget();
        }
    }
}
