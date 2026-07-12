<?php

namespace App\Filament\Tenant\Resources\AttendanceRecords;

use App\Filament\Tenant\Resources\AttendanceRecords\Pages\ListAttendanceRecords;
use App\Models\AttendanceRecord;
use App\Services\AttendanceAnomalyService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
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
        return $table->columns([TextColumn::make('recorded_at')->dateTime('d/m/Y H:i:s')->sortable(), TextColumn::make('operator.name')->label('Operatore')->searchable(), TextColumn::make('site.name')->label('Cantiere'), TextColumn::make('intervention.title')->label('Intervento'), TextColumn::make('type')->badge(), TextColumn::make('method')->badge(), TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
            'valid' => 'success', 'warning' => 'warning', 'rejected' => 'danger', default => 'gray'
        }), TextColumn::make('distance_from_site')->suffix(' m'), TextColumn::make('accuracy')->suffix(' m'), TextColumn::make('anomaly_codes')->label('Anomalie')->formatStateUsing(fn ($state): string => collect($state)->map(fn ($code) => app(AttendanceAnomalyService::class)->label($code))->implode(' · '))->wrap(), TextColumn::make('attendance_scan_id')->label('Scansione'), TextColumn::make('ip_address')])
            ->filters([SelectFilter::make('type')->options(['start' => 'Entrata', 'end' => 'Uscita']), SelectFilter::make('method')->options(array_combine(['nfc', 'qr', 'app', 'manual'], ['NFC', 'QR', 'App', 'Manuale'])), SelectFilter::make('status')->options(array_combine(['valid', 'warning', 'rejected', 'corrected'], ['Valida', 'Avviso', 'Rifiutata', 'Corretta'])), SelectFilter::make('operator_id')->relationship('operator', 'name'), SelectFilter::make('site_id')->relationship('site', 'name')])
            ->recordActions([Action::make('correct')->label('Rettifica')->visible(fn ($record): bool => $record->status !== 'corrected')->schema([Textarea::make('reason')->label('Motivazione')->required()->minLength(10)])->requiresConfirmation()->action(fn ($record, array $data) => $record->update(['status' => 'corrected', 'corrected_at' => now(), 'corrected_by' => auth('tenant_web')->id(), 'correction_reason' => $data['reason']]))])
            ->defaultSort('recorded_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendanceRecords::route('/')];
    }
}
