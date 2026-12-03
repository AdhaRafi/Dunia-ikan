<?php

namespace App\Support;

use App\Models\StoredMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MediaStorage
{
    private const ALLOWED_IMAGE_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    /**
     * Persist an uploaded image both on the public disk and in PostgreSQL/SQLite media storage
     * so serverless containers retain uploaded files across cold starts.
     */
    public static function store(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, 'public');

        if (! $path) {
            return '';
        }

        try {
            if (! Schema::hasTable('stored_media')) {
                return $path;
            }

            $rawBytes = @file_get_contents($file->getRealPath());
            if ($rawBytes === false) {
                $rawBytes = Storage::disk('public')->get($path);
            }

            $mimeType = self::sanitizeMime($file->getMimeType());

            if (is_string($rawBytes) && $rawBytes !== '') {
                StoredMedia::updateOrCreate(
                    ['path' => self::normalizePath($path)],
                    [
                        'mime_type' => $mimeType,
                        'size' => strlen($rawBytes),
                        'contents_base64' => base64_encode($rawBytes),
                    ]
                );
            }
        } catch (Throwable) {
            // Fall back to local public disk cleanly if media table isn't migrated yet.
        }

        return $path;
    }

    /**
     * Persist raw raster image bytes (such as AI-generated images) to both the public disk
     * and database-backed stored_media so images survive ephemeral container restarts.
     */
    public static function storeBytes(string $rawBytes, string $directory, ?string $mimeType = 'image/jpeg'): string
    {
        if ($rawBytes === '') {
            return '';
        }

        $safeMime = self::sanitizeMime($mimeType);
        $extension = match ($safeMime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'jpg',
        };

        $path = trim($directory, '/').'/'.Str::random(40).'.'.$extension;
        Storage::disk('public')->put($path, $rawBytes);

        try {
            if (Schema::hasTable('stored_media')) {
                StoredMedia::updateOrCreate(
                    ['path' => self::normalizePath($path)],
                    [
                        'mime_type' => $safeMime,
                        'size' => strlen($rawBytes),
                        'contents_base64' => base64_encode($rawBytes),
                    ]
                );
            }
        } catch (Throwable) {
            // Fall back to local public disk cleanly if media table isn't migrated yet.
        }

        return $path;
    }

    /**
     * Remove an image path from both the public disk and persistent media storage.
     */
    public static function delete(?string $path): void
    {
        if (is_string($path) && str_starts_with(trim($path), '/images/')) {
            return;
        }

        $normalized = self::normalizePath($path);
        if ($normalized === '') {
            return;
        }

        if (Storage::disk('public')->exists($normalized)) {
            Storage::disk('public')->delete($normalized);
        }

        try {
            if (Schema::hasTable('stored_media')) {
                StoredMedia::where('path', $normalized)->delete();
            }
        } catch (Throwable) {
            // Ignore cleanup failure when table hasn't been created yet.
        }
    }

    /**
     * Normalize storage paths stored either with or without a leading '/storage/' prefix.
     */
    public static function normalizePath(?string $path): string
    {
        if (! is_string($path)) {
            return '';
        }

        $trimmed = ltrim(trim($path), '/');
        if (str_starts_with($trimmed, 'storage/')) {
            $trimmed = substr($trimmed, 8);
        }

        return ltrim($trimmed, '/');
    }

    /**
     * Resolve a database image column value into a browser-loadable relative or external URL.
     */
    public static function publicUrl(?string $path): ?string
    {
        if (! is_string($path)) {
            return null;
        }

        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }

        if (
            str_starts_with($trimmed, 'http://')
            || str_starts_with($trimmed, 'https://')
            || str_starts_with($trimmed, '/')
        ) {
            return $trimmed;
        }

        return '/storage/'.ltrim($trimmed, '/');
    }

    /**
     * Resolve a database image column value into an absolute URL for Filament tables and previews.
     */
    public static function absoluteUrl(?string $path): ?string
    {
        $publicUrl = self::publicUrl($path);

        if ($publicUrl === null) {
            return null;
        }

        if (str_starts_with($publicUrl, 'http://') || str_starts_with($publicUrl, 'https://')) {
            return $publicUrl;
        }

        return url($publicUrl);
    }

    /**
     * Build FilePond preview metadata for Filament FileUpload fields across static /images,
     * public disk uploads, and database-backed stored_media records.
     *
     * @return array{name: string, size: int, type: ?string, url: string}|null
     */
    public static function filamentUploadedFile(string $file): ?array
    {
        $url = self::absoluteUrl($file);
        if ($url === null) {
            return null;
        }

        $size = 0;
        $mime = null;

        if (str_starts_with(trim($file), '/images/')) {
            $staticFile = public_path(ltrim(trim($file), '/'));
            if (is_file($staticFile)) {
                $size = (int) filesize($staticFile);
                $mime = mime_content_type($staticFile) ?: null;
            }
        } else {
            $normalized = self::normalizePath($file);
            if ($normalized !== '') {
                if (Storage::disk('public')->exists($normalized)) {
                    $size = (int) Storage::disk('public')->size($normalized);
                    $mime = Storage::disk('public')->mimeType($normalized) ?: null;
                } else {
                    try {
                        if (Schema::hasTable('stored_media')) {
                            $media = StoredMedia::where('path', $normalized)->first(['size', 'mime_type']);
                            if ($media) {
                                $size = (int) $media->size;
                                $mime = $media->mime_type;
                            }
                        }
                    } catch (Throwable) {
                        // Fall back to URL-only preview if media table is unavailable.
                    }
                }
            }
        }

        return [
            'name' => basename($file),
            'size' => $size,
            'type' => $mime,
            'url' => $url,
        ];
    }

    /**
     * Restrict served and persisted media MIME types to safe raster image formats.
     */
    public static function sanitizeMime(?string $mime): string
    {
        return is_string($mime) && in_array($mime, self::ALLOWED_IMAGE_MIMES, true)
            ? $mime
            : 'image/jpeg';
    }
}
