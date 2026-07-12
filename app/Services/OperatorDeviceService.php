<?php

namespace App\Services;

use App\Models\Operator;
use App\Models\OperatorDevice;
use Illuminate\Http\Request;

class OperatorDeviceService
{
    public function identify(Operator $operator, string $token, Request $request, bool $authenticated = false): OperatorDevice
    {
        $device = OperatorDevice::query()->firstOrNew(['operator_id' => $operator->id, 'device_token_hash' => hash('sha256', $token)]);
        $device->fill([
            'first_seen_at' => $device->first_seen_at ?? now(),
            'last_seen_at' => now(),
            'last_online_authenticated_at' => $authenticated ? now() : $device->last_online_authenticated_at,
            'browser' => mb_substr((string) $request->userAgent(), 0, 255),
        ])->save();

        abort_if($device->revoked_at, 403, 'Dispositivo revocato.');

        return $device;
    }
}
