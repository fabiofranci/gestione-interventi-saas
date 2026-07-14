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

    private bool $recurrenceRelevantChange = false;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['team_member_ids'] = $this->record->teamOperators()->wherePivot('is_leader', false)->pluck('operators.id')->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->teamMemberIds = $this->data['team_member_ids'] ?? [];
        $candidate = clone $this->record;
        $candidate->fill($data);
        $this->recurrenceRelevantChange = (bool) $this->record->recurring_series_id && $candidate->isDirty(['title', 'site_id', 'operator_id', 'scheduled_start', 'scheduled_end']);
        $currentMembers = $this->record->teamOperators()->wherePivot('is_leader', false)->pluck('operators.id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
        $newMembers = collect($this->teamMemberIds)->map(fn ($id): int => (int) $id)->sort()->values()->all();
        $this->recurrenceRelevantChange = $this->recurrenceRelevantChange || ((bool) $this->record->recurring_series_id && $currentMembers !== $newMembers);
        unset($data['status'], $data['actual_start'], $data['actual_end'], $data['first_started_at'], $data['last_ended_at'], $data['cancellation_reason'], $data['team_member_ids']);
        if ($this->recurrenceRelevantChange) {
            $data['is_recurrence_exception'] = true;
        }
        $data['updated_by'] = Filament::auth()->id();

        return $data;
    }

    protected function afterSave(): void
    {
        $leader = $this->record->operator_id ? Operator::query()->find($this->record->operator_id) : null;
        app(InterventionTeamService::class)->syncTeam($this->record, $leader, $this->teamMemberIds);
        if ($this->recurrenceRelevantChange) {
            $this->record->update(['is_recurrence_exception' => true]);
        }
        if (app(InterventionTeamService::class)->validateOverlaps($this->record, $this->record->teamOperators->pluck('id')->all())) {
            Notification::make()->title('Sovrapposizione squadra')->body('Uno o più componenti hanno un altro intervento nello stesso intervallo. Il salvataggio è stato mantenuto per la demo.')->warning()->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Elimina'), RestoreAction::make()->label('Ripristina')];
    }
}
