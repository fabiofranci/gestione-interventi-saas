<?php

namespace App\Models\Concerns;

use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

trait BelongsToTenantDatabase
{
    protected static function bootBelongsToTenantDatabase(): void
    {
        static::addGlobalScope('initialized_tenant', function (Builder $builder): void {
            if (! app(TenantManager::class)->hasCurrent()) {
                throw new LogicException('La connessione tenant non è stata inizializzata.');
            }
        });
    }
}
