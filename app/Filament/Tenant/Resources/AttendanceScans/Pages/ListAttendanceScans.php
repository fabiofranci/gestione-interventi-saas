<?php

namespace App\Filament\Tenant\Resources\AttendanceScans\Pages;

use App\Filament\Tenant\Resources\AttendanceScans\AttendanceScanResource;
use Filament\Resources\Pages\ListRecords;

class ListAttendanceScans extends ListRecords
{
    protected static string $resource = AttendanceScanResource::class;
}
