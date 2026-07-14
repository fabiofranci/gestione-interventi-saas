<?php

namespace App\Filament\Tenant\Resources\Sites\RelationManagers;

use App\Models\AttendancePoint;
use App\Services\AttendancePointLifecycleService;
use App\Services\AttendancePointTokenService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AttendancePointsRelationManager extends RelationManager
{
    protected static string $relationship = 'attendancePoints';

    protected static ?string $title = 'Punti di timbratura';

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nome'),
            TextColumn::make('active')->label('Stato')->badge()->formatStateUsing(fn (bool $state): string => $state ? 'Attivo' : 'Inattivo')->color(fn (bool $state): string => $state ? 'success' : 'danger'),
            IconColumn::make('nfc_enabled')->label('NFC')->boolean(),
            IconColumn::make('qr_enabled')->label('QR')->boolean(),
            TextColumn::make('nfc_credential_status')->label('Credenziale NFC')->state(fn (AttendancePoint $record): string => $record->credentialStatus('nfc'))->badge()->formatStateUsing(fn (string $state): string => $this->credentialStatusLabel($state))->color(fn (string $state): string => $this->credentialStatusColor($state)),
            TextColumn::make('qr_credential_status')->label('Credenziale QR')->state(fn (AttendancePoint $record): string => $record->credentialStatus('qr'))->badge()->formatStateUsing(fn (string $state): string => $this->credentialStatusLabel($state))->color(fn (string $state): string => $this->credentialStatusColor($state)),
            TextColumn::make('nfc_last_used_at')->label('Ultima NFC')->dateTime('d/m/Y H:i'),
            TextColumn::make('qr_last_used_at')->label('Ultima QR')->dateTime('d/m/Y H:i'),
            TextColumn::make('scans_count')->counts('scans')->label('Scansioni'),
            TextColumn::make('records_count')->counts('records')->label('Timbrature'),
        ])
            ->filters([TernaryFilter::make('active')->label('Stato')->trueLabel('Attivi')->falseLabel('Inattivi')])
            ->headerActions([Action::make('create_point')->label('Crea punto di timbratura')->schema([TextInput::make('name')->label('Nome')->required()->default('Ingresso principale'), Toggle::make('nfc_enabled')->label('Abilita NFC')->default(true), Toggle::make('qr_enabled')->label('Abilita QR')->default(true), Toggle::make('require_gps')->label('Richiedi GPS')->default(true), TextInput::make('allowed_radius_meters')->label('Raggio specifico (m)')->numeric()->minValue(10)])->action(function (array $data): void {
                $result = app(AttendancePointTokenService::class)->createForSite($this->getOwnerRecord(), $data);
                $this->notifyPayloads($result['point'], $result['nfc_payload'], $result['qr_payload']);
            })])
            ->recordActions([
                Action::make('nfc')->label('Rigenera NFC')->requiresConfirmation()->modalDescription('Il codice precedente smetterà immediatamente di funzionare.')->action(fn (AttendancePoint $record) => $this->notifyPayloads($record, app(AttendancePointTokenService::class)->regenerateNfcPayload($record), null)),
                Action::make('qr')->label('Rigenera QR')->requiresConfirmation()->modalDescription('Il codice precedente smetterà immediatamente di funzionare.')->action(fn (AttendancePoint $record) => $this->notifyPayloads($record, null, app(AttendancePointTokenService::class)->regenerateQrPayload($record))),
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
                Action::make('delete_point')->label('Elimina')->color('danger')->requiresConfirmation()->modalDescription('Il punto sarà eliminato definitivamente solo se non è mai stato utilizzato. In caso contrario verrà disattivato per preservare lo storico.')->action(function (AttendancePoint $record): void {
                    $result = app(AttendancePointLifecycleService::class)->deleteOrDeactivate($record);
                    Notification::make()
                        ->title($result === AttendancePointLifecycleService::DELETED ? 'Punto eliminato definitivamente' : 'Il punto è già stato utilizzato ed è stato disattivato per preservare lo storico')
                        ->color($result === AttendancePointLifecycleService::DELETED ? 'success' : 'warning')
                        ->send();
                }),
                Action::make('show_qr')->label('Visualizza QR')->url(fn (AttendancePoint $record): string => route('attendance-point.qr', ['point' => $record]))->openUrlInNewTab(),
                Action::make('png')->label('PNG')->url(fn (AttendancePoint $record): string => route('attendance-point.qr.png', ['point' => $record])),
                Action::make('label')->label('Stampa etichetta')->url(fn (AttendancePoint $record): string => route('attendance-point.label', ['point' => $record]))->openUrlInNewTab(),
            ]);
    }

    private function notifyPayloads(AttendancePoint $point, ?string $nfc, ?string $qr): void
    {
        Notification::make()->title('Credenziali generate e salvate in forma cifrata')->body(collect([$nfc ? 'NFC: '.$nfc : null, $qr ? 'QR: '.$qr : null])->filter()->implode("\n"))->persistent()->success()->send();
    }

    private function credentialStatusLabel(string $status): string
    {
        return match ($status) {
            'available' => 'Disponibile',
            'regenerate' => 'Da rigenerare',
            'revoked' => 'Revocata',
            'inactive' => 'Punto inattivo',
        };
    }

    private function credentialStatusColor(string $status): string
    {
        return match ($status) {
            'available' => 'success',
            'regenerate' => 'warning',
            'revoked', 'inactive' => 'danger',
        };
    }
}
