<?php

namespace App\Filament\Tenant\Pages;

use App\Enums\InterventionStatus;
use App\Filament\Tenant\Resources\Interventions\InterventionResource;
use App\Models\Client;
use App\Models\Operator;
use App\Models\Site;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class CalendarioInterventi extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|\UnitEnum|null $navigationGroup = 'Operatività';

    protected static ?string $navigationLabel = 'Calendario';

    protected static ?string $title = 'Calendario interventi';

    protected static ?string $slug = 'calendario';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.tenant.pages.calendario-interventi';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'calendarConfig' => [
                'feedUrl' => route('calendar.interventions.index'),
                'updateUrlTemplate' => route('calendar.interventions.update', ['publicId' => '__PUBLIC_ID__']),
                'createUrl' => InterventionResource::getUrl('create', panel: 'tenant'),
                'filters' => [
                    'operators' => Operator::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn (Operator $operator): array => ['value' => $operator->id, 'label' => $operator->name])->values(),
                    'sites' => Site::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn (Site $site): array => ['value' => $site->id, 'label' => $site->name])->values(),
                    'clients' => Client::query()->active()->orderBy('company_name')->get(['id', 'company_name'])->map(fn (Client $client): array => ['value' => $client->id, 'label' => $client->company_name])->values(),
                    'statuses' => collect(InterventionStatus::cases())->map(fn (InterventionStatus $status): array => ['value' => $status->value, 'label' => $status->label()])->values(),
                ],
                'legend' => collect(InterventionStatus::cases())->map(fn (InterventionStatus $status): array => ['label' => $status->label(), 'color' => $status->calendarColors()['background']])->values(),
            ],
        ];
    }
}
