<?php

namespace App\Filament\Tenant\Widgets;

use App\Enums\InterventionStatus;
use App\Models\Intervention;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InterventionStatsWidget extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Interventi di oggi', Intervention::query()->today()->count()),
            Stat::make('In corso', Intervention::query()->status(InterventionStatus::InProgress)->count())->color('warning'),
            Stat::make('Completati oggi', Intervention::query()->status(InterventionStatus::Completed)->whereDate('actual_end', today())->count())->color('success'),
            Stat::make('Non assegnati', Intervention::query()->active()->whereNull('operator_id')->count())->color('gray'),
            Stat::make('In ritardo', Intervention::query()->overdue()->count())->color('danger'),
        ];
    }
}
