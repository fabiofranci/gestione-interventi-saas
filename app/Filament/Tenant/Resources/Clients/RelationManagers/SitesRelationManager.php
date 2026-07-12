<?php

namespace App\Filament\Tenant\Resources\Clients\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SitesRelationManager extends RelationManager
{
    protected static string $relationship = 'sites';

    protected static ?string $title = 'Cantieri';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Anagrafica')->schema([
                TextInput::make('name')->label('Nome')->required(),
                TextInput::make('address')->label('Indirizzo')->required(),
                TextInput::make('city')->label('Città'),
                TextInput::make('postal_code')->label('CAP'),
                TextInput::make('province')->label('Provincia')->maxLength(5),
                TextInput::make('contact_name')->label('Referente'),
                TextInput::make('contact_phone')->label('Telefono referente')->tel(),
            ])->columns(2),
            Section::make('Coordinate e regole di timbratura')->schema([
                TextInput::make('latitude')->label('Latitudine')->numeric()->minValue(-90)->maxValue(90),
                TextInput::make('longitude')->label('Longitudine')->numeric()->minValue(-180)->maxValue(180),
                TextInput::make('allowed_radius_meters')->label('Raggio consentito (metri)')->numeric()->required()->minValue(10)->maxValue(5000)->default(150),
                Toggle::make('require_gps')->label('Richiedi GPS')->default(true),
                Toggle::make('allow_nfc')->label('Consenti NFC')->default(true),
                Toggle::make('allow_qr')->label('Consenti QR')->default(true),
                Toggle::make('active')->label('Attivo')->default(true),
                Textarea::make('access_instructions')->label('Istruzioni di accesso')->columnSpanFull(),
                Textarea::make('notes')->label('Note')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(),
                TextColumn::make('full_address')->label('Indirizzo completo'),
                TextColumn::make('allowed_radius_meters')->label('Raggio')->suffix(' m'),
                IconColumn::make('require_gps')->label('GPS')->boolean(),
                IconColumn::make('allow_nfc')->label('NFC')->boolean(),
                IconColumn::make('allow_qr')->label('QR')->boolean(),
                IconColumn::make('active')->label('Attivo')->boolean(),
            ])
            ->filters([TrashedFilter::make()->label('Eliminati')])
            ->headerActions([CreateAction::make()->label('Nuovo cantiere')])
            ->recordActions([
                EditAction::make()->label('Modifica'),
                DeleteAction::make()->label('Elimina'),
                RestoreAction::make()->label('Ripristina'),
            ]);
    }
}
