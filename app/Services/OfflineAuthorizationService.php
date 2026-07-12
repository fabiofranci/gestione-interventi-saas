<?php

namespace App\Services;

use App\Models\Operator;
use App\Models\OperatorDevice;
use Carbon\CarbonImmutable;
use RuntimeException;

class OfflineAuthorizationService
{
    public function issue(string $tenantSlug, Operator $operator, OperatorDevice $device): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $expires = $now->endOfDay();
        $payload = [
            'v' => 1,
            'tenant' => $tenantSlug,
            'operator' => $operator->public_id,
            'device' => $device->public_id,
            'date' => $now->toDateString(),
            'iat' => $now->timestamp,
            'exp' => $expires->timestamp,
        ];
        $encoded = $this->encode(json_encode($payload, JSON_THROW_ON_ERROR));

        return ['token' => $encoded.'.'.$this->encode(hash_hmac('sha256', $encoded, $this->key(), true)), 'expires_at' => $expires->toIso8601String(), 'payload' => $payload];
    }

    public function verify(string $token, bool $allowExpired = false): array
    {
        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, null);
        if (! $payload || ! $signature || ! hash_equals($this->encode(hash_hmac('sha256', $payload, $this->key(), true)), $signature)) {
            throw new RuntimeException('Autorizzazione offline non valida.');
        }
        $decoded = json_decode($this->decode($payload), true, flags: JSON_THROW_ON_ERROR);
        if (! $allowExpired && ($decoded['exp'] ?? 0) < now()->timestamp) {
            throw new RuntimeException('Autorizzazione offline scaduta.');
        }

        return $decoded;
    }

    private function key(): string
    {
        $key = (string) config('app.key');

        return str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function decode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/'));
    }
}
