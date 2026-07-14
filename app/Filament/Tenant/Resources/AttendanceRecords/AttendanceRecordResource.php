<?php

namespace App\Filament\Tenant\Resources\AttendanceRecords;

use App\Enums\AttendanceMethod;
use App\Filament\Tenant\Resources\AttendanceRecords\Pages\ListAttendanceRecords;
use App\Models\AttendanceRecord;
use App\Services\AttendanceAnomalyService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AttendanceRecordResource extends Resource
{
    protected static ?string $model = AttendanceRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'Timbrature';

    protected static ?string $navigationLabel = 'Timbrature';

    protected static ?string $modelLabel = 'timbratura';

    protected static ?string $pluralModelLabel = 'timbrature';

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('recorded_at')->dateTime('d/m/Y H:i:s')->sortable(),
            TextColumn::make('origin')->label('Origine')->badge(),
            TextColumn::make('client_recorded_at')->label('Ora telefono')->dateTime('d/m/Y H:i:s')->toggleable(),
            TextColumn::make('server_received_at')->label('Ricevuta server')->dateTime('d/m/Y H:i:s')->toggleable(),
            TextColumn::make('sync_delay_seconds')->label('Ritardo')->formatStateUsing(fn ($state) => $state === null ? '—' : gmdate('H:i:s', (int) $state)),
            TextColumn::make('sync_status')->label('Sync')->badge(),
            TextColumn::make('client_event_uuid')->label('Evento client')->limit(12)->copyable()->toggleable(),
            TextColumn::make('conflict_code')->label('Conflitto')->toggleable(),
            TextColumn::make('operator.name')->label('Operatore')->searchable(),
            TextColumn::make('site.name')->label('Cantiere'),
            TextColumn::make('intervention.title')->label('Intervento'),
            TextColumn::make('type')->badge(),
            TextColumn::make('method')->label('Metodo')->badge()->formatStateUsing(fn (AttendanceMethod $state): string => $state->label())->color(fn (AttendanceMethod $state): string => $state->color()),
            TextColumn::make('started_at')->label('Ingresso associato')->dateTime('d/m/Y H:i:s')->placeholder('—')->toggleable(),
            TextColumn::make('ended_at')->label('Uscita associata')->dateTime('d/m/Y H:i:s')->placeholder('—')->toggleable(),
            TextColumn::make('duration_seconds')->label('Durata')->formatStateUsing(fn ($state): string => $state === null ? '—' : sprintf('%02d:%02d:%02d', intdiv((int) $state, 3600), intdiv(((int) $state) % 3600, 60), ((int) $state) % 60)),
            TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                'valid' => 'success', 'warning' => 'warning', 'rejected' => 'danger', default => 'gray'
            }),
            TextColumn::make('reason')->label('Motivazione')->wrap()->placeholder('—')->toggleable(),
            TextColumn::make('distance_from_site')->suffix(' m'), TextColumn::make('accuracy')->suffix(' m'),
            TextColumn::make('anomaly_codes')->label('Anomalie')->formatStateUsing(fn ($state): string => collect($state)->map(fn ($code) => app(AttendanceAnomalyService::class)->label($code))->implode(' · '))->wrap(),
            TextColumn::make('attendance_scan_id')->label('Scansione'), TextColumn::make('ip_address'),
        ])->filters([
            SelectFilter::make('origin')->options(['online' => 'Online', 'offline' => 'Offline']),
            SelectFilter::make('sync_status')->options(['immediate' => 'Immediata', 'synced' => 'Sincronizzata', 'warning' => 'Warning', 'rejected' => 'Rifiutata', 'conflict' => 'Conflitto', 'duplicate' => 'Duplicata']),
            Filter::make('sync_delayed')->label('Ritardo oltre 2 ore')->query(fn ($query) => $query->where('sync_delay_seconds', '>', config('attendance.offline_sync_delay_warning_seconds'))),
            Filter::make('conflicts')->label('Conflitti')->query(fn ($query) => $query->whereNotNull('conflict_code')),
            SelectFilter::make('type')->options(['start' => 'Entrata', 'end' => 'Uscita']),
            SelectFilter::make('method')->options(collect(AttendanceMethod::cases())->mapWithKeys(fn (AttendanceMethod $method): array => [$method->value => $method->label()])->all()),
            Filter::make('free_attendance')->label('Solo timbrature libere')->query(fn ($query) => $query->where('method', AttendanceMethod::Free->value)),
            SelectFilter::make('status')->options(array_combine(['valid', 'warning', 'rejected', 'corrected'], ['Valida', 'Avviso', 'Rifiutata', 'Corretta'])),
            SelectFilter::make('operator_id')->relationship('operator', 'name'), SelectFilter::make('site_id')->relationship('site', 'name'),
        ])->recordActions([
            Action::make('correct')->label('Rettifica')->visible(fn ($record): bool => $record->status !== 'corrected')->schema([Textarea::make('reason')->label('Motivazione')->required()->minLength(10)])->requiresConfirmation()->action(fn ($record, array $data) => $record->update(['status' => 'corrected', 'corrected_at' => now(), 'corrected_by' => auth('tenant_web')->id(), 'correction_reason' => $data['reason']])),
        ])->defaultSort('recorded_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendanceRecords::route('/')];
    }
}
