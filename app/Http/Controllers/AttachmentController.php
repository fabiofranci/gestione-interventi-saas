<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function download(Request $request, string $tenant, string $attachment, AttachmentService $attachments): StreamedResponse
    {
        $record = Attachment::query()->where('public_id', $attachment)->firstOrFail();
        Gate::forUser($request->user('tenant_web'))->authorize('view', $record);

        return $attachments->downloadResponse($record, false, $request->user('tenant_web'), $request);
    }

    public function preview(Request $request, string $tenant, string $attachment, AttachmentService $attachments): StreamedResponse
    {
        $record = Attachment::query()->where('public_id', $attachment)->firstOrFail();
        Gate::forUser($request->user('tenant_web'))->authorize('view', $record);
        abort_unless($attachments->canPreview($record), 415, 'Anteprima non disponibile per questo formato.');

        return $attachments->downloadResponse($record, true, $request->user('tenant_web'), $request);
    }
}
