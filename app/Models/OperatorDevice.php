<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['public_id', 'operator_id', 'device_token_hash', 'display_name', 'browser', 'operating_system', 'first_seen_at', 'last_seen_at', 'last_online_authenticated_at', 'approved_at', 'revoked_at'])]
class OperatorDevice extends Model
{
    use BelongsToTenantDatabase, HasPublicId;

    protected $connection = 'tenant';

    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'last_online_authenticated_at' => 'datetime', 'approved_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
