<?php

namespace App\Filament\Tenant\Resources\Operators\RelationManagers;

use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InterventionsRelationManager extends RelationManager
{
    protected static string $relationship = 'interventions';

    protected static ?string $title = 'Interventi assegnati';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Titolo')->required(),
            Select::make('site_id')->label('Cantiere')->relationship('site', 'name')->required()->searchable()->preload(),
            Select::make('priority')->label('Priorità')->options(InterventionResource::priorityOptions())->default('normal')->required(),
            DateTimePicker::make('scheduled_start')->label('Inizio programmato')->required()->seconds(false),
            DateTimePicker::make('scheduled_end')->label('Fine programmata')->required()->seconds(false)->after('scheduled_start'),
            Textarea::make('description')->label('Descrizione')->columnSpanFull(),
            Textarea::make('notes')->label('Note')->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->columns([
                TextColumn::make('title')->label('Titolo'),
                TextColumn::make('site.name')->label('Cantiere'),
                TextColumn::make('scheduled_start')->label('Inizio')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('status')->label('Stato')->badge()->formatStateUsing(fn ($state): string => $state->label())->color(fn ($state): string => $state->color()),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stato')->options(InterventionResource::statusOptions()),
                Filter::make('today')->label('Oggi')->query(fn (Builder $query): Builder => $query->today()),
                Filter::make('future')->label('Futuri')->query(fn (Builder $query): Builder => $query->upcoming()),
            ])
            ->headerActions([
                CreateAction::make()->label('Assegna intervento')->mutateDataUsing(function (array $data): array {
                    $data['created_by'] = Filament::auth()->id();
                    $data['updated_by'] = Filament::auth()->id();

                    return $data;
                }),
            ])
            ->recordActions([
                EditAction::make()->label('Modifica')->mutateDataUsing(function (array $data): array {
                    $data['updated_by'] = Filament::auth()->id();

                    return $data;
                }),
            ]);
    }
}
