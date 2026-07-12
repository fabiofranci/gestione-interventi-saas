<?php

namespace App\Filament\Tenant\Resources\Interventions\Pages;

use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Models\Operator;
use App\Services\InterventionTeamService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateIntervention extends CreateRecord
{
    protected static string $resource = InterventionResource::class;

    private array $teamMemberIds = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->teamMemberIds = $this->data['team_member_ids'] ?? [];
        unset($data['status'], $data['actual_start'], $data['actual_end'], $data['cancellation_reason'], $data['team_member_ids']);
        $data['created_by'] = Filament::auth()->id();
        $data['updated_by'] = Filament::auth()->id();

        return $data;
    }

    protected function afterCreate(): void
    {
        $leader = $this->record->operator_id ? Operator::query()->find($this->record->operator_id) : null;
        app(InterventionTeamService::class)->syncTeam($this->record, $leader, $this->teamMemberIds);
        if (app(InterventionTeamService::class)->validateOverlaps($this->record, $this->record->teamOperators->pluck('id')->all())) {
            Notification::make()->title('Sovrapposizione squadra')->body('Uno o più componenti hanno un altro intervento nello stesso intervallo. Il salvataggio è stato mantenuto per la demo.')->warning()->persistent()->send();
        }
    }
}
