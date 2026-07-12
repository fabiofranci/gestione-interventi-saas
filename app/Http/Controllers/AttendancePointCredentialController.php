<?php

namespace App\Http\Controllers;

use App\Models\AttendancePoint;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class AttendancePointCredentialController extends Controller
{
    public function qr(Request $request, string $tenant, string $point, QrCodeService $qr): Response
    {
        $attendancePoint = $this->adminPoint($request, $point);

        return response($qr->svg($this->qrUrl($request, $attendancePoint)), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    public function png(Request $request, string $tenant, string $point, QrCodeService $qr): Response
    {
        $attendancePoint = $this->adminPoint($request, $point);

        return response($qr->png($this->qrUrl($request, $attendancePoint)), 200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'attachment; filename="qr-punto-'.$attendancePoint->id.'.png"', 'Cache-Control' => 'no-store']);
    }

    public function label(Request $request, string $tenant, string $point, QrCodeService $qr): View
    {
        $attendancePoint = $this->adminPoint($request, $point);
        $qrSvg = $qr->svg($this->qrUrl($request, $attendancePoint), 520);

        return view('operator.attendance-label', compact('attendancePoint', 'qrSvg'));
    }

    private function adminPoint(Request $request, string $point): AttendancePoint
    {
        abort_unless($request->user('tenant_web')?->is_admin, 403);

        return AttendancePoint::query()->with('site')->findOrFail($point);
    }

    private function qrUrl(Request $request, AttendancePoint $point): string
    {
        $token = $request->session()->get("attendance_plain_qr.{$point->id}");
        abort_unless(is_string($token) && filled($token), 409, 'Il token QR non è recuperabile. Genera o rigenera la credenziale per visualizzarlo in questa sessione.');

        return secure_url(route('attendance.credential.show', ['type' => 'qr', 'token' => $token], false));
    }
}
