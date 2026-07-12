<?php

namespace App\Filament\Tenant\Resources\Interventions\Pages;

use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Models\Intervention;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditIntervention extends EditRecord
{
    protected static string $resource = InterventionResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['status'], $data['actual_start'], $data['actual_end'], $data['cancellation_reason']);
        $data['updated_by'] = Filament::auth()->id();

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->record->operator_id && Intervention::query()->whereKeyNot($this->record->id)->where('operator_id', $this->record->operator_id)->where('scheduled_start', '<', $this->record->scheduled_end)->where('scheduled_end', '>', $this->record->scheduled_start)->exists()) {
            Notification::make()->title('Sovrapposizione operatore')->body('Esiste un altro intervento assegnato nello stesso intervallo. Il salvataggio è stato mantenuto per la demo.')->warning()->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Elimina'), RestoreAction::make()->label('Ripristina')];
    }
}
