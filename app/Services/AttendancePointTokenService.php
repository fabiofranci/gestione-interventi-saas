<?php

namespace App\Services;

use App\Models\AttendanceCredentialEvent;
use App\Models\AttendancePoint;
use App\Models\Site;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttendancePointTokenService
{
    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function generateToken(): string
    {
        return Str::random(64);
    }

    public function generateNfcToken(): string
    {
        return $this->generateCredentialCode();
    }

    public function generateQrToken(): string
    {
        return $this->generateCredentialCode();
    }

    public function generateNfcPayload(): string
    {
        return 'GI1:N:'.$this->generateNfcToken();
    }

    public function generateQrPayload(): string
    {
        return 'GI1:Q:'.$this->generateQrToken();
    }

    /** @return array{type: 'nfc'|'qr', code: string}|null */
    public function parsePayload(string $payload): ?array
    {
        $payload = trim($payload);
        if (! preg_match('/^GI1:([NQ]):(['.self::CODE_ALPHABET.']{32})$/D', $payload, $matches)) {
            return null;
        }

        return ['type' => $matches[1] === 'N' ? 'nfc' : 'qr', 'code' => $matches[2]];
    }

    public function resolveNfcPayload(string $payload): ?AttendancePoint
    {
        $parsed = $this->parsePayload($payload);

        return $parsed && $parsed['type'] === 'nfc' ? $this->resolveNfcToken($parsed['code']) : null;
    }

    public function resolveQrPayload(string $payload): ?AttendancePoint
    {
        $parsed = $this->parsePayload($payload);

        return $parsed && $parsed['type'] === 'qr' ? $this->resolveQrToken($parsed['code']) : null;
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

        $credentials = $this->createCredentialsForPoint($point);

        return ['point' => $point->refresh(), ...$credentials];
    }

    public function createCredentialsForPoint(AttendancePoint $point): array
    {
        $credentials = [];
        if ($point->nfc_token_hash === null && $point->nfc_token_encrypted === null) {
            $credentials['nfc_token'] = $code = $this->storeCredential($point, 'nfc', false);
            $credentials['nfc_payload'] = 'GI1:N:'.$code;
        }
        if ($point->qr_token_hash === null && $point->qr_token_encrypted === null) {
            $credentials['qr_token'] = $code = $this->storeCredential($point, 'qr', false);
            $credentials['qr_payload'] = 'GI1:Q:'.$code;
        }

        return $credentials;
    }

    public function regenerateNfc(AttendancePoint $point): string
    {
        return $this->storeCredential($point, 'nfc');
    }

    public function regenerateQr(AttendancePoint $point): string
    {
        return $this->storeCredential($point, 'qr');
    }

    public function regenerateNfcPayload(AttendancePoint $point): string
    {
        return 'GI1:N:'.$this->regenerateNfc($point);
    }

    public function regenerateQrPayload(AttendancePoint $point): string
    {
        return 'GI1:Q:'.$this->regenerateQr($point);
    }

    public function nfcPayload(AttendancePoint $point): ?string
    {
        return $this->storedPayload($point, 'nfc');
    }

    public function qrPayload(AttendancePoint $point): ?string
    {
        return $this->storedPayload($point, 'qr');
    }

    public function revokeNfc(AttendancePoint $point): void
    {
        $this->revokeCredential($point, 'nfc');
    }

    public function revokeQr(AttendancePoint $point): void
    {
        $this->revokeCredential($point, 'qr');
    }

    public function resolveNfcToken(string $token): ?AttendancePoint
    {
        return $this->resolveByColumn($token, 'nfc_token_hash');
    }

    public function resolveQrToken(string $token): ?AttendancePoint
    {
        return $this->resolveByColumn($token, 'qr_token_hash');
    }

    public function resolveNfcTokenForAudit(string $token): ?AttendancePoint
    {
        return $this->resolveByColumn($token, 'nfc_token_hash', false);
    }

    public function resolveQrTokenForAudit(string $token): ?AttendancePoint
    {
        return $this->resolveByColumn($token, 'qr_token_hash', false);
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

    private function resolveByColumn(string $token, string $column, bool $validOnly = true): ?AttendancePoint
    {
        if (strlen($token) < 32) {
            return null;
        }
        $expected = $this->hashToken($token);
        $point = AttendancePoint::query()->with('site')
            ->when($validOnly, fn ($query) => $query
                ->active()
                ->whereNull('revoked_at')
                ->whereHas('site', fn ($site) => $site->active())
                ->when($column === 'nfc_token_hash', fn ($credential) => $credential->where('nfc_enabled', true)->whereNull('nfc_revoked_at'))
                ->when($column === 'qr_token_hash', fn ($credential) => $credential->where('qr_enabled', true)->whereNull('qr_revoked_at')))
            ->where($column, $expected)
            ->first();

        return $point && is_string($point->{$column}) && hash_equals($point->{$column}, $expected) ? $point : null;
    }

    private function generateCredentialCode(): string
    {
        $code = '';
        $max = strlen(self::CODE_ALPHABET) - 1;
        for ($i = 0; $i < 32; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    private function storeCredential(AttendancePoint $point, string $type, bool $enable = true): string
    {
        return DB::connection('tenant')->transaction(function () use ($point, $type, $enable): string {
            $point = AttendancePoint::query()->lockForUpdate()->findOrFail($point->getKey());
            $action = filled($point->{$type.'_token_hash'}) ? 'regenerated' : 'generated';
            $token = $this->{'generate'.ucfirst($type).'Token'}();

            $point->update([
                $type.'_token_hash' => $this->hashToken($token),
                $type.'_token_prefix' => substr($token, 0, 8),
                $type.'_token_encrypted' => $token,
                $type.'_generated_at' => now(),
                $type.'_revoked_at' => null,
                $type.'_enabled' => $enable ? true : $point->{$type.'_enabled'},
            ]);

            $this->recordEvent($point, $type, $action);

            return $token;
        });
    }

    private function storedPayload(AttendancePoint $point, string $type): ?string
    {
        try {
            $token = $point->{$type.'_token_encrypted'};
        } catch (DecryptException) {
            return null;
        }

        if (! is_string($token) || ! filled($token) || ! hash_equals((string) $point->{$type.'_token_hash'}, $this->hashToken($token))) {
            return null;
        }

        return 'GI1:'.($type === 'nfc' ? 'N' : 'Q').':'.$token;
    }

    private function revokeCredential(AttendancePoint $point, string $type): void
    {
        DB::connection('tenant')->transaction(function () use ($point, $type): void {
            $point = AttendancePoint::query()->lockForUpdate()->findOrFail($point->getKey());
            $point->update([
                $type.'_enabled' => false,
                $type.'_revoked_at' => $point->{$type.'_revoked_at'} ?? now(),
            ]);
            $this->recordEvent($point, $type, 'revoked');
        });
    }

    private function recordEvent(AttendancePoint $point, string $type, string $action): void
    {
        AttendanceCredentialEvent::query()->create([
            'attendance_point_id' => $point->getKey(),
            'tenant_user_id' => Auth::guard('tenant_web')->id(),
            'credential_type' => $type,
            'action' => $action,
            'occurred_at' => now(),
        ]);
    }
}
