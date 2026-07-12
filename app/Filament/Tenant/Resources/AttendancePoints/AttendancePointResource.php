<?php

namespace App\Filament\Tenant\Resources\AttendancePoints;

use App\Filament\Tenant\Resources\AttendancePoints\Pages\CreateAttendancePoint;
use App\Filament\Tenant\Resources\AttendancePoints\Pages\EditAttendancePoint;
use App\Filament\Tenant\Resources\AttendancePoints\Pages\ListAttendancePoints;
use App\Models\AttendancePoint;
use App\Services\AttendancePointTokenService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AttendancePointResource extends Resource
{
    protected static ?string $model = AttendancePoint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|\UnitEnum|null $navigationGroup = 'Timbrature';

    protected static ?string $navigationLabel = 'Punti di timbratura';

    protected static ?string $modelLabel = 'punto di timbratura';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('site_id')->label('Cantiere')->relationship('site', 'name')->required()->searchable()->preload(), TextInput::make('name')->required(),
            Toggle::make('nfc_enabled')->default(true), Toggle::make('qr_enabled')->default(true), Toggle::make('require_gps')->default(true),
            TextInput::make('allowed_radius_meters')->numeric()->minValue(1)->label('Raggio personalizzato (m)'), Toggle::make('active')->default(true), Textarea::make('notes')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(), TextColumn::make('site.name')->label('Cantiere'), TextColumn::make('token_prefix')->label('Prefisso token'),
            IconColumn::make('nfc_enabled')->boolean()->label('NFC'), IconColumn::make('qr_enabled')->boolean()->label('QR'), IconColumn::make('active')->boolean()->label('Attivo'), TextColumn::make('last_used_at')->dateTime('d/m/Y H:i'),
        ])->recordActions([EditAction::make(), Action::make('regenerate')->label('Rigenera token')->requiresConfirmation()->action(function (AttendancePoint $record): void {
            $token = app(AttendancePointTokenService::class)->regenerate($record);
            Notification::make()->title('Nuovo token (visibile una sola volta)')->body($token)->persistent()->success()->send();
        }), Action::make('disable')->label('Disattiva')->requiresConfirmation()->action(fn (AttendancePoint $record) => $record->update(['active' => false]))]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendancePoints::route('/'), 'create' => CreateAttendancePoint::route('/create'), 'edit' => EditAttendancePoint::route('/{record}/edit')];
    }
}
