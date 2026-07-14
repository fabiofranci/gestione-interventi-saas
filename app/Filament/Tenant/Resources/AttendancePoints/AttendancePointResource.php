<?php

namespace App\Filament\Tenant\Resources\AttendancePoints;

use App\Filament\Tenant\Resources\AttendancePoints\Pages\CreateAttendancePoint;
use App\Filament\Tenant\Resources\AttendancePoints\Pages\EditAttendancePoint;
use App\Filament\Tenant\Resources\AttendancePoints\Pages\ListAttendancePoints;
use App\Models\AttendancePoint;
use App\Services\AttendancePointLifecycleService;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AttendancePointResource extends Resource
{
    protected static ?string $model = AttendancePoint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|\UnitEnum|null $navigationGroup = 'Timbrature';

    protected static ?string $navigationLabel = 'Punti di timbratura';

    protected static ?string $modelLabel = 'punto di timbratura';

    protected static ?string $pluralModelLabel = 'punti di timbratura';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([Select::make('site_id')->label('Cantiere')->relationship('site', 'name')->required()->searchable()->preload(), TextInput::make('name')->required(), Toggle::make('nfc_enabled')->default(true), Toggle::make('qr_enabled')->default(true), Toggle::make('require_gps')->default(true), TextInput::make('allowed_radius_meters')->numeric()->minValue(1)->label('Raggio personalizzato (m)'), Toggle::make('active')->default(true), Textarea::make('notes')->columnSpanFull()]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->searchable(), TextColumn::make('site.name')->label('Cantiere'), TextColumn::make('active')->label('Stato')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Attivo' : 'Inattivo')->color(fn (bool $state): string => $state ? 'success' : 'danger'), TextColumn::make('nfc_token_prefix')->label('Codice NFC'), TextColumn::make('qr_token_prefix')->label('Codice QR'), TextColumn::make('nfc_credential_status')->label('Credenziale NFC')->state(fn (AttendancePoint $record): string => $record->credentialStatus('nfc'))->badge()->formatStateUsing(fn (string $state): string => self::credentialStatusLabel($state))->color(fn (string $state): string => self::credentialStatusColor($state)), TextColumn::make('qr_credential_status')->label('Credenziale QR')->state(fn (AttendancePoint $record): string => $record->credentialStatus('qr'))->badge()->formatStateUsing(fn (string $state): string => self::credentialStatusLabel($state))->color(fn (string $state): string => self::credentialStatusColor($state)),
            IconColumn::make('nfc_enabled')->boolean()->label('NFC'), IconColumn::make('qr_enabled')->boolean()->label('QR'), TextColumn::make('nfc_last_used_at')->label('Ultima NFC')->dateTime('d/m/Y H:i'), TextColumn::make('qr_last_used_at')->label('Ultima QR')->dateTime('d/m/Y H:i'), TextColumn::make('scans_count')->counts('scans')->label('Scansioni'), TextColumn::make('records_count')->counts('records')->label('Timbrature'),
        ])->filters([TernaryFilter::make('active')->label('Stato')->trueLabel('Attivi')->falseLabel('Inattivi')])->recordActions([
            EditAction::make(),
            Action::make('credentials')->label('Genera mancanti')->action(function (AttendancePoint $record): void {
                $tokens = app(AttendancePointTokenService::class)->createCredentialsForPoint($record);
                self::notifyTokens($record, $tokens);
            }),
            Action::make('nfc')->label('Rigenera NFC')->requiresConfirmation()->modalDescription('Il codice precedente smetterà immediatamente di funzionare.')->action(function (AttendancePoint $record): void {
                self::notifyTokens($record, ['nfc_payload' => app(AttendancePointTokenService::class)->regenerateNfcPayload($record)]);
            }),
            Action::make('qr')->label('Rigenera QR')->requiresConfirmation()->modalDescription('Il codice precedente smetterà immediatamente di funzionare.')->action(function (AttendancePoint $record): void {
                self::notifyTokens($record, ['qr_payload' => app(AttendancePointTokenService::class)->regenerateQrPayload($record)]);
            }),
            Action::make('disable_nfc')->label('Disattiva NFC')->requiresConfirmation()->action(fn (AttendancePoint $record) => app(AttendancePointTokenService::class)->revokeNfc($record)),
            Action::make('disable_qr')->label('Disattiva QR')->requiresConfirmation()->action(fn (AttendancePoint $record) => app(AttendancePointTokenService::class)->revokeQr($record)),
            Action::make('deactivate')->label('Disattiva')->color('warning')->visible(fn (AttendancePoint $record): bool => $record->active)->requiresConfirmation()->action(function (AttendancePoint $record): void {
                app(AttendancePointLifecycleService::class)->deactivate($record);
                Notification::make()->title('Punto disattivato')->warning()->send();
            }),
            Action::make('reactivate')->label('Riattiva')->color('success')->visible(fn (AttendancePoint $record): bool => ! $record->active)->requiresConfirmation()->action(function (AttendancePoint $record): void {
                app(AttendancePointLifecycleService::class)->reactivate($record);
                Notification::make()->title('Punto riattivato')->success()->send();
            }),
            Action::make('delete_point')->label('Elimina')->color('danger')->requiresConfirmation()->action(function (AttendancePoint $record): void {
                $result = app(AttendancePointLifecycleService::class)->deleteOrDeactivate($record);
                Notification::make()->title($result === AttendancePointLifecycleService::DELETED ? 'Punto eliminato definitivamente' : 'Il punto è già stato utilizzato ed è stato disattivato per preservare lo storico')->color($result === AttendancePointLifecycleService::DELETED ? 'success' : 'warning')->send();
            }),
            Action::make('show_qr')->label('Visualizza QR')->url(fn (AttendancePoint $record): string => route('attendance-point.qr', ['point' => $record]))->openUrlInNewTab(),
            Action::make('png')->label('Scarica PNG')->url(fn (AttendancePoint $record): string => route('attendance-point.qr.png', ['point' => $record])),
            Action::make('label')->label('Stampa etichetta')->url(fn (AttendancePoint $record): string => route('attendance-point.label', ['point' => $record]))->openUrlInNewTab(),
        ]);
    }

    private static function notifyTokens(AttendancePoint $point, array $tokens): void
    {
        $lines = [];
        foreach (['nfc', 'qr'] as $type) {
            $payload = $tokens[$type.'_payload'] ?? (($token = $tokens[$type.'_token'] ?? null) ? 'GI1:'.($type === 'nfc' ? 'N' : 'Q').':'.$token : null);
            if ($payload) {
                $lines[] = strtoupper($type).' ('.strlen($payload).' byte): '.$payload;
            }
        }
        $message = $lines ? implode("\n", $lines) : ($point->credentialStatus('qr') === 'regenerate' || $point->credentialStatus('nfc') === 'regenerate' ? 'Una credenziale legacy conserva soltanto l’hash: usa la rigenerazione esplicita.' : 'Credenziali già presenti.');
        Notification::make()->title('Credenziali salvate in forma cifrata')->body($message)->persistent()->success()->send();
    }

    private static function credentialStatusLabel(string $status): string
    {
        return match ($status) {
            'available' => 'Disponibile',
            'regenerate' => 'Da rigenerare',
            'revoked' => 'Revocata',
            'inactive' => 'Punto inattivo',
        };
    }

    private static function credentialStatusColor(string $status): string
    {
        return match ($status) {
            'available' => 'success',
            'regenerate' => 'warning',
            'revoked', 'inactive' => 'danger',
        };
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendancePoints::route('/'), 'create' => CreateAttendancePoint::route('/create'), 'edit' => EditAttendancePoint::route('/{record}/edit')];
    }
}
