<?php

namespace App\Filament\Tenant\Pages;

use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Models\Intervention;
use App\Models\Operator;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CalendarioInterventi extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|\UnitEnum|null $navigationGroup = 'Operatività';

    protected static ?string $navigationLabel = 'Calendario';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.tenant.pages.calendario-interventi';

    public function table(Table $table): Table
    {
        return $table
            ->query(Intervention::query()->with(['site.client', 'operator', 'teamOperators']))
            ->columns([
                TextColumn::make('scheduled_start')->label('Giorno e ora')->dateTime('D d/m/Y H:i')->sortable(),
                TextColumn::make('title')->label('Intervento')->searchable(),
                TextColumn::make('site.name')->label('Cantiere')->searchable(),
                TextColumn::make('team_summary')->label('Squadra')->placeholder('Non assegnato')->description(fn (Intervention $record): string => $record->teamOperators->pluck('name')->implode(', ')),
                TextColumn::make('status')->label('Stato')->badge()->formatStateUsing(fn ($state): string => $state->label())->color(fn ($state): string => $state->color()),
                TextColumn::make('priority')->label('Priorità')->badge()->formatStateUsing(fn ($state): string => $state->label())->color(fn ($state): string => $state->color()),
            ])
            ->filters([
                Filter::make('interval')->label('Intervallo date')->schema([
                    DatePicker::make('from')->label('Dal')->default(now()->startOfMonth()),
                    DatePicker::make('until')->label('Al')->default(now()->endOfMonth()),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('scheduled_start', '>=', $date))
                    ->when($data['until'] ?? null, fn (Builder $query, $date): Builder => $query->whereDate('scheduled_start', '<=', $date))),
                SelectFilter::make('assigned_operator')->label('Operatore')->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, $operator): Builder => $query->assignedTo((int) $operator)))->searchable()->preload(),
                SelectFilter::make('status')->label('Stato')->options(InterventionResource::statusOptions()),
                SelectFilter::make('site_id')->label('Cantiere')->relationship('site', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                EditAction::make()->label('Apri')->url(fn (Intervention $record): string => InterventionResource::getUrl('edit', ['record' => $record])),
            ])
            ->defaultSort('scheduled_start');
    }
}
