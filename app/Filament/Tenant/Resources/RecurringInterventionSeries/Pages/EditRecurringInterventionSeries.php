<?php

namespace App\Filament\Tenant\Resources\RecurringInterventionSeries\Pages;

use App\Filament\Tenant\Resources\RecurringInterventionSeries\RecurringInterventionSeriesResource;
use App\Models\Operator;
use App\Services\RecurringInterventionGeneratorService;
use App\Services\RecurringInterventionOccurrenceService;
use App\Services\RecurringInterventionTeamService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditRecurringInterventionSeries extends EditRecord
{
    protected static string $resource = RecurringInterventionSeriesResource::class;

    private array $members = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['default_team_member_ids'] = $this->record->defaultOperators()->wherePivot('is_leader', false)->pluck('operators.id')->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->members = $this->data['default_team_member_ids'] ?? [];
        unset($data['default_team_member_ids']);

        return $data;
    }

    protected function afterSave(): void
    {
        $leader = $this->record->default_leader_operator_id ? Operator::query()->find($this->record->default_leader_operator_id) : null;
        app(RecurringInterventionTeamService::class)->sync($this->record, $leader, $this->members);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')->label('Genera interventi ora')->requiresConfirmation()->action(function (): void {
                $result = app(RecurringInterventionGeneratorService::class)->generate($this->record);
                Notification::make()->title('Generazione completata')->body("Creati: {$result['created']} · Già esistenti: {$result['skipped']} · Ignorati: {$result['ignored']} · Errori: ".count($result['errors']))->success()->send();
            }),
            Action::make('update_future')->label('Aggiorna occorrenze future non modificate')->requiresConfirmation()->action(function (): void {
                $count = app(RecurringInterventionOccurrenceService::class)->updateFutureUnmodified($this->record);
                Notification::make()->title("Occorrenze aggiornate: {$count}")->success()->send();
            }),
            Action::make('cancel_future')->label('Annulla occorrenze future non modificate')->color('danger')->requiresConfirmation()->modalDescription('Le occorrenze future non completate e non modificate saranno annullate, senza essere eliminate.')->action(function (): void {
                $count = app(RecurringInterventionOccurrenceService::class)->cancelFutureUnmodified($this->record);
                Notification::make()->title("Occorrenze annullate: {$count}")->warning()->send();
            }),
        ];
    }
}
