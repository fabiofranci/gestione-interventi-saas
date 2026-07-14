<?php

namespace App\Filament\Tenant\Resources\Operators;

use App\Filament\Tenant\Resources\Operators\Pages\CreateOperator;
use App\Filament\Tenant\Resources\Operators\Pages\EditOperator;
use App\Filament\Tenant\Resources\Operators\Pages\ListOperators;
use App\Filament\Tenant\Resources\Operators\RelationManagers\AttachmentsRelationManager;
use App\Filament\Tenant\Resources\Operators\RelationManagers\DevicesRelationManager;
use App\Filament\Tenant\Resources\Operators\RelationManagers\InterventionsRelationManager;
use App\Models\Operator;
use App\Models\TenantUser;
use App\Services\TenantUserAccessService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class OperatorResource extends Resource
{
    protected static ?string $model = Operator::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Anagrafiche';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Operatori';

    protected static ?string $modelLabel = 'operatore';

    protected static ?string $pluralModelLabel = 'operatori';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Nome')->required()->maxLength(255),
                Select::make('tenant_user_id')->label('Utente tenant')->relationship('tenantUser', 'name')->searchable()->preload(),
                TextInput::make('email')->label('Email')->email()->maxLength(255),
                TextInput::make('phone')->label('Telefono')->tel()->maxLength(255),
                TextInput::make('fiscal_code')->label('Codice fiscale')->maxLength(255),
                TextInput::make('employee_code')->label('Codice dipendente')->maxLength(255)->unique(ignoreRecord: true),
                Toggle::make('active')->label('Attivo')->default(true),
                Textarea::make('notes')->label('Note')->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(['name', 'fiscal_code']),
                TextColumn::make('employee_code')->label('Codice dipendente')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('tenantUser.email')->label('Email accesso')->placeholder('Non configurata'),
                TextColumn::make('tenant_user_id')->label('Accesso')->badge()->formatStateUsing(fn ($state): string => $state ? 'Accesso configurato' : 'Accesso mancante')->color(fn ($state): string => $state ? 'success' : 'danger'),
                TextColumn::make('phone')->label('Telefono'),
                TextColumn::make('interventions_count')->label('Responsabile')->counts('interventions'),
                TextColumn::make('team_interventions_count')->label('In squadra')->counts('teamInterventions'),
                IconColumn::make('active')->label('Attivo')->boolean(),
                TextColumn::make('created_at')->label('Creato il')->dateTime('d/m/Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                TrashedFilter::make()->label('Eliminati'),
                TernaryFilter::make('active')->label('Stato')->trueLabel('Attivi')->falseLabel('Non attivi'),
            ])
            ->recordActions([
                EditAction::make()->label('Modifica'),
                Action::make('create_access')->label('Crea accesso')->visible(fn (Operator $record): bool => ! $record->tenant_user_id)->schema([TextInput::make('email')->email()->required(), TextInput::make('password')->password()->confirmed()->required()->minLength(8), TextInput::make('password_confirmation')->password()->required()])->action(fn (Operator $record, array $data) => app(TenantUserAccessService::class)->createAccessForOperator($record, ['name' => $record->name, 'email' => $data['email'], 'password' => $data['password'], 'active' => true])),
                Action::make('associate_access')->label('Associa utente')->visible(fn (Operator $record): bool => ! $record->tenant_user_id)->schema([Select::make('tenant_user_id')->label('Utente esistente')->options(fn () => TenantUser::query()->where('is_admin', false)->whereDoesntHave('operator')->pluck('email', 'id'))->required()->searchable()])->action(fn (Operator $record, array $data) => app(TenantUserAccessService::class)->associate($record, TenantUser::query()->findOrFail($data['tenant_user_id']))),
                Action::make('reset_password')->label('Reimposta password')->visible(fn (Operator $record): bool => (bool) $record->tenant_user_id)->schema([TextInput::make('password')->password()->confirmed()->required()->minLength(8), TextInput::make('password_confirmation')->password()->required()])->action(fn (Operator $record, array $data) => app(TenantUserAccessService::class)->resetPassword($record->tenantUser, $data['password'])),
                Action::make('disable_access')->label('Disattiva accesso')->color('danger')->requiresConfirmation()->visible(fn (Operator $record): bool => (bool) $record->tenantUser?->active)->action(fn (Operator $record) => app(TenantUserAccessService::class)->disable($record)),
                DeleteAction::make()->label('Elimina'),
                RestoreAction::make()->label('Ripristina'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('Elimina selezionati'),
                    RestoreBulkAction::make()->label('Ripristina selezionati'),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            InterventionsRelationManager::class,
            DevicesRelationManager::class,
            AttachmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOperators::route('/'),
            'create' => CreateOperator::route('/create'),
            'edit' => EditOperator::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
