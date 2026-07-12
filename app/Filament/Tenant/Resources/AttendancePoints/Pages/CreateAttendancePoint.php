<?php

namespace App\Filament\Tenant\Resources\AttendancePoints\Pages;

use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use App\Services\AttendancePointTokenService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateAttendancePoint extends CreateRecord
{
    protected static string $resource = AttendancePointResource::class;

    private array $plainTokens = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $legacy = app(AttendancePointTokenService::class)->generateToken();
        $this->plainTokens = ['nfc' => app(AttendancePointTokenService::class)->generateNfcToken(), 'qr' => app(AttendancePointTokenService::class)->generateQrToken()];
        $data['public_token_hash'] = app(AttendancePointTokenService::class)->hashToken($legacy);
        $data['token_prefix'] = substr($legacy, 0, 8);
        foreach ($this->plainTokens as $type => $token) {
            $data[$type.'_token_hash'] = app(AttendancePointTokenService::class)->hashToken($token);
            $data[$type.'_token_prefix'] = substr($token, 0, 8);
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        session()->put("attendance_plain_qr.{$this->record->id}", $this->plainTokens['qr']);
        $nfcUrl = secure_url(route('attendance.credential.show', ['type' => 'nfc', 'token' => $this->plainTokens['nfc']], false));
        $qrUrl = secure_url(route('attendance.credential.show', ['type' => 'qr', 'token' => $this->plainTokens['qr']], false));
        Notification::make()->title('Credenziali visibili una sola volta')->body("NFC: {$nfcUrl}\nQR: {$qrUrl}")->persistent()->success()->send();
        $this->plainTokens = [];
    }
}
