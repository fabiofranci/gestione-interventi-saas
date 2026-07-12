<?php

namespace App\Filament\Tenant\Resources\Sites\Pages;

use App\Filament\Tenant\Resources\Sites\SiteResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSite extends CreateRecord
{
    protected static string $resource = SiteResource::class;
}
