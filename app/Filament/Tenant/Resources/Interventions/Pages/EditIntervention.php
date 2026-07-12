<?php

namespace App\Filament\Tenant\Resources\Interventions\Pages;

use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Models\Operator;
use App\Services\InterventionTeamService;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditIntervention extends EditRecord
{
    protected static string $resource = InterventionResource::class;

    private array $teamMemberIds = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['team_member_ids'] = $this->record->teamOperators()->wherePivot('is_leader', false)->pluck('operators.id')->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->teamMemberIds = $this->data['team_member_ids'] ?? [];
        unset($data['status'], $data['actual_start'], $data['actual_end'], $data['cancellation_reason'], $data['team_member_ids']);
        $data['updated_by'] = Filament::auth()->id();

        return $data;
    }

    protected function afterSave(): void
    {
        $leader = $this->record->operator_id ? Operator::query()->find($this->record->operator_id) : null;
        app(InterventionTeamService::class)->syncTeam($this->record, $leader, $this->teamMemberIds);
        if (app(InterventionTeamService::class)->validateOverlaps($this->record, $this->record->teamOperators->pluck('id')->all())) {
            Notification::make()->title('Sovrapposizione squadra')->body('Uno o più componenti hanno un altro intervento nello stesso intervallo. Il salvataggio è stato mantenuto per la demo.')->warning()->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Elimina'), RestoreAction::make()->label('Ripristina')];
    }
}
