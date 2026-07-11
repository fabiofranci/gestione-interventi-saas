<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Database\DatabaseManager;

class TenantManager
{
    private ?Tenant $tenant = null;

    public function __construct(private readonly DatabaseManager $database) {}

    public function initialize(Tenant $tenant): void
    {
        config(['database.connections.tenant.database' => $tenant->database_name]);
        $this->database->purge('tenant');
        $this->database->reconnect('tenant');

        $this->tenant = $tenant;
    }

    public function current(): ?Tenant
    {
        return $this->tenant;
    }

    public function hasCurrent(): bool
    {
        return $this->tenant !== null;
    }

    public function forget(): void
    {
        $this->database->purge('tenant');
        config(['database.connections.tenant.database' => null]);

        $this->tenant = null;
    }
}
