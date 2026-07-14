<?php

namespace App\Filament\Tenant\Resources\RecurringInterventionSeries\Pages;

use App\Filament\Tenant\Resources\RecurringInterventionSeries\RecurringInterventionSeriesResource;
use App\Models\Operator;
use App\Services\RecurringInterventionTeamService;
use Filament\Resources\Pages\CreateRecord;

class CreateRecurringInterventionSeries extends CreateRecord
{
    protected static string $resource = RecurringInterventionSeriesResource::class;

    private array $members = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->members = $this->data['default_team_member_ids'] ?? [];
        unset($data['default_team_member_ids']);

        return $data;
    }

    protected function afterCreate(): void
    {
        $leader = $this->record->default_leader_operator_id ? Operator::query()->find($this->record->default_leader_operator_id) : null;
        app(RecurringInterventionTeamService::class)->sync($this->record, $leader, $this->members);
    }
}
