<?php

namespace App\Filament\Tenant\Resources\Operators\Pages;

use App\Filament\Tenant\Resources\Operators\OperatorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateOperator extends CreateRecord
{
    protected static string $resource = OperatorResource::class;
}
