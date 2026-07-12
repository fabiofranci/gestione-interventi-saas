<?php

namespace App\Filament\Tenant\Resources\Sites\RelationManagers;

use App\Models\AttendancePoint;
use App\Services\AttendancePointTokenService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AttendancePointsRelationManager extends RelationManager
{
    protected static string $relationship = 'attendancePoints';

    protected static ?string $title = 'Punti di timbratura';

    public function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label('Nome'), IconColumn::make('nfc_enabled')->label('NFC')->boolean(), IconColumn::make('qr_enabled')->label('QR')->boolean(), TextColumn::make('nfc_last_used_at')->label('Ultima NFC')->dateTime('d/m/Y H:i'), TextColumn::make('qr_last_used_at')->label('Ultima QR')->dateTime('d/m/Y H:i'), TextColumn::make('scans_count')->counts('scans')->label('Scansioni'), TextColumn::make('records_count')->counts('records')->label('Timbrature')])
            ->headerActions([Action::make('create_point')->label('Crea punto di timbratura')->schema([TextInput::make('name')->label('Nome')->required()->default('Ingresso principale'), Toggle::make('nfc_enabled')->label('Abilita NFC')->default(true), Toggle::make('qr_enabled')->label('Abilita QR')->default(true), Toggle::make('require_gps')->label('Richiedi GPS')->default(true), TextInput::make('allowed_radius_meters')->label('Raggio specifico (m)')->numeric()->minValue(10)])->action(function (array $data): void {
                $result = app(AttendancePointTokenService::class)->createForSite($this->getOwnerRecord(), $data);
                $this->notifyPayloads($result['point'], $result['nfc_payload'], $result['qr_payload']);
            })])
            ->recordActions([
                Action::make('nfc')->label('Rigenera NFC')->requiresConfirmation()->action(fn (AttendancePoint $record) => $this->notifyPayloads($record, app(AttendancePointTokenService::class)->regenerateNfcPayload($record), null)),
                Action::make('qr')->label('Rigenera QR')->requiresConfirmation()->action(fn (AttendancePoint $record) => $this->notifyPayloads($record, null, app(AttendancePointTokenService::class)->regenerateQrPayload($record))),
                Action::make('disable_nfc')->label('Disattiva NFC')->requiresConfirmation()->action(fn (AttendancePoint $record) => $record->update(['nfc_enabled' => false])),
                Action::make('disable_qr')->label('Disattiva QR')->requiresConfirmation()->action(fn (AttendancePoint $record) => $record->update(['qr_enabled' => false])),
                Action::make('show_qr')->label('Visualizza QR')->url(fn (AttendancePoint $record): string => route('attendance-point.qr', ['point' => $record]))->openUrlInNewTab(),
                Action::make('png')->label('PNG')->url(fn (AttendancePoint $record): string => route('attendance-point.qr.png', ['point' => $record])),
                Action::make('label')->label('Targhetta')->url(fn (AttendancePoint $record): string => route('attendance-point.label', ['point' => $record]))->openUrlInNewTab(),
            ]);
    }

    private function notifyPayloads(AttendancePoint $point, ?string $nfc, ?string $qr): void
    {
        if ($qr) {
            session()->put("attendance_plain_qr.{$point->id}", app(AttendancePointTokenService::class)->parsePayload($qr)['code']);
        }
        Notification::make()->title('Payload visibili una sola volta')->body(collect([$nfc ? 'NFC: '.$nfc : null, $qr ? 'QR: '.$qr : null])->filter()->implode("\n"))->persistent()->success()->send();
    }
}
