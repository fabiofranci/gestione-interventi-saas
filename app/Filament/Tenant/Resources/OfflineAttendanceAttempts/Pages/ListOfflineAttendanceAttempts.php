<?php

namespace App\Filament\Tenant\Resources\OfflineAttendanceAttempts\Pages;

use App\Filament\Tenant\Resources\OfflineAttendanceAttempts\OfflineAttendanceAttemptResource;
use Filament\Resources\Pages\ListRecords;

class ListOfflineAttendanceAttempts extends ListRecords
{
    protected static string $resource = OfflineAttendanceAttemptResource::class;
}
