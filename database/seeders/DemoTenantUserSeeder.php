<?php

namespace Database\Seeders;

use App\Models\TenantUser;
use Illuminate\Database\Seeder;

class DemoTenantUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = 'admin@demo.gestione-interventi.it';
        $user = TenantUser::query()->where('email', $email)->first();
        $password = env('DEMO_TENANT_ADMIN_PASSWORD');

        if (($user === null) && blank($password)) {
            $this->command?->warn(
                'DEMO_TENANT_ADMIN_PASSWORD non impostata: usa tenant:make-user per creare l’amministratore demo.',
            );

            return;
        }

        $attributes = [
            'name' => 'Amministratore Demo',
            'is_admin' => true,
            'active' => true,
        ];

        if (filled($password)) {
            $attributes['password'] = $password;
        }

        TenantUser::query()->updateOrCreate(['email' => $email], $attributes);
    }
}
