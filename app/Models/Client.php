<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenantDatabase;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

#[Fillable(['company_name', 'vat_number', 'fiscal_code', 'contact_name', 'email', 'phone', 'pec', 'sdi_code', 'notes', 'active'])]
class Client extends Model
{
    use BelongsToTenantDatabase, SoftDeletes;

    protected $connection = 'tenant';

    protected static function booted(): void
    {
        static::deleting(function (Client $client): void {
            if (! $client->isForceDeleting() && $client->sites()->exists()) {
                throw new LogicException('Non è possibile eliminare un cliente con cantieri associati.');
            }
        });
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function recurringInterventionSeries(): HasMany
    {
        return $this->hasMany(RecurringInterventionSeries::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
