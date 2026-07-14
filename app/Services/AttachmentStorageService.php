<?php

namespace App\Services;

use App\Models\Operator;
use App\Models\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttachmentStorageService
{
    public const DISK = 'tenant_private';

    public const IMAGE_MAX = 15 * 1024 * 1024;

    public const DOCUMENT_MAX = 25 * 1024 * 1024;

    public const VIDEO_MAX = 150 * 1024 * 1024;

    public const MIME_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/webm' => 'webm',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/plain' => 'txt',
    ];

    public function store(Model $attachable, UploadedFile $file): array
    {
        abort_unless($attachable instanceof Site || $attachable instanceof Operator, 422);

        $mime = (string) $file->getMimeType();
        $extension = self::MIME_EXTENSIONS[$mime] ?? null;
        $size = (int) $file->getSize();

        if ($extension === null || $mime === 'image/svg+xml') {
            throw ValidationException::withMessages(['file' => 'Tipo di file non consentito.']);
        }

        $limit = str_starts_with($mime, 'video/') ? self::VIDEO_MAX : (str_starts_with($mime, 'image/') ? self::IMAGE_MAX : self::DOCUMENT_MAX);
        if ($size > $limit) {
            throw ValidationException::withMessages(['file' => 'Il file supera il limite consentito per questa tipologia.']);
        }

        $tenant = app(TenantManager::class)->current();
        abort_unless($tenant && $attachable->public_id, 500, 'Tenant o entità allegabile non inizializzati.');
        abort_unless(
            $attachable->newQuery()->whereKey($attachable->getKey())->where('public_id', $attachable->public_id)->exists(),
            404,
            'Entità non appartenente al tenant attivo.',
        );

        $path = sprintf(
            'tenants/%s/%s/%s/%s.%s',
            $tenant->uuid,
            $attachable->getMorphClass(),
            $attachable->public_id,
            Str::uuid(),
            $extension,
        );

        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        return [
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $this->sanitizeOriginalName($file->getClientOriginalName()),
            'mime_type' => $mime,
            'extension' => $extension,
            'size_bytes' => $size,
        ];
    }

    public function delete(string $disk, string $path): void
    {
        if (Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->delete($path);
        }
    }

    public function exists(string $disk, string $path): bool
    {
        $tenant = app(TenantManager::class)->current();
        abort_unless($disk === self::DISK && $tenant && str_starts_with($path, "tenants/{$tenant->uuid}/"), 404);

        return Storage::disk($disk)->exists($path);
    }

    private function sanitizeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\pL\pN._ -]+/u', '_', $name) ?: 'documento';

        return Str::limit(trim($name, '. '), 240, '');
    }
}
