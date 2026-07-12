<?php

namespace App\Services;

use App\Models\Operator;
use App\Models\TenantUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantUserAccessService
{
    public function createOperatorAndAccess(array $userData, array $operatorData = []): Operator
    {
        $this->ensureEmailAvailable($userData['email']);

        return DB::connection('tenant')->transaction(function () use ($userData, $operatorData): Operator {
            $user = TenantUser::query()->create([...$userData, 'is_admin' => false]);

            return Operator::query()->create(array_merge([
                'tenant_user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'active' => $user->active,
            ], $operatorData));
        });
    }

    public function createAccessForOperator(Operator $operator, array $userData): TenantUser
    {
        if ($operator->tenant_user_id) {
            throw ValidationException::withMessages(['email' => 'Questo operatore dispone già di un accesso.']);
        }
        $this->ensureEmailAvailable($userData['email']);

        return DB::connection('tenant')->transaction(function () use ($operator, $userData): TenantUser {
            $user = TenantUser::query()->create([...$userData, 'is_admin' => false]);
            $operator->update(['tenant_user_id' => $user->id, 'email' => $user->email]);

            return $user;
        });
    }

    public function associate(Operator $operator, TenantUser $user): void
    {
        if ($user->operator()->whereKeyNot($operator->id)->exists()) {
            throw ValidationException::withMessages(['tenant_user_id' => 'Utente già associato a un altro operatore.']);
        }
        DB::connection('tenant')->transaction(fn () => $operator->update(['tenant_user_id' => $user->id, 'email' => $user->email]));
    }

    public function resetPassword(TenantUser $user, string $password): void
    {
        $user->update(['password' => $password]);
    }

    public function disable(Operator $operator): void
    {
        DB::connection('tenant')->transaction(function () use ($operator): void {
            $operator->tenantUser?->update(['active' => false]);
            $operator->update(['active' => false]);
        });
    }

    private function ensureEmailAvailable(string $email): void
    {
        if (TenantUser::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Questa email è già utilizzata nel tenant.']);
        }
    }
}
