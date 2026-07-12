<?php

namespace App\Services;

use App\Models\AttendancePoint;
use App\Models\Site;
use Illuminate\Support\Str;

class AttendancePointTokenService
{
    public function generateToken(): string
    {
        return Str::random(64);
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function createForSite(Site $site, array $attributes = []): array
    {
        $token = $this->generateToken();
        $point = $site->attendancePoints()->create(array_merge(['name' => $site->name, 'public_token_hash' => $this->hashToken($token), 'token_prefix' => substr($token, 0, 8)], $attributes));

        return ['point' => $point, 'token' => $token];
    }

    public function regenerate(AttendancePoint $point): string
    {
        $token = $this->generateToken();
        $point->update(['public_token_hash' => $this->hashToken($token), 'token_prefix' => substr($token, 0, 8)]);

        return $token;
    }

    public function resolve(string $token): ?AttendancePoint
    {
        if (strlen($token) < 32) {
            return null;
        }
        $expected = $this->hashToken($token);
        $point = AttendancePoint::query()->with('site')->where('public_token_hash', $expected)->first();

        return $point && hash_equals($point->public_token_hash, $expected) ? $point : null;
    }
}
