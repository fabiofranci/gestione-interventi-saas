<?php

namespace App\Http\Controllers;

use App\Models\AttendancePoint;
use App\Services\AttendancePointTokenService;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AttendancePointCredentialController extends Controller
{
    public function qr(Request $request, string $tenant, string $point, QrCodeService $qr, AttendancePointTokenService $tokens): Response
    {
        $attendancePoint = $this->adminPoint($request, $point);
        $payload = $tokens->qrPayload($attendancePoint);

        return $payload === null
            ? $this->credentialUnavailable($attendancePoint)
            : response($qr->svg($payload), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    public function png(Request $request, string $tenant, string $point, QrCodeService $qr, AttendancePointTokenService $tokens): Response
    {
        $attendancePoint = $this->adminPoint($request, $point);
        $payload = $tokens->qrPayload($attendancePoint);

        return $payload === null
            ? $this->credentialUnavailable($attendancePoint)
            : response($qr->png($payload), 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="qr-punto-'.$attendancePoint->id.'.png"', 'Cache-Control' => 'no-store']);
    }

    public function label(Request $request, string $tenant, string $point, QrCodeService $qr, AttendancePointTokenService $tokens): Response
    {
        $attendancePoint = $this->adminPoint($request, $point);
        $payload = $tokens->qrPayload($attendancePoint);
        if ($payload === null) {
            return $this->credentialUnavailable($attendancePoint);
        }

        $qrSvg = $qr->svg($payload, 520);

        return response()->view('operator.attendance-label', compact('attendancePoint', 'qrSvg'));
    }

    private function adminPoint(Request $request, string $point): AttendancePoint
    {
        abort_unless($request->user('tenant_web')?->is_admin, 403);

        return AttendancePoint::query()->with('site')->findOrFail($point);
    }

    private function credentialUnavailable(AttendancePoint $point): Response
    {
        return response()->view('admin.attendance-credential-unavailable', ['attendancePoint' => $point], 409, ['Cache-Control' => 'no-store']);
    }
}
