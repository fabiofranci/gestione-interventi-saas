<?php

namespace App\Filament\Tenant\Resources\Interventions;

use App\Enums\InterventionPriority;
use App\Enums\InterventionStatus;
use App\Filament\Tenant\Resources\Interventions\Pages\CreateIntervention;
use App\Filament\Tenant\Resources\Interventions\Pages\EditIntervention;
use App\Filament\Tenant\Resources\Interventions\Pages\ListInterventions;
use App\Filament\Tenant\Resources\Interventions\RelationManagers\TeamMembersRelationManager;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use App\Services\InterventionService;
use App\Services\InterventionTeamService;
use App\Services\RecurringInterventionOccurrenceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class InterventionResource extends Resource
{
    protected static ?string $model = Intervention::class;

    protected static ?string $recordRouteKeyName = 'public_id';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = 'Interventi';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Interventi';

    protected static ?string $modelLabel = 'intervento';

    protected static ?string $pluralModelLabel = 'interventi';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dati principali')->schema([
                TextInput::make('title')->label('Titolo')->required()->maxLength(255),
                Select::make('client_filter')->label('Cliente')->options(fn () => Client::query()->orderBy('company_name')->pluck('company_name', 'id'))->live()->dehydrated(false),
                Select::make('site_id')->label('Cantiere')->options(fn (Get $get) => Site::query()->active()->when($get('client_filter'), fn (Builder $query, $client) => $query->where('client_id', $client))->orderBy('name')->pluck('name', 'id'))->required()->searchable()->live(),
                Select::make('priority')->label('Priorità')->options(self::priorityOptions())->default(InterventionPriority::Normal->value)->required(),
                Select::make('status')->label('Stato')->options(self::statusOptions())->disabled()->dehydrated()->default(InterventionStatus::Scheduled->value),
                Textarea::make('description')->label('Descrizione')->columnSpanFull(),
            ])->columns(2),
            Section::make('Intervento ricorrente')->visible(fn (?Intervention $record): bool => (bool) $record?->recurring_series_id)->schema([
                Placeholder::make('recurring_badge')->label('Tipo')->content('Intervento ricorrente'),
                Placeholder::make('recurring_series')->label('Serie')->content(fn (?Intervention $record): string => $record?->recurringSeries?->title ?? 'Serie non disponibile'),
                Placeholder::make('recurrence_date_display')->label('Data occorrenza')->content(fn (?Intervention $record): string => $record?->recurrence_date?->format('d/m/Y') ?? '—'),
                Placeholder::make('recurrence_notice')->label('Attenzione')->content('Le modifiche a questo intervento non cambieranno la serie.'),
                Select::make('recurrence_exception_reason')->label('Motivo eccezione')->options(['Ferie' => 'Ferie', 'Malattia' => 'Malattia', 'Sostituzione operatore' => 'Sostituzione operatore', 'Cambio orario' => 'Cambio orario', 'Richiesta cliente' => 'Richiesta cliente', 'Altro' => 'Altro'])->nullable(),
            ])->columns(2),
            Section::make('Squadra')->description('Il caposquadra resta l’operatore principale per compatibilità.')->schema([
                Select::make('operator_id')->label('Caposquadra / responsabile')->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->searchable()->preload()->live(),
                Select::make('team_member_ids')->label('Membri della squadra')->multiple()->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->searchable()->preload()->dehydrated(false)->helperText('Il caposquadra viene incluso automaticamente. I membri sono salvati con ruolo member.'),
            ])->columns(2),
            Section::make('Programmazione')->schema([
                DateTimePicker::make('scheduled_start')->label('Inizio programmato')->seconds(false)->required(),
                DateTimePicker::make('scheduled_end')->label('Fine programmata')->seconds(false)->required()->after('scheduled_start'),
            ])->columns(2),
            Section::make('Consuntivo')->schema([
                DateTimePicker::make('first_started_at')->label('Primo ingresso')->disabled(),
                DateTimePicker::make('last_ended_at')->label('Ultima uscita')->disabled(),
                Placeholder::make('total_work')->label('Durata cronologica')->content(fn (?Intervention $record): string => self::formatSeconds($record?->total_work_seconds)),
                Placeholder::make('total_operator')->label('Ore uomo')->content(fn (?Intervention $record): string => self::formatSeconds($record?->total_operator_seconds)),
                Placeholder::make('operators_expected')->label('Operatori previsti')->content(fn (?Intervention $record): string => (string) ($record ? max($record->teamSize(), $record->operator_id ? 1 : 0) : 0)),
                Placeholder::make('operators_started')->label('Operatori entrati')->content(fn (?Intervention $record): string => (string) ($record?->operators_started_count ?? 0)),
                Placeholder::make('operators_completed')->label('Operatori terminati')->content(fn (?Intervention $record): string => (string) ($record?->operators_completed_count ?? 0)),
                Placeholder::make('open_attendances')->label('Presenze aperte')->content(fn (?Intervention $record): string => (string) ($record?->open_attendances_count ?? 0)),
                Textarea::make('completion_notes')->label('Note completamento')->columnSpanFull(),
                Textarea::make('cancellation_reason')->label('Motivo annullamento')->visible(fn (Get $get): bool => $get('status') === InterventionStatus::Cancelled->value)->disabled()->columnSpanFull(),
            ])->columns(2),
            Section::make('Note')->schema([
                Textarea::make('notes')->label('Note')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Titolo')->searchable()->sortable(),
                TextColumn::make('site.client.company_name')->label('Cliente')->searchable(),
                TextColumn::make('site.name')->label('Cantiere')->searchable(),
                TextColumn::make('team_summary')->label('Squadra')->placeholder('Non assegnato'),
                TextColumn::make('scheduled_start')->label('Inizio')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('scheduled_end')->label('Fine')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('scheduled_duration_minutes')->label('Durata')->suffix(' min'),
                TextColumn::make('status')->label('Stato')->badge()->formatStateUsing(fn (InterventionStatus $state): string => $state->label())->color(fn (InterventionStatus $state): string => $state->color()),
                TextColumn::make('priority')->label('Priorità')->badge()->formatStateUsing(fn (InterventionPriority $state): string => $state->label())->color(fn (InterventionPriority $state): string => $state->color()),
                TextColumn::make('actual_start')->label('Avviato')->dateTime('d/m/Y H:i')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('actual_end')->label('Completato')->dateTime('d/m/Y H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stato')->options(self::statusOptions()),
                SelectFilter::make('priority')->label('Priorità')->options(self::priorityOptions()),
                SelectFilter::make('assigned_operator')->label('Qualsiasi operatore assegnato')->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, $operator): Builder => $query->assignedTo((int) $operator)))->searchable()->preload(),
                SelectFilter::make('site_id')->label('Cantiere')->relationship('site', 'name')->searchable()->preload(),
                SelectFilter::make('client_id')->label('Cliente')->options(fn () => Client::orderBy('company_name')->pluck('company_name', 'id')->all())->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $query, $client): Builder => $query->whereHas('site', fn (Builder $site): Builder => $site->where('client_id', $client)))),
                Filter::make('today')->label('Oggi')->query(fn (Builder $query): Builder => $query->today()),
                Filter::make('next_seven_days')->label('Prossimi 7 giorni')->query(fn (Builder $query): Builder => $query->whereBetween('scheduled_start', [now(), now()->addDays(7)])),
                Filter::make('unassigned')->label('Senza operatore')->query(fn (Builder $query): Builder => $query->whereNull('operator_id')),
                TrashedFilter::make()->label('Eliminati'),
            ])
            ->recordActions([
                EditAction::make()->label('Modifica'),
                Action::make('start')->label('Avvia')->icon(Heroicon::OutlinedPlay)->color('success')->visible(fn (Intervention $record): bool => $record->canStart())->requiresConfirmation()->action(fn (Intervention $record) => app(InterventionService::class)->start($record, Filament::auth()->user())),
                Action::make('complete')->label('Completa')->icon(Heroicon::OutlinedCheck)->color('success')->visible(fn (Intervention $record): bool => $record->canComplete())->schema([Textarea::make('completion_notes')->label('Note completamento')])->action(fn (Intervention $record, array $data) => app(InterventionService::class)->complete($record, $data['completion_notes'] ?? null, Filament::auth()->user())),
                Action::make('cancel')->label('Annulla')->icon(Heroicon::OutlinedXMark)->color('danger')->visible(fn (Intervention $record): bool => in_array($record->status, [InterventionStatus::Scheduled, InterventionStatus::InProgress], true))->schema([Textarea::make('reason')->label('Motivazione')->required()])->action(fn (Intervention $record, array $data) => app(InterventionService::class)->cancel($record, $data['reason'], Filament::auth()->user())),
                Action::make('substitute_operator')->label('Sostituisci operatore')->visible(fn (Intervention $record): bool => (bool) $record->recurring_series_id && ! in_array($record->status, [InterventionStatus::Completed, InterventionStatus::Cancelled], true))->schema([
                    Select::make('absent_operator_id')->label('Operatore assente')->options(fn (Intervention $record) => $record->teamOperators()->pluck('operators.name', 'operators.id'))->required(),
                    Select::make('replacement_operator_id')->label('Sostituto')->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                    Select::make('absence_reason')->label('Motivo')->options(['ferie' => 'Ferie', 'malattia' => 'Malattia', 'permesso' => 'Permesso', 'altro' => 'Altro'])->required(),
                    TextInput::make('reason_note')->label('Nota')->maxLength(180),
                    Toggle::make('preserve_leadership')->label('Mantieni leadership')->default(true),
                ])->action(function (Intervention $record, array $data): void {
                    $absent = Operator::query()->findOrFail($data['absent_operator_id']);
                    $replacement = Operator::query()->findOrFail($data['replacement_operator_id']);
                    $reason = ucfirst($data['absence_reason']).(filled($data['reason_note'] ?? null) ? ': '.trim($data['reason_note']) : '');
                    app(RecurringInterventionOccurrenceService::class)->substituteOperator($record, $absent, $replacement, $reason, (bool) ($data['preserve_leadership'] ?? true), Filament::auth()->user());
                }),
                Action::make('duplicate')->label('Duplica')->icon(Heroicon::OutlinedDocumentDuplicate)->requiresConfirmation()->action(function (Intervention $record): void {
                    $copy = $record->replicate(['actual_start', 'actual_end', 'completion_notes', 'cancelled_at', 'cancellation_reason', 'recurring_series_id', 'recurrence_date', 'recurrence_key', 'is_recurrence_exception', 'recurrence_exception_reason', 'recurrence_generated_at']);
                    $copy->title .= ' (copia)';
                    $copy->scheduled_start = $record->scheduled_start->copy()->addDay();
                    $copy->scheduled_end = $record->scheduled_end->copy()->addDay();
                    $copy->status = InterventionStatus::Scheduled;
                    $copy->created_by = Filament::auth()->id();
                    $copy->updated_by = Filament::auth()->id();
                    $copy->save();
                    app(InterventionTeamService::class)->syncTeam($copy, $record->leaderOperator, $record->teamOperators->mapWithKeys(fn (Operator $operator) => [$operator->id => ['role' => $operator->pivot->role, 'notes' => $operator->pivot->notes]])->all());
                }),
                DeleteAction::make()->label('Elimina'),
                RestoreAction::make()->label('Ripristina'),
            ])
            ->defaultSort('scheduled_start');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInterventions::route('/'),
            'create' => CreateIntervention::route('/create'),
            'edit' => EditIntervention::route('/{record}/edit'),
        ];
    }

    public static function getRelations(): array
    {
        return [TeamMembersRelationManager::class];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        return collect(InterventionStatus::cases())->mapWithKeys(fn (InterventionStatus $status): array => [$status->value => $status->label()])->all();
    }

    /** @return array<string, string> */
    public static function priorityOptions(): array
    {
        return collect(InterventionPriority::cases())->mapWithKeys(fn (InterventionPriority $priority): array => [$priority->value => $priority->label()])->all();
    }

    private static function formatSeconds(?int $seconds): string
    {
        $seconds ??= 0;

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
