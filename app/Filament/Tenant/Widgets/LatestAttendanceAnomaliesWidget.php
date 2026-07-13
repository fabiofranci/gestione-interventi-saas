<?php

namespace App\Filament\Tenant\Widgets;

use App\Enums\AttendanceMethod;
use App\Filament\Tenant\Resources\AttendanceRecords\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestAttendanceAnomaliesWidget extends TableWidget
{
    protected static ?string $heading = 'Ultime anomalie';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table->query(AttendanceRecord::query()->whereNotNull('anomaly_codes')->where('status', '!=', 'valid')->latest('recorded_at')->limit(10))
            ->columns([TextColumn::make('recorded_at')->label('Ora')->dateTime('d/m H:i'), TextColumn::make('operator.name')->label('Operatore'), TextColumn::make('site.name')->label('Cantiere'), TextColumn::make('method')->label('Metodo')->badge()->formatStateUsing(fn (AttendanceMethod $state): string => $state->label())->color(fn (AttendanceMethod $state): string => $state->color()), TextColumn::make('anomaly_reason')->label('Anomalia')->limit(70), TextColumn::make('distance_from_site')->label('Distanza')->suffix(' m'), TextColumn::make('status')->label('Stato')->badge()])
            ->recordUrl(fn (AttendanceRecord $record): string => AttendanceRecordResource::getUrl('index').'?tableSearch='.$record->id)
            ->paginated(false);
    }
}
