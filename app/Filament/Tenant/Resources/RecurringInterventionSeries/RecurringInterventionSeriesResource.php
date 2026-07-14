<?php

namespace App\Filament\Tenant\Resources\RecurringInterventionSeries;

use App\Filament\Tenant\Resources\RecurringInterventionSeries\Pages\CreateRecurringInterventionSeries;
use App\Filament\Tenant\Resources\RecurringInterventionSeries\Pages\EditRecurringInterventionSeries;
use App\Filament\Tenant\Resources\RecurringInterventionSeries\Pages\ListRecurringInterventionSeries;
use App\Models\Client;
use App\Models\Operator;
use App\Models\RecurringInterventionSeries;
use App\Models\Site;
use App\Services\RecurringInterventionGeneratorService;
use App\Services\RecurringInterventionOccurrenceService;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class RecurringInterventionSeriesResource extends Resource
{
    protected static ?string $model = RecurringInterventionSeries::class;

    protected static ?string $recordRouteKeyName = 'public_id';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|\UnitEnum|null $navigationGroup = 'Interventi';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Interventi ricorrenti';

    protected static ?string $modelLabel = 'serie ricorrente';

    protected static ?string $pluralModelLabel = 'interventi ricorrenti';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Configurazione')->schema([
                Select::make('client_id')->label('Cliente')->options(fn () => Client::query()->active()->orderBy('company_name')->pluck('company_name', 'id'))->required()->searchable()->live(),
                Select::make('site_id')->label('Cantiere')->options(fn (Get $get) => Site::query()->active()->when($get('client_id'), fn (Builder $query, $client): Builder => $query->where('client_id', $client))->orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                TextInput::make('title')->label('Titolo')->required()->maxLength(255),
                Select::make('status')->label('Stato')->options(['active' => 'Attiva', 'inactive' => 'Inattiva'])->default('active')->required(),
                Textarea::make('description')->label('Descrizione')->columnSpanFull(),
            ])->columns(2),
            Section::make('Ricorrenza')->schema([
                DatePicker::make('start_date')->label('Data inizio')->required()->native(false),
                DatePicker::make('end_date')->label('Data fine')->afterOrEqual('start_date')->native(false),
                TimePicker::make('starts_at_time')->label('Ora inizio')->seconds(false)->required(),
                TimePicker::make('ends_at_time')->label('Ora fine')->seconds(false)->after('starts_at_time')->required(),
                Select::make('frequency')->label('Frequenza')->options(['weekly' => 'Settimanale'])->default('weekly')->required(),
                Select::make('interval')->label('Ripetizione')->options([1 => 'Ogni settimana', 2 => 'Ogni 2 settimane', 3 => 'Ogni 3 settimane'])->default(1)->required(),
                CheckboxList::make('weekdays')->label('Giorni')->options([1 => 'Lunedì', 2 => 'Martedì', 3 => 'Mercoledì', 4 => 'Giovedì', 5 => 'Venerdì', 6 => 'Sabato', 7 => 'Domenica'])->required()->columns(4)->columnSpanFull(),
                TextInput::make('generation_horizon_days')->label('Orizzonte generazione (giorni)')->numeric()->minValue(1)->maxValue(730)->default(90)->required(),
            ])->columns(2),
            Section::make('Squadra predefinita')->schema([
                Select::make('default_leader_operator_id')->label('Caposquadra')->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->searchable()->preload(),
                Select::make('default_team_member_ids')->label('Membri')->multiple()->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->searchable()->preload()->dehydrated(false)->helperText('Il caposquadra viene incluso automaticamente.'),
            ])->columns(2),
            Section::make('Anteprima')->schema([
                Placeholder::make('readable_rule')->label('Regola')->content(fn (Get $get): string => self::ruleFromState($get)),
                Placeholder::make('next_dates')->label('Prossime 10 date')->content(fn (Get $get): string => self::datesFromState($get)),
            ]),
            Section::make('Note')->schema([Textarea::make('notes')->label('Note')->columnSpanFull()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Serie')->searchable()->sortable(),
            TextColumn::make('site.client.company_name')->label('Cliente'),
            TextColumn::make('site.name')->label('Cantiere'),
            TextColumn::make('rule')->label('Ricorrenza')->state(fn (RecurringInterventionSeries $record): string => app(RecurringInterventionGeneratorService::class)->readableRule($record))->wrap(),
            TextColumn::make('status')->label('Stato')->badge()->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Attiva' : 'Inattiva')->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
            TextColumn::make('last_generated_until')->label('Generata fino al')->date('d/m/Y'),
        ])->filters([SelectFilter::make('status')->options(['active' => 'Attiva', 'inactive' => 'Inattiva'])])->recordActions([
            EditAction::make(),
            Action::make('generate')->label('Genera interventi ora')->icon(Heroicon::OutlinedPlay)->requiresConfirmation()->action(function (RecurringInterventionSeries $record): void {
                $result = app(RecurringInterventionGeneratorService::class)->generate($record);
                Notification::make()->title('Generazione completata')->body("Creati: {$result['created']} · Già esistenti: {$result['skipped']} · Ignorati: {$result['ignored']} · Errori: ".count($result['errors']))->success()->send();
            }),
            Action::make('update_future')->label('Aggiorna occorrenze future non modificate')->requiresConfirmation()->action(function (RecurringInterventionSeries $record): void {
                $count = app(RecurringInterventionOccurrenceService::class)->updateFutureUnmodified($record);
                Notification::make()->title("Occorrenze aggiornate: {$count}")->success()->send();
            }),
            Action::make('deactivate')->label('Disattiva serie')->visible(fn (RecurringInterventionSeries $record): bool => $record->isActive())->requiresConfirmation()->action(fn (RecurringInterventionSeries $record) => $record->update(['status' => 'inactive'])),
            Action::make('reactivate')->label('Riattiva serie')->visible(fn (RecurringInterventionSeries $record): bool => ! $record->isActive())->requiresConfirmation()->action(fn (RecurringInterventionSeries $record) => $record->update(['status' => 'active'])),
            Action::make('cancel_future')->label('Annulla occorrenze future non modificate')->color('danger')->requiresConfirmation()->modalDescription('Le occorrenze future non completate e non modificate saranno annullate, senza essere eliminate.')->action(function (RecurringInterventionSeries $record): void {
                $count = app(RecurringInterventionOccurrenceService::class)->cancelFutureUnmodified($record);
                Notification::make()->title("Occorrenze annullate: {$count}")->warning()->send();
            }),
        ])->defaultSort('title');
    }

    public static function getPages(): array
    {
        return ['index' => ListRecurringInterventionSeries::route('/'), 'create' => CreateRecurringInterventionSeries::route('/create'), 'edit' => EditRecurringInterventionSeries::route('/{record}/edit')];
    }

    private static function stateSeries(Get $get): RecurringInterventionSeries
    {
        return new RecurringInterventionSeries([
            'start_date' => $get('start_date'), 'end_date' => $get('end_date'), 'starts_at_time' => $get('starts_at_time') ?: '00:00:00', 'ends_at_time' => $get('ends_at_time') ?: '00:00:00', 'frequency' => $get('frequency') ?: 'weekly', 'interval' => (int) ($get('interval') ?: 1), 'weekdays' => $get('weekdays') ?: [], 'generation_horizon_days' => (int) ($get('generation_horizon_days') ?: 90),
        ]);
    }

    private static function ruleFromState(Get $get): string
    {
        try {
            return app(RecurringInterventionGeneratorService::class)->readableRule(self::stateSeries($get));
        } catch (Throwable) {
            return 'Completa la configurazione della ricorrenza.';
        }
    }

    private static function datesFromState(Get $get): string
    {
        try {
            return collect(app(RecurringInterventionGeneratorService::class)->preview(self::stateSeries($get)))->map(fn (string $date): string => CarbonImmutable::parse($date)->locale('it')->translatedFormat('D d/m/Y'))->implode(', ') ?: 'Nessuna data nel periodo.';
        } catch (Throwable) {
            return 'Completa date e giorni per visualizzare l’anteprima.';
        }
    }
}
