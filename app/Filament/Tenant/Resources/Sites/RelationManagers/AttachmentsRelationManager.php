<?php

namespace App\Filament\Tenant\Resources\Sites\RelationManagers;

use App\Filament\Tenant\RelationManagers\AttachmentsRelationManager as BaseAttachmentsRelationManager;
use App\Support\AttachmentCategories;

class AttachmentsRelationManager extends BaseAttachmentsRelationManager
{
    protected static ?string $title = 'Allegati';

    protected function categories(): array
    {
        return AttachmentCategories::SITE;
    }

    protected function supportsOperationalFlag(): bool
    {
        return true;
    }
}
