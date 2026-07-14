<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['public_id', 'attachable_type', 'attachable_id', 'category', 'title', 'description', 'disk', 'path', 'original_name', 'mime_type', 'extension', 'size_bytes', 'document_date', 'expires_at', 'is_confidential', 'is_operational', 'captured_at', 'latitude', 'longitude', 'uploaded_by_type', 'uploaded_by_id'])]
class Attachment extends Model
{
    use BelongsToTenantDatabase, HasPublicId, SoftDeletes;

    protected $connection = 'tenant';

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploadedBy(): MorphTo
    {
        return $this->morphTo();
    }

    public function isExpired(): bool
    {
        return $this->expires_at?->isBefore(today()) ?? false;
    }

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'document_date' => 'date',
            'expires_at' => 'date',
            'is_confidential' => 'boolean',
            'is_operational' => 'boolean',
            'captured_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }
}
