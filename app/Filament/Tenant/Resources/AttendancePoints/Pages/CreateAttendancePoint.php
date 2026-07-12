<?php

namespace App\Filament\Tenant\Resources\AttendancePoints\Pages;

use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use App\Services\AttendancePointTokenService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateAttendancePoint extends CreateRecord
{
    protected static string $resource = AttendancePointResource::class;

    private ?string $plainToken = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->plainToken = app(AttendancePointTokenService::class)->generateToken();
        $data['public_token_hash'] = app(AttendancePointTokenService::class)->hashToken($this->plainToken);
        $data['token_prefix'] = substr($this->plainToken, 0, 8);

        return $data;
    }

    protected function afterCreate(): void
    {
        Notification::make()->title('Token (visibile una sola volta)')->body((string) $this->plainToken)->persistent()->success()->send();
        $this->plainToken = null;
    }
}
