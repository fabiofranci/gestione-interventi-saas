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

    public function generateNfcToken(): string
    {
        return $this->generateToken();
    }

    public function generateQrToken(): string
    {
        return $this->generateToken();
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function createForSite(Site $site, array $attributes = []): array
    {
        // Il token legacy resta casuale e non viene esposto: serve soltanto finché
        // public_token_hash è NOT NULL nei database già migrati.
        $legacy = $this->generateToken();
        $point = $site->attendancePoints()->create(array_merge([
            'name' => $site->name,
            'public_token_hash' => $this->hashToken($legacy),
            'token_prefix' => substr($legacy, 0, 8),
        ], $attributes));

        return ['point' => $point, ...$this->createCredentialsForPoint($point)];
    }

    public function createCredentialsForPoint(AttendancePoint $point): array
    {
        $credentials = [];
        if ($point->nfc_token_hash === null) {
            $credentials['nfc_token'] = $this->regenerateNfc($point);
        }
        if ($point->qr_token_hash === null) {
            $credentials['qr_token'] = $this->regenerateQr($point);
        }

        return $credentials;
    }

    public function regenerateNfc(AttendancePoint $point): string
    {
        $token = $this->generateNfcToken();
        $point->update(['nfc_token_hash' => $this->hashToken($token), 'nfc_token_prefix' => substr($token, 0, 8)]);

        return $token;
    }

    public function regenerateQr(AttendancePoint $point): string
    {
        $token = $this->generateQrToken();
        $point->update(['qr_token_hash' => $this->hashToken($token), 'qr_token_prefix' => substr($token, 0, 8)]);

        return $token;
    }

    public function resolveNfcToken(string $token): ?AttendancePoint
    {
        return $this->resolveByColumn($token, 'nfc_token_hash');
    }

    public function resolveQrToken(string $token): ?AttendancePoint
    {
        return $this->resolveByColumn($token, 'qr_token_hash');
    }

    /** @deprecated Compatibilità temporanea per URL creati prima delle credenziali separate. */
    public function resolve(string $token): ?AttendancePoint
    {
        return $this->resolveByColumn($token, 'public_token_hash');
    }

    /** @deprecated Usare regenerateNfc() o regenerateQr(). */
    public function regenerate(AttendancePoint $point): string
    {
        $token = $this->generateToken();
        $point->update(['public_token_hash' => $this->hashToken($token), 'token_prefix' => substr($token, 0, 8)]);

        return $token;
    }

    private function resolveByColumn(string $token, string $column): ?AttendancePoint
    {
        if (strlen($token) < 32) {
            return null;
        }
        $expected = $this->hashToken($token);
        $point = AttendancePoint::query()->with('site')->where($column, $expected)->first();

        return $point && is_string($point->{$column}) && hash_equals($point->{$column}, $expected) ? $point : null;
    }
}
