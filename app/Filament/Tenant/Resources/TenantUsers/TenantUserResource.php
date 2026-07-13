<?php

namespace App\Filament\Tenant\Resources\TenantUsers;

use App\Filament\Tenant\Resources\TenantUsers\Pages\CreateTenantUser;
use App\Filament\Tenant\Resources\TenantUsers\Pages\EditTenantUser;
use App\Filament\Tenant\Resources\TenantUsers\Pages\ListTenantUsers;
use App\Models\TenantUser;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class TenantUserResource extends Resource
{
    protected static ?string $model = TenantUser::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Anagrafiche';

    protected static ?string $navigationLabel = 'Utenti e accessi';

    protected static ?string $modelLabel = 'utente';

    protected static ?string $pluralModelLabel = 'utenti e accessi';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nome')->required()->maxLength(255),
            TextInput::make('email')->label('Email')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('password')->label('Password')->password()->revealable()->required(fn (string $operation): bool => $operation === 'create')->confirmed()->dehydrated(fn (?string $state): bool => filled($state))->autocomplete('new-password'),
            TextInput::make('password_confirmation')->label('Conferma password')->password()->revealable()->requiredWith('password')->dehydrated(false),
            Toggle::make('is_admin')->label('Amministratore tenant')->helperText('Disattivare per gli accessi operatore.'),
            Toggle::make('active')->label('Accesso attivo')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label('Nome')->searchable(), TextColumn::make('email')->label('Email')->searchable(), TextColumn::make('is_admin')->label('Tipologia')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Amministratore' : 'Operatore'), TextColumn::make('operator.name')->label('Operatore associato')->placeholder('Nessuno'), IconColumn::make('active')->label('Attivo')->boolean()])
            ->filters([TernaryFilter::make('is_admin')->label('Amministratore'), TernaryFilter::make('active')->label('Stato')])
            ->recordActions([EditAction::make(), Action::make('reset_password')->label('Reimposta password')->schema([TextInput::make('password')->password()->confirmed()->required()->minLength(8), TextInput::make('password_confirmation')->password()->required()])->action(fn (TenantUser $record, array $data) => $record->update(['password' => $data['password']])), Action::make('disable')->label('Disattiva')->requiresConfirmation()->visible(fn (TenantUser $record): bool => $record->active)->action(fn (TenantUser $record) => $record->update(['active' => false]))]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTenantUsers::route('/'), 'create' => CreateTenantUser::route('/create'), 'edit' => EditTenantUser::route('/{record}/edit')];
    }
}
