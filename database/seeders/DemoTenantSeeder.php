<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        Tenant::query()->updateOrCreate(
            ['slug' => 'modo-service-demo'],
            [
                'name' => 'Modo Service Demo',
                'database_name' => 'gestione_interventi_tenant_demo',
                'status' => 'active',
                'is_demo' => true,
            ],
        );
    }
}
