<?php

namespace App\Filament\Tenant\Resources\Clients;

use App\Filament\Tenant\Resources\Clients\Pages\CreateClient;
use App\Filament\Tenant\Resources\Clients\Pages\EditClient;
use App\Filament\Tenant\Resources\Clients\Pages\ListClients;
use App\Filament\Tenant\Resources\Clients\RelationManagers\SitesRelationManager;
use App\Models\Client;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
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

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Anagrafiche';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Clienti';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clienti';

    protected static ?string $recordTitleAttribute = 'company_name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('company_name')->label('Ragione sociale')->required()->maxLength(255),
                TextInput::make('vat_number')->label('Partita IVA')->maxLength(255),
                TextInput::make('fiscal_code')->label('Codice fiscale')->maxLength(255),
                TextInput::make('contact_name')->label('Referente')->maxLength(255),
                TextInput::make('email')->label('Email')->email(),
                TextInput::make('phone')->label('Telefono')->tel(),
                TextInput::make('pec')->label('PEC')->email(),
                TextInput::make('sdi_code')->label('Codice SDI')->maxLength(255),
                Toggle::make('active')->label('Attivo')->default(true),
                Textarea::make('notes')->label('Note')->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company_name')->label('Ragione sociale')->searchable(['company_name', 'fiscal_code', 'pec', 'sdi_code'])->sortable(),
                TextColumn::make('vat_number')->label('Partita IVA')->searchable(),
                TextColumn::make('contact_name')->label('Referente')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('phone')->label('Telefono')->searchable(),
                TextColumn::make('sites_count')->label('Cantieri')->counts('sites'),
                IconColumn::make('active')->label('Attivo')->boolean(),
                TextColumn::make('created_at')->label('Creato il')->dateTime('d/m/Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                TrashedFilter::make()->label('Eliminati'),
                TernaryFilter::make('active')->label('Stato')->trueLabel('Attivi')->falseLabel('Non attivi'),
            ])
            ->recordActions([
                EditAction::make()->label('Modifica'),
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
            SitesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClients::route('/'),
            'create' => CreateClient::route('/create'),
            'edit' => EditClient::route('/{record}/edit'),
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
