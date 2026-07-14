<?php

namespace App\Filament\Tenant\Resources\Interventions\RelationManagers;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\Operator;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TeamMembersRelationManager extends RelationManager
{
    protected static string $relationship = 'teamOperators';

    protected static ?string $title = 'Presenze della squadra';

    public function table(Table $table): Table
    {
        $last = fn (Operator $operator, string $type) => AttendanceRecord::query()->where('intervention_id', $this->getOwnerRecord()->id)->where('operator_id', $operator->id)->where('type', $type)->latest('recorded_at')->first();
        $latest = fn (Operator $operator) => AttendanceRecord::query()->where('intervention_id', $this->getOwnerRecord()->id)->where('operator_id', $operator->id)->latest('recorded_at')->latest('id')->first();

        return $table->columns([
            TextColumn::make('name')->label('Operatore'),
            TextColumn::make('pivot.role')->label('Ruolo')->badge(),
            TextColumn::make('entry')->label('Ingresso')->state(fn (Operator $record) => $last($record, 'start')?->recorded_at)->dateTime('d/m/Y H:i'),
            TextColumn::make('exit')->label('Uscita')->state(fn (Operator $record) => $last($record, 'end')?->recorded_at)->dateTime('d/m/Y H:i'),
            TextColumn::make('duration')->label('Durata')->state(fn (Operator $record): ?string => ($seconds = $last($record, 'end')?->duration_seconds) === null ? null : sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60))->placeholder('—'),
            TextColumn::make('presence_status')->label('Stato')->state(fn (Operator $record): string => match ($latest($record)?->type) {
                'start' => 'In attività',
                'end' => 'Terminato',
                default => 'Da iniziare',
            })->badge(),
            TextColumn::make('attendance_method')->label('Metodo')->state(fn (Operator $record): ?AttendanceMethod => $last($record, 'end')?->method ?? $last($record, 'start')?->method)->badge()->formatStateUsing(fn (AttendanceMethod $state): string => $state->label())->color(fn (AttendanceMethod $state): string => $state->color()),
            TextColumn::make('anomalies')->label('Anomalie')->state(fn (Operator $record): string => collect($last($record, 'end')?->anomaly_codes ?? $last($record, 'start')?->anomaly_codes ?? [])->implode(' · '))->wrap(),
        ]);
    }
}
