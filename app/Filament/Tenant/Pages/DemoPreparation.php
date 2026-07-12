<?php

namespace App\Filament\Tenant\Pages;

use App\Filament\Tenant\Resources\AttendancePoints\AttendancePointResource;
use App\Filament\Tenant\Resources\Clients\ClientResource;
use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Filament\Tenant\Resources\Operators\OperatorResource;
use App\Filament\Tenant\Resources\Sites\SiteResource;
use App\Models\AttendancePoint;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Operator;
use App\Models\Site;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class DemoPreparation extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Configurazione';

    protected static ?string $navigationLabel = 'Preparazione demo';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.tenant.pages.demo-preparation';

    public function checklist(): array
    {
        return [
            $this->item('Almeno un operatore attivo', Operator::query()->active()->exists(), OperatorResource::getUrl('create')),
            $this->item('Operatore associato a utente', Operator::query()->active()->whereNotNull('tenant_user_id')->exists(), OperatorResource::getUrl('index')),
            $this->item('Almeno un cliente', Client::query()->exists(), ClientResource::getUrl('create')),
            $this->item('Almeno un cantiere attivo', Site::query()->active()->exists(), SiteResource::getUrl('create')),
            $this->item('Coordinate cantiere presenti', Site::query()->active()->whereNotNull('latitude')->whereNotNull('longitude')->exists(), SiteResource::getUrl('index')),
            $this->item('Almeno un punto NFC', AttendancePoint::query()->active()->where('nfc_enabled', true)->exists(), AttendancePointResource::getUrl('create')),
            $this->item('Almeno un payload NFC', AttendancePoint::query()->whereNotNull('nfc_token_hash')->exists(), AttendancePointResource::getUrl('index')),
            $this->item('Almeno un payload QR', AttendancePoint::query()->whereNotNull('qr_token_hash')->exists(), AttendancePointResource::getUrl('index')),
            $this->item('Almeno un intervento oggi', Intervention::query()->today()->exists(), InterventionResource::getUrl('create')),
            $this->item('Operatore con intervento oggi', Intervention::query()->today()->whereNotNull('operator_id')->exists(), InterventionResource::getUrl('index')),
        ];
    }

    private function item(string $label, bool $complete, string $url): array
    {
        return compact('label', 'complete', 'url');
    }
}
