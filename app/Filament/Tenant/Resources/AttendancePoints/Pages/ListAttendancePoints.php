<?php

namespace App\Filament\Tenant\Resources\AttendancePoints\Pages;

use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAttendancePoints extends ListRecords
{
    protected static string $resource = AttendancePointResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
