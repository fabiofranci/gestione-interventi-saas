<?php

namespace App\Filament\Tenant\Resources\AttendanceRecords\Pages;

use App\Filament\Tenant\Resources\AttendanceRecords\AttendanceRecordResource;
use Filament\Resources\Pages\ListRecords;

class ListAttendanceRecords extends ListRecords
{
    protected static string $resource = AttendanceRecordResource::class;
}
