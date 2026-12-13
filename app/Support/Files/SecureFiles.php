<?php

namespace App\Support\Files;

use App\Services\Billing\Entitlements;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Private tenant file storage with content-based type detection (finfo,
 * never the client's MIME/extension), storage-limit enforcement and safe
 * download headers. Office files are accepted only when the ZIP really
 * contains the expected part.
 */
class SecureFiles
{
    public const IMAGES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public const DOCUMENTS = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'text/plain' => 'txt'];

    /** Office Open XML: extension => part that must exist inside the ZIP. */
    private const OFFICE = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'];

    /**
     * @param  array<string,string>  $allowed  mime => extension
     * @return array{path:string, mime:string, size:int, ext:string}
     */
    public static function store(UploadedFile $file, string $category, array $allowed = self::DOCUMENTS, bool $office = true, string $errorKey = 'file'): array
    {
        $tenant = app(TenantContext::class)->get();
        $size = (int) $file->getSize();
        app(Entitlements::class)->assertStorageFor($tenant, $size);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        $ext = $allowed[$mime] ?? null;
        if ($ext === null && $office) {
            $clientExt = strtolower($file->getClientOriginalExtension());
            if (isset(self::OFFICE[$clientExt]) && in_array($mime, ['application/zip', 'application/octet-stream', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'], true)
                && self::zipHas($file->getRealPath(), self::OFFICE[$clientExt])) {
                $ext = $clientExt;
                $mime = match ($ext) {
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    default => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                };
            }
        }
        if ($ext === null) {
            throw ValidationException::withMessages([$errorKey => __('common.file_type')]);
        }
        $path = TenantStorage::directory($tenant, $category).'/'.Str::random(40).'.'.$ext;
        TenantStorage::disk()->put($path, file_get_contents($file->getRealPath()));

        return ['path' => $path, 'mime' => $mime, 'size' => $size, 'ext' => $ext];
    }

    public static function download(string $path, string $filename, bool $inline = false): Response
    {
        $tenant = app(TenantContext::class)->get();
        abort_unless(TenantStorage::owns($tenant, $path) && TenantStorage::disk()->exists($path), 404);
        $mime = TenantStorage::disk()->mimeType($path) ?: 'application/octet-stream';
        // Only images and PDFs may render inline; everything else downloads.
        $inline = $inline && (str_starts_with($mime, 'image/') || $mime === 'application/pdf');
        $safe = Str::slug(pathinfo($filename, PATHINFO_FILENAME)) ?: 'file';

        return response(TenantStorage::disk()->get($path), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$safe.'.'.pathinfo($path, PATHINFO_EXTENSION).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public static function delete(?string $path): void
    {
        if ($path && TenantStorage::owns(app(TenantContext::class)->get(), $path)) {
            TenantStorage::disk()->delete($path);
        }
    }

    private static function zipHas(string $file, string $part): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return false;
        }
        $zip = new \ZipArchive;
        if ($zip->open($file) !== true) {
            return false;
        }
        $ok = $zip->locateName($part) !== false;
        $zip->close();

        return $ok;
    }
}
