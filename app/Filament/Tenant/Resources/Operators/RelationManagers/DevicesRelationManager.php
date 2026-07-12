<?php

namespace App\Filament\Tenant\Resources\Operators\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DevicesRelationManager extends RelationManager
{
    protected static string $relationship = 'devices';

    protected static ?string $title = 'Dispositivi';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('display_name')->label('Nome')->placeholder('Browser'), TextColumn::make('browser')->label('Browser'), TextColumn::make('operating_system')->label('Sistema'), TextColumn::make('first_seen_at')->label('Prima attività')->dateTime('d/m/Y H:i'), TextColumn::make('last_seen_at')->label('Ultima attività')->dateTime('d/m/Y H:i'), IconColumn::make('approved_at')->label('Approvato')->boolean(), IconColumn::make('revoked_at')->label('Revocato')->boolean()])->defaultSort('last_seen_at', 'desc');
    }
}
