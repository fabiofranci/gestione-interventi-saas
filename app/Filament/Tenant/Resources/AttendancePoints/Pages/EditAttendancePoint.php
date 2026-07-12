<?php

namespace App\Filament\Tenant\Resources\AttendancePoints\Pages;

use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use Filament\Resources\Pages\EditRecord;

class EditAttendancePoint extends EditRecord
{
    protected static string $resource = AttendancePointResource::class;
}
