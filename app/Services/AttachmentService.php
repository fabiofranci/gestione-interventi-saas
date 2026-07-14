<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\AttachmentEvent;
use App\Models\Operator;
use App\Models\Site;
use App\Models\TenantUser;
use App\Support\AttachmentCategories;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AttachmentService
{
    public function __construct(private readonly AttachmentStorageService $storage) {}

    public function upload(Model $attachable, UploadedFile $file, array $data, ?TenantUser $actor = null, ?Request $request = null): Attachment
    {
        $data = $this->validatedMetadata($attachable, $data);
        $stored = $this->storage->store($attachable, $file);

        try {
            return DB::connection('tenant')->transaction(function () use ($attachable, $data, $stored, $actor, $request): Attachment {
                $attachment = $attachable->attachments()->create([
                    ...$data,
                    ...$stored,
                    'uploaded_by_type' => $actor?->getMorphClass(),
                    'uploaded_by_id' => $actor?->getKey(),
                ]);
                $this->audit($attachment, 'upload', $actor, $request);

                return $attachment;
            });
        } catch (Throwable $exception) {
            $this->storage->delete($stored['disk'], $stored['path']);
            throw $exception;
        }
    }

    public function replace(Attachment $attachment, UploadedFile $file, ?TenantUser $actor = null, ?Request $request = null): Attachment
    {
        $stored = $this->storage->store($attachment->attachable, $file);
        $old = ['disk' => $attachment->disk, 'path' => $attachment->path];

        try {
            DB::connection('tenant')->transaction(function () use ($attachment, $stored, $actor, $request): void {
                $attachment->update($stored);
                $this->audit($attachment, 'replace', $actor, $request);
            });
        } catch (Throwable $exception) {
            $this->storage->delete($stored['disk'], $stored['path']);
            throw $exception;
        }

        $this->storage->delete($old['disk'], $old['path']);

        return $attachment->refresh();
    }

    public function updateMetadata(Attachment $attachment, array $data, ?TenantUser $actor = null, ?Request $request = null): Attachment
    {
        $metadata = $this->validatedMetadata($attachment->attachable, $data);

        DB::connection('tenant')->transaction(function () use ($attachment, $metadata, $actor, $request): void {
            $attachment->update($metadata);
            $this->audit($attachment, 'metadata_update', $actor, $request);
        });

        return $attachment->refresh();
    }

    public function delete(Attachment $attachment, ?TenantUser $actor = null, ?Request $request = null): void
    {
        DB::connection('tenant')->transaction(function () use ($attachment, $actor, $request): void {
            $attachment->delete();
            $this->audit($attachment, 'soft_delete', $actor, $request);
        });
    }

    public function restore(Attachment $attachment, ?TenantUser $actor = null, ?Request $request = null): void
    {
        DB::connection('tenant')->transaction(function () use ($attachment, $actor, $request): void {
            $attachment->restore();
            $this->audit($attachment, 'restore', $actor, $request);
        });
    }

    public function forceDelete(Attachment $attachment, ?TenantUser $actor = null, ?Request $request = null): void
    {
        $file = ['disk' => $attachment->disk, 'path' => $attachment->path];
        DB::connection('tenant')->transaction(function () use ($attachment, $actor, $request): void {
            $this->audit($attachment, 'force_delete', $actor, $request);
            $attachment->forceDelete();
        });
        $this->storage->delete($file['disk'], $file['path']);
    }

    public function downloadResponse(Attachment $attachment, bool $inline = false, ?TenantUser $actor = null, ?Request $request = null): StreamedResponse
    {
        abort_unless($this->storage->exists($attachment->disk, $attachment->path), 404, 'File non disponibile.');
        $inline = $inline && $this->canPreview($attachment);
        if ($attachment->is_confidential) {
            $this->audit($attachment, 'confidential_download', $actor, $request);
        }

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($attachment->original_name, '"\\').'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function canPreview(Attachment $attachment): bool
    {
        return in_array($attachment->mime_type, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/quicktime', 'video/webm'], true);
    }

    private function validatedMetadata(Model $attachable, array $data): array
    {
        $categories = $attachable instanceof Site ? AttachmentCategories::SITE : ($attachable instanceof Operator ? AttachmentCategories::OPERATOR : []);
        $category = (string) ($data['category'] ?? '');
        if (! array_key_exists($category, $categories)) {
            throw ValidationException::withMessages(['category' => 'Categoria non valida per questa entità.']);
        }

        if (blank($data['title'] ?? null)) {
            throw ValidationException::withMessages(['title' => 'Il titolo è obbligatorio.']);
        }

        return [
            'category' => $category,
            'title' => trim((string) ($data['title'] ?? '')),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'document_date' => $data['document_date'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'is_confidential' => $attachable instanceof Operator && in_array($category, AttachmentCategories::CONFIDENTIAL_OPERATOR, true) ? true : (bool) ($data['is_confidential'] ?? false),
            'is_operational' => $attachable instanceof Site ? (bool) ($data['is_operational'] ?? false) : false,
            'captured_at' => $data['captured_at'] ?? null,
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
        ];
    }

    private function audit(Attachment $attachment, string $action, ?TenantUser $actor, ?Request $request): void
    {
        AttachmentEvent::query()->create([
            'attachment_public_id' => $attachment->public_id,
            'action' => $action,
            'category' => $attachment->category,
            'attachable_type' => $attachment->attachable_type,
            'attachable_id' => $attachment->attachable_id,
            'tenant_user_id' => $actor?->id,
            'occurred_at' => now(),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'metadata' => null,
        ]);
    }
}
