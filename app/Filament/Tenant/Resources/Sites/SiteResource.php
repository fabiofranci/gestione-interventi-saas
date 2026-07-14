<?php

namespace App\Filament\Tenant\Resources\Sites;

use App\Filament\Tenant\Resources\Sites\Pages\CreateSite;
use App\Filament\Tenant\Resources\Sites\Pages\EditSite;
use App\Filament\Tenant\Resources\Sites\Pages\ListSites;
use App\Filament\Tenant\Resources\Sites\RelationManagers\AttachmentsRelationManager;
use App\Filament\Tenant\Resources\Sites\RelationManagers\AttendancePointsRelationManager;
use App\Filament\Tenant\Resources\Sites\RelationManagers\InterventionsRelationManager;
use App\Models\Site;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SiteResource extends Resource
{
    protected static ?string $model = Site::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Anagrafiche';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Cantieri';

    protected static ?string $modelLabel = 'cantiere';

    protected static ?string $pluralModelLabel = 'cantieri';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Anagrafica')->schema([
                    Select::make('client_id')->label('Cliente')->relationship('client', 'company_name')->required()->searchable()->preload(),
                    TextInput::make('name')->label('Nome')->required(),
                    TextInput::make('address')->label('Indirizzo')->required(),
                    TextInput::make('city')->label('Città'),
                    TextInput::make('postal_code')->label('CAP'),
                    TextInput::make('province')->label('Provincia')->maxLength(5),
                    TextInput::make('contact_name')->label('Referente'),
                    TextInput::make('contact_phone')->label('Telefono referente')->tel(),
                ])->columns(2),
                Section::make('Geolocalizzazione')->schema([
                    TextInput::make('latitude')->label('Latitudine')->numeric()->minValue(-90)->maxValue(90),
                    TextInput::make('longitude')->label('Longitudine')->numeric()->minValue(-180)->maxValue(180),
                    Hidden::make('coordinates_source'),
                    TextInput::make('allowed_radius_meters')->label('Raggio consentito (metri)')->numeric()->required()->minValue(10)->maxValue(5000)->default(150),
                    Toggle::make('require_gps')->label('Richiedi GPS')->default(true),
                ])->columns(2),
                Section::make('Posizione del cantiere')->description('Mappa OpenStreetMap, geocodifica e verifica coordinate.')->schema([
                    View::make('filament.tenant.resources.sites.site-map')->viewData(fn (Get $get): array => [
                        'mapLatitude' => $get('latitude'),
                        'mapLongitude' => $get('longitude'),
                        'mapRadius' => $get('allowed_radius_meters'),
                    ]),
                ])->columnSpanFull(),
                Section::make('Timbrature')->schema([
                    Toggle::make('allow_nfc')->label('Consenti NFC')->default(true),
                    Toggle::make('allow_qr')->label('Consenti QR')->default(true),
                ])->columns(2),
                Section::make('Informazioni operative')->schema([
                    Textarea::make('operational_notes')->label('Note operative'),
                    Textarea::make('access_instructions')->label('Istruzioni di accesso'),
                    TextInput::make('access_contact_name')->label('Referente accesso'),
                    TextInput::make('access_contact_phone')->label('Telefono accesso')->tel(),
                    Textarea::make('opening_hours')->label('Orari di accesso'),
                    Toggle::make('keys_required')->label('Chiavi richieste')->live(),
                    Textarea::make('keys_instructions')->label('Istruzioni chiavi')->visible(fn (Get $get): bool => (bool) $get('keys_required')),
                    Textarea::make('hazards_notes')->label('Rischi e avvertenze'),
                ])->columns(2),
                Section::make('Note')->schema([
                    Textarea::make('notes')->label('Note'),
                    Toggle::make('active')->label('Attivo')->default(true),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable(),
                TextColumn::make('client.company_name')->label('Cliente')->searchable()->sortable(),
                TextColumn::make('address')->label('Indirizzo')->searchable(),
                TextColumn::make('city')->label('Città')->searchable(),
                TextColumn::make('allowed_radius_meters')->label('Raggio')->suffix(' m'),
                IconColumn::make('require_gps')->label('GPS')->boolean(),
                IconColumn::make('allow_nfc')->label('NFC')->boolean(),
                IconColumn::make('allow_qr')->label('QR')->boolean(),
                IconColumn::make('active')->label('Attivo')->boolean(),
            ])
            ->filters([
                TrashedFilter::make()->label('Eliminati'),
                SelectFilter::make('client_id')->label('Cliente')->relationship('client', 'company_name')->searchable()->preload(),
                TernaryFilter::make('require_gps')->label('GPS'),
                TernaryFilter::make('allow_nfc')->label('NFC'),
                TernaryFilter::make('allow_qr')->label('QR'),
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
            InterventionsRelationManager::class,
            AttendancePointsRelationManager::class,
            AttachmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSites::route('/'),
            'create' => CreateSite::route('/create'),
            'edit' => EditSite::route('/{record}/edit'),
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
