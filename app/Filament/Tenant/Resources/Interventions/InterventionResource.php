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
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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

    protected static string|\UnitEnum|null $navigationGroup = 'Operatività';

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
            Section::make('Squadra')->description('Il caposquadra resta l’operatore principale per compatibilità.')->schema([
                Select::make('operator_id')->label('Caposquadra / responsabile')->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->searchable()->preload()->live(),
                Select::make('team_member_ids')->label('Membri della squadra')->multiple()->options(fn () => Operator::query()->active()->orderBy('name')->pluck('name', 'id'))->searchable()->preload()->dehydrated(false)->helperText('Il caposquadra viene incluso automaticamente. I membri sono salvati con ruolo member.'),
            ])->columns(2),
            Section::make('Programmazione')->schema([
                DateTimePicker::make('scheduled_start')->label('Inizio programmato')->seconds(false)->required(),
                DateTimePicker::make('scheduled_end')->label('Fine programmata')->seconds(false)->required()->after('scheduled_start'),
            ])->columns(2),
            Section::make('Consuntivo')->schema([
                DateTimePicker::make('actual_start')->label('Inizio effettivo')->disabled(),
                DateTimePicker::make('actual_end')->label('Fine effettiva')->disabled(),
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
                Action::make('duplicate')->label('Duplica')->icon(Heroicon::OutlinedDocumentDuplicate)->requiresConfirmation()->action(function (Intervention $record): void {
                    $copy = $record->replicate(['actual_start', 'actual_end', 'completion_notes', 'cancelled_at', 'cancellation_reason']);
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
}
