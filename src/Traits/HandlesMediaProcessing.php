<?php

namespace Creopse\Creopse\Traits;

use Closure;
use Creopse\Creopse\Enums\MediaFileType;
use Creopse\Creopse\Models\MediaFile;
use Creopse\Creopse\Services\ImageVariants;
use Creopse\Creopse\Services\MediaUsages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;
use Symfony\Component\HttpFoundation\File\File as SymfonyFile;

trait HandlesMediaProcessing
{
    /**
     * Determine the MediaFileType from a MIME type string.
     */
    public static function determineFileTypeFromMime(string $mimeType): MediaFileType
    {
        $mimeType = strtolower($mimeType);

        $imageMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/bmp', 'image/webp', 'image/svg+xml'];
        $videoMimes = ['video/mp4', 'video/mpeg', 'video/quicktime', 'video/x-ms-wmv', 'video/x-msvideo', 'video/x-flv'];
        $audioMimes = ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/midi', 'audio/x-ms-wma'];
        $documentMimes = [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'text/plain',
            'application/rtf',
        ];

        if (in_array($mimeType, $imageMimes, true)) {
            return MediaFileType::IMAGE;
        }

        if (in_array($mimeType, $videoMimes, true)) {
            return MediaFileType::VIDEO;
        }

        if (in_array($mimeType, $audioMimes, true)) {
            return MediaFileType::AUDIO;
        }

        if (in_array($mimeType, $documentMimes, true)) {
            return MediaFileType::DOCUMENT;
        }

        return MediaFileType::OTHER;
    }

    /**
     * Store a file (UploadedFile from HTTP, or a local Illuminate\Http\File
     * for CLI use) onto the public disk under the given folder, generate
     * thumbnails for images/videos, and return the resulting metadata.
     *
     * 'extension' and 'name' are intentionally NOT included here — they
     * differ between HTTP (client-original name/extension) and CLI (local
     * filename) contexts, and are the caller's responsibility to resolve.
     *
     * @return array{path: string, mime_type: string, size: int, type: MediaFileType, metadata: array, warnings: array<int, string>}
     */
    protected function storeAndProcessMediaFile(SymfonyFile $file, string $folder): array
    {
        $path = Storage::disk('public')->putFile($folder, $file);

        $mimeType = $file->getMimeType();
        $fileType = self::determineFileTypeFromMime($mimeType);

        $metadata = [];
        $warnings = [];

        if ($fileType === MediaFileType::IMAGE) {
            $imageMetadata = @getimagesize($file->getRealPath());
            if ($imageMetadata) {
                $metadata['width'] = $imageMetadata[0];
                $metadata['height'] = $imageMetadata[1];
                $metadata['image_type'] = $imageMetadata[2];
            }

            if ($error = app(ImageVariants::class)->generate($path)['error']) {
                $warnings[] = "Image thumbnail generation failed: {$error}";
            }
        }

        if ($fileType === MediaFileType::VIDEO) {
            try {
                $this->generateVideoThumbnail($path);
            } catch (\Exception $e) {
                $warnings[] = "Video thumbnail generation failed: {$e->getMessage()}";
            }
        }

        return [
            'path' => $path,
            'mime_type' => $mimeType,
            'size' => $file->getSize(),
            'type' => $fileType,
            'metadata' => $metadata,
            'warnings' => $warnings,
        ];
    }

    /**
     * Put another file in place of the one of a record, in the contents that
     * show it too. The old one goes last: a failure must not lose it.
     *
     * @param  Closure(array<string, mixed>): array<string, mixed>  $details  What else to save in the record
     * @return array{path: string, mime_type: string, size: int, type: MediaFileType, metadata: array, warnings: array<int, string>}
     */
    protected function replaceMediaFile(MediaFile $mediaFile, SymfonyFile $file, ?string $folder, Closure $details): array
    {
        $oldPath = (string) $mediaFile->path;
        $oldFolder = dirname($oldPath);

        $result = $this->storeAndProcessMediaFile($file, $folder ?: ($oldFolder === '.' ? 'uploads' : $oldFolder));

        DB::transaction(function () use ($mediaFile, $result, $details, $oldPath) {
            $mediaFile->update([
                'path' => $result['path'],
                'mime_type' => $result['mime_type'],
                'size' => $result['size'],
                'type' => $result['type'],
                ...$details($result),
            ]);

            app(MediaUsages::class)->move($oldPath, $result['path']);
        });

        if ($oldPath !== '' && $oldPath !== $result['path']) {
            Storage::disk('public')->delete($oldPath);
            app(ImageVariants::class)->delete($oldPath);
        }

        return $result;
    }

    /**
     * Generate a video thumbnail from the first second of the clip.
     */
    private function generateVideoThumbnail(string $storedPath): void
    {
        $thumbnailPath = ImageVariants::videoThumbnailPath($storedPath);

        FFMpeg::fromDisk('public')
            ->open($storedPath)
            ->getFrameFromSeconds(1)
            ->export()
            ->toDisk('public')
            ->save($thumbnailPath);
    }
}
