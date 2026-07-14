<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attachment_public_id', 'action', 'category', 'attachable_type', 'attachable_id', 'tenant_user_id', 'occurred_at', 'ip_address', 'user_agent', 'metadata'])]
class AttachmentEvent extends Model
{
    use BelongsToTenantDatabase;

    protected $connection = 'tenant';

    public function tenantUser(): BelongsTo
    {
        return $this->belongsTo(TenantUser::class);
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'metadata' => 'array'];
    }
}
