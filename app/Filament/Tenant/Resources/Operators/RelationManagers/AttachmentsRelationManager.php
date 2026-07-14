<?php

namespace App\Filament\Tenant\Resources\Operators\RelationManagers;

use App\Filament\Tenant\RelationManagers\AttachmentsRelationManager as BaseAttachmentsRelationManager;
use App\Support\AttachmentCategories;

class AttachmentsRelationManager extends BaseAttachmentsRelationManager
{
    protected static ?string $title = 'Documenti';

    protected function categories(): array
    {
        return AttachmentCategories::OPERATOR;
    }
}
