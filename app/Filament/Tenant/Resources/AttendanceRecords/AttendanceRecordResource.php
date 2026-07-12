<?php

namespace App\Filament\Tenant\Resources\AttendanceRecords;

use App\Filament\Tenant\Resources\AttendanceRecords\Pages\ListAttendanceRecords;
use App\Models\AttendanceRecord;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AttendanceRecordResource extends Resource
{
    protected static ?string $model = AttendanceRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'Timbrature';

    protected static ?string $navigationLabel = 'Timbrature';

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('recorded_at')->dateTime('d/m/Y H:i:s')->sortable(), TextColumn::make('operator.name')->label('Operatore')->searchable(), TextColumn::make('site.name')->label('Cantiere'), TextColumn::make('intervention.title')->label('Intervento'), TextColumn::make('type')->badge(), TextColumn::make('method')->badge(), TextColumn::make('status')->badge(), TextColumn::make('distance_from_site')->suffix(' m'), TextColumn::make('accuracy')->suffix(' m'), TextColumn::make('ip_address'), TextColumn::make('anomaly_reason')->wrap()])->filters([SelectFilter::make('type')->options(['start' => 'Entrata', 'end' => 'Uscita']), SelectFilter::make('method')->options(array_combine(['nfc', 'qr', 'app', 'manual'], ['NFC', 'QR', 'App', 'Manuale'])), SelectFilter::make('status')->options(array_combine(['valid', 'warning', 'rejected', 'corrected'], ['Valida', 'Avviso', 'Rifiutata', 'Corretta']))])->defaultSort('recorded_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendanceRecords::route('/')];
    }
}
