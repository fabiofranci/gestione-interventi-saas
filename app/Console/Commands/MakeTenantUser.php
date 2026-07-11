<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class MakeTenantUser extends Command
{
    protected $signature = 'tenant:make-user {tenant : Slug del tenant}';

    protected $description = 'Crea un amministratore nel database del tenant';

    public function handle(TenantManager $tenantManager): int
    {
        $slug = $this->argument('tenant');
        $tenant = Tenant::query()->where('slug', $slug)->first();

        if ($tenant === null) {
            $this->error("Tenant [{$slug}] non trovato.");

            return self::FAILURE;
        }

        try {
            $tenantManager->initialize($tenant);

            $name = $this->askUntilValid('Nome', ['required', 'string', 'max:255']);
            $email = strtolower($this->askUntilValid('Email', ['required', 'email', 'max:255']));

            if (TenantUser::query()->where('email', $email)->exists()) {
                $this->error("Un utente con email [{$email}] esiste già nel tenant.");

                return self::FAILURE;
            }

            $password = $this->secretUntilValid('Password', ['required', 'string', 'min:8']);

            TenantUser::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'is_admin' => true,
                'active' => true,
            ]);

            $this->info("Amministratore [{$email}] creato per il tenant [{$slug}].");

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error("Creazione utente non riuscita: {$exception->getMessage()}");

            return self::FAILURE;
        } finally {
            $tenantManager->forget();
        }
    }

    /**
     * @param  array<int, string>  $rules
     */
    private function askUntilValid(string $question, array $rules): string
    {
        do {
            $answer = (string) $this->ask($question);
            $validator = Validator::make(['answer' => $answer], ['answer' => $rules]);

            if ($validator->fails()) {
                $this->error($validator->errors()->first('answer'));
            }
        } while ($validator->fails());

        return $answer;
    }

    /**
     * @param  array<int, string>  $rules
     */
    private function secretUntilValid(string $question, array $rules): string
    {
        do {
            $answer = (string) $this->secret($question);
            $validator = Validator::make(['answer' => $answer], ['answer' => $rules]);

            if ($validator->fails()) {
                $this->error($validator->errors()->first('answer'));
            }
        } while ($validator->fails());

        return $answer;
    }
}
