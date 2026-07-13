<?php

namespace App\Filament\Tenant\Resources\AttendanceScans;

use App\Filament\Tenant\Resources\AttendanceScans\Pages\ListAttendanceScans;
use App\Models\AttendanceScan;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AttendanceScanResource extends Resource
{
    protected static ?string $model = AttendanceScan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static string|\UnitEnum|null $navigationGroup = 'Timbrature';

    protected static ?string $navigationLabel = 'Scansioni NFC/QR';

    protected static ?string $modelLabel = 'scansione NFC/QR';

    protected static ?string $pluralModelLabel = 'scansioni NFC/QR';

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('scanned_at')->label('Ora')->dateTime('d/m/Y H:i:s')->sortable(), TextColumn::make('credential_type')->label('Tipo')->badge(), TextColumn::make('attendancePoint.name')->label('Punto'), TextColumn::make('site.name')->label('Cantiere'), TextColumn::make('operator.name')->label('Operatore'), IconColumn::make('authenticated')->label('Autenticata')->boolean(), IconColumn::make('resulted_in_attendance')->label('Timbratura')->boolean(), TextColumn::make('status')->badge(), TextColumn::make('distance_from_site')->suffix(' m'), TextColumn::make('accuracy')->suffix(' m'), TextColumn::make('ip_address')->label('IP')])
            ->filters([SelectFilter::make('credential_type')->options(['nfc' => 'NFC', 'qr' => 'QR']), SelectFilter::make('status')->options(['opened' => 'Aperta', 'authenticated' => 'Autenticata', 'attendance_created' => 'Timbratura creata', 'warning' => 'Avviso', 'rejected' => 'Rifiutata']), TernaryFilter::make('authenticated'), TernaryFilter::make('resulted_in_attendance'), SelectFilter::make('site_id')->relationship('site', 'name'), SelectFilter::make('operator_id')->relationship('operator', 'name')])->defaultSort('scanned_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendanceScans::route('/')];
    }
}
