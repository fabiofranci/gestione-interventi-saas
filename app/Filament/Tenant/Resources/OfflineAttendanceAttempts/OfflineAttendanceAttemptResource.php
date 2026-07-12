<?php

namespace App\Filament\Tenant\Resources\OfflineAttendanceAttempts;

use App\Filament\Tenant\Resources\OfflineAttendanceAttempts\Pages\ListOfflineAttendanceAttempts;
use App\Models\OfflineAttendanceAttempt;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class OfflineAttendanceAttemptResource extends Resource
{
    protected static ?string $model = OfflineAttendanceAttempt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCloudArrowUp;

    protected static string|\UnitEnum|null $navigationGroup = 'Timbrature';

    protected static ?string $navigationLabel = 'Coda offline ricevuta';

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('server_received_at')->label('Ricevuto')->dateTime('d/m/Y H:i:s')->sortable(), TextColumn::make('status')->badge(), TextColumn::make('client_event_uuid')->label('Evento')->limit(12)->copyable(), TextColumn::make('attendance_record_public_id')->label('Timbratura')->limit(12), TextColumn::make('conflict_code')->label('Conflitto'), TextColumn::make('anomaly_codes')->label('Anomalie')->formatStateUsing(fn ($state) => collect($state)->implode(' · '))->wrap(), TextColumn::make('ip_address')->label('IP')])->filters([SelectFilter::make('status')->options(['synced' => 'Sincronizzata', 'warning' => 'Warning', 'rejected' => 'Rifiutata', 'conflict' => 'Conflitto', 'duplicate' => 'Duplicata'])])->defaultSort('server_received_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListOfflineAttendanceAttempts::route('/')];
    }
}
