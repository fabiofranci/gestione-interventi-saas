<?php

namespace App\Filament\Tenant\Resources\RecurringInterventionSeries\Pages;

use App\Filament\Tenant\Resources\RecurringInterventionSeries\RecurringInterventionSeriesResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListRecurringInterventionSeries extends ListRecords
{
    protected static string $resource = RecurringInterventionSeriesResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nuova serie ricorrente')];
    }
}
