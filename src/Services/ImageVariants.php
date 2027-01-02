<?php

namespace Creopse\Creopse\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * The lighter copies of the images of the public disk. The images themselves
 * are never changed:
 *
 * - `thumbnails/{size}/{name}`: a smaller copy in the same format;
 * - `thumbnails/webp/{size}/{path}.webp`: a WebP copy in each of these sizes,
 *   and one in the `original` size. It keeps the folder of the image, as two
 *   images can have the same name.
 */
class ImageVariants
{
    /**
     * The size name of the WebP copy that is not a thumbnail.
     */
    public const ORIGINAL = 'original';

    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public static function webpPath(string $path, string $size): string
    {
        return "thumbnails/webp/{$size}/{$path}.webp";
    }

    public static function thumbnailPath(string $path, string $size): string
    {
        return "thumbnails/{$size}/".basename($path);
    }

    public static function videoThumbnailPath(string $path): string
    {
        return 'thumbnails/video/'.pathinfo($path, PATHINFO_FILENAME).'.jpg';
    }

    public static function supports(string $path): bool
    {
        return ! str_starts_with($path, 'thumbnails/')
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * Whether this server can write WebP images.
     */
    public static function canWriteWebp(): bool
    {
        return function_exists('imagewebp');
    }

    /**
     * Create the copies that are missing or older than the image.
     *
     * @return array{generated: int, skipped: int, error: ?string}
     */
    public function generate(string $path, bool $force = false): array
    {
        if (! self::supports($path)) {
            return ['generated' => 0, 'skipped' => 0, 'error' => null];
        }

        $disk = $this->disk();
        $generated = 0;
        $skipped = 0;

        try {
            $modified = $disk->lastModified($path);
            $copies = $this->copies($path);
            $missing = Arr::where($copies, fn (array $copy) => $force
                || ! $disk->exists($copy['path'])
                || $disk->lastModified($copy['path']) < $modified);
            $skipped = count($copies) - count($missing);

            if (! $missing) {
                return ['generated' => 0, 'skipped' => $skipped, 'error' => null];
            }

            $file = $disk->path($path);
            $this->ensureMemory($file);
            $image = (new ImageManager(new Driver))->read($file);
            $isWebp = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'webp';
            $wasResized = false;

            // From the widest to the smallest, each one made from the last: the
            // image is read once and only one copy is in memory
            foreach ($missing as $copy) {
                $isResized = $image->width() > $copy['width'];
                $image->scaleDown(width: $copy['width']);

                $disk->put($copy['path'], match (true) {
                    // Nothing to gain by compressing it again
                    ! $isResized && ! $wasResized && $isWebp => (string) $disk->get($path),
                    $copy['webp'] => (string) $image->toWebp((int) config('creopse.images.webp_quality', 82)),
                    default => (string) $image->encodeByPath($copy['path']),
                });
                $wasResized = $wasResized || $isResized;
                $generated++;
            }
        } catch (Throwable $e) {
            return ['generated' => $generated, 'skipped' => $skipped, 'error' => $e->getMessage()];
        }

        return ['generated' => $generated, 'skipped' => $skipped, 'error' => null];
    }

    /**
     * Delete the copies of an image or of a video that is gone.
     */
    public function delete(string $path): void
    {
        if ($path === '' || str_starts_with($path, 'thumbnails/') || preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $path)) {
            return;
        }

        $sizes = array_keys($this->sizes());
        $copies = array_map(fn (string $size) => self::webpPath($path, $size), [self::ORIGINAL, ...$sizes]);

        // Only the names given by Laravel are unique: another image may use the
        // thumbnails of a file named by hand
        if (preg_match('/^[A-Za-z0-9]{40}\./', basename($path))) {
            $copies = [
                ...$copies,
                ...array_map(fn (string $size) => self::thumbnailPath($path, $size), $sizes),
                self::videoThumbnailPath($path),
            ];
        }

        $this->disk()->delete(array_filter($copies, fn (string $copy) => $this->disk()->exists($copy)));
    }

    /**
     * A light copy that exists, to list files.
     */
    public function preview(string $path, bool $isVideo = false): ?string
    {
        // Sharp enough for the cards of the library on a high-density screen
        $sizes = $this->sizes();
        $size = collect($sizes)->filter(fn (int $width) => $width >= 500)->keys()->last() ?? array_key_first($sizes);
        $candidates = match (true) {
            $isVideo => [self::videoThumbnailPath($path)],
            $size === null => [],
            default => [self::webpPath($path, $size), self::thumbnailPath($path, $size)],
        };

        foreach ($candidates as $candidate) {
            if ($this->disk()->exists($candidate)) {
                return $this->disk()->url($candidate);
            }
        }

        return null;
    }

    /**
     * An image in JPEG, no wider nor higher than a size. It is not kept.
     *
     * @throws Throwable
     */
    public function small(string $path, int $size): string
    {
        $file = $this->disk()->path($path);
        $this->ensureMemory($file);

        return (string) (new ImageManager(new Driver))->read($file)->scaleDown($size, $size)->toJpeg(80);
    }

    /**
     * The copies an image must have, the widest first.
     *
     * @return array<int, array{path: string, width: int, webp: bool}>
     */
    private function copies(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        // GD would keep only the first image of an animated PNG or WebP
        if ($this->isAnimated($path, $extension)) {
            return [];
        }

        // A GIF would lose its animation in WebP, but not in its thumbnails. GD
        // drops the color profiles: the colors of the others would change.
        $canBeWebp = $extension !== 'gif' && ! $this->hasOtherColors($path, $extension);

        $copies = [];
        $sizes = $this->sizes();

        foreach ($sizes as $size => $width) {
            $copies[] = ['path' => self::thumbnailPath($path, $size), 'width' => $width, 'webp' => false];
        }

        if ($canBeWebp && self::canWriteWebp() && config('creopse.images.webp', true)) {
            $sizes[self::ORIGINAL] = (int) config('creopse.images.max_width', 1920);

            foreach ($sizes as $size => $width) {
                $copies[] = ['path' => self::webpPath($path, $size), 'width' => $width, 'webp' => true];
            }
        }

        usort($copies, fn (array $a, array $b) => $b['width'] <=> $a['width']);

        return $copies;
    }

    /**
     * @return array<string, int> The width of each thumbnail, the widest first
     */
    private function sizes(): array
    {
        return collect(config('thumbnail_sizes'))
            ->map(fn (array $dimensions) => (int) $dimensions['width'])
            ->sortDesc()
            ->all();
    }

    private function isAnimated(string $path, string $extension): bool
    {
        $marker = ['png' => 'acTL', 'webp' => 'ANIM'][$extension] ?? null;

        if (! $marker) {
            return false;
        }

        // Both are written before the pixels
        $start = $this->readStart($path);
        $end = $extension === 'png' ? strpos($start, 'IDAT') : false;

        return str_contains($end === false ? $start : substr($start, 0, $end), $marker);
    }

    /**
     * Whether a photo has a color profile other than sRGB, the one of the web.
     */
    private function hasOtherColors(string $path, string $extension): bool
    {
        if (! in_array($extension, ['jpg', 'jpeg'], true)) {
            return false;
        }

        $start = $this->readStart($path);

        return str_contains($start, 'ICC_PROFILE')
            && ! str_contains($start, 'sRGB')
            && ! str_contains($start, "s\0R\0G\0B");
    }

    private function readStart(string $path): string
    {
        return (string) file_get_contents($this->disk()->path($path), length: 131072);
    }

    /**
     * A too large image would end the whole process, not only its own copies.
     *
     * @throws \RuntimeException
     */
    private function ensureMemory(string $file): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        [$width, $height] = @getimagesize($file) ?: [0, 0];

        // 4 bytes per pixel, for the image and for its largest copy
        if ($limit > 0 && $width * $height * 8 > $limit - memory_get_usage()) {
            throw new \RuntimeException("The image is too large for the memory limit of PHP ({$width} x {$height})");
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk('public');
    }
}
