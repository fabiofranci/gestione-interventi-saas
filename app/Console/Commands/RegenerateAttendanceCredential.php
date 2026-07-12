<?php

namespace App\Console\Commands;

use App\Models\AttendancePoint;
use App\Models\Tenant;
use App\Services\AttendancePointTokenService;
use App\Services\TenantManager;
use Illuminate\Console\Command;
use Throwable;

class RegenerateAttendanceCredential extends Command
{
    protected $signature = 'tenant:regenerate-attendance-credential {tenant} {point} {type : nfc oppure qr}';

    protected $description = 'Rigenera una singola credenziale NFC o QR';

    public function handle(TenantManager $manager, AttendancePointTokenService $tokens): int
    {
        $type = strtolower((string) $this->argument('type'));
        if (! in_array($type, ['nfc', 'qr'], true)) {
            $this->error('Il tipo deve essere nfc oppure qr.');

            return self::FAILURE;
        }
        $tenant = Tenant::query()->where('slug', $this->argument('tenant'))->where('status', 'active')->first();
        if (! $tenant) {
            $this->error('Tenant attivo non trovato.');

            return self::FAILURE;
        }
        try {
            $manager->initialize($tenant);
            $point = AttendancePoint::query()->findOrFail($this->argument('point'));
            if (! $this->confirm("Rigenerare la credenziale {$type} di {$point->name}? Il token attuale sarà invalidato.")) {
                return self::SUCCESS;
            }
            $payload = $type === 'nfc' ? $tokens->regenerateNfcPayload($point) : $tokens->regenerateQrPayload($point);
            $code = $tokens->parsePayload($payload)['code'];
            $url = url("/t/{$tenant->slug}/timbra/{$type}/{$code}");
            $this->warn('Nuova credenziale visibile una sola volta.');
            $this->table(['Tipo', 'Payload', 'Lunghezza', 'URL legacy'], [[strtoupper($type), $payload, strlen($payload), $url]]);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $manager->forget();
        }
    }
}
