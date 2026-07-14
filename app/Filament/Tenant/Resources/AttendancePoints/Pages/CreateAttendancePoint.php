<?php

namespace App\Filament\Tenant\Resources\AttendancePoints\Pages;

use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use App\Services\AttendancePointTokenService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateAttendancePoint extends CreateRecord
{
    protected static string $resource = AttendancePointResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $legacy = app(AttendancePointTokenService::class)->generateToken();
        $data['public_token_hash'] = app(AttendancePointTokenService::class)->hashToken($legacy);
        $data['token_prefix'] = substr($legacy, 0, 8);

        return $data;
    }

    protected function afterCreate(): void
    {
        $credentials = app(AttendancePointTokenService::class)->createCredentialsForPoint($this->record);
        $nfcPayload = $credentials['nfc_payload'];
        $qrPayload = $credentials['qr_payload'];
        Notification::make()->title('Credenziali generate e salvate in forma cifrata')->body('NFC ('.strlen($nfcPayload)." byte): {$nfcPayload}\nQR (".strlen($qrPayload)." byte): {$qrPayload}")->persistent()->success()->send();
    }
}
