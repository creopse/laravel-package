<?php

namespace Creopse\Creopse\Services\Backups;

use Composer\InstalledVersions;
use Creopse\Creopse\Models\AppSetting;
use FilesystemIterator;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

/**
 * The backups of the site: a zip file with the database, the plugins and the media.
 *
 * The files are the only record of the backups. A table would itself be
 * replaced by the first restore, and would not know a file brought back.
 */
class Backups
{
    public const MANUAL = 'manual';

    public const AUTOMATIC = 'auto';

    /** Made by itself just before a restore */
    public const BEFORE_RESTORE = 'restore';

    public const FREQUENCIES = ['off', 'daily', 'weekly', 'monthly'];

    /** Changed from the screen of the backups only */
    public const SETTINGS = ['backupFrequency', 'backupKeep', 'backupMedia'];

    public const NAME_PATTERN = '[a-z0-9-]+_\d{8}-\d{6}_(?:full|database)_(?:manual|auto|restore)_[a-z0-9]{8}\.zip';

    private const FOLDER = 'backups';

    private const FORMAT = 1;

    /** Which plugins run, and the permissions they brought */
    private const PLUGIN_STATES = ['.active.json', '.permissions.json'];

    /** Already compressed: compressing them again takes long and gains nothing */
    private const COMPRESSED = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'mp4', 'webm', 'mov', 'mp3', 'm4a', 'ogg', 'zip', 'gz', 'rar', '7z', 'pdf', 'docx', 'xlsx', 'pptx', 'woff', 'woff2'];

    /** Between the answer to the browser and the start of the work */
    private const SECONDS_TO_START = 30;

    private float $lastProgress = 0;

    public function __construct(private readonly DatabaseDump $database)
    {
        //
    }

    /**
     * @return Collection<int, array{name: string, created_at: Carbon, size: int, media: bool, origin: string}>
     */
    public function all(): Collection
    {
        return collect($this->disk()->files(self::FOLDER))
            ->map(fn (string $path) => basename($path))
            ->filter(fn (string $name) => preg_match('/^'.self::NAME_PATTERN.'$/', $name) === 1)
            ->map(function (string $name) {
                [, $date, $content, $origin] = explode('_', $name);

                return [
                    'name' => $name,
                    'created_at' => Carbon::parse(str_replace('-', 'T', $date), 'UTC'),
                    'size' => $this->disk()->size(self::FOLDER.'/'.$name),
                    'media' => $content === 'full',
                    'origin' => $origin,
                ];
            })
            ->sortByDesc(fn (array $backup) => $backup['created_at']->getTimestamp())
            ->values();
    }

    public function exists(string $name): bool
    {
        return preg_match('/^'.self::NAME_PATTERN.'$/', $name) === 1 && $this->disk()->exists(self::FOLDER.'/'.$name);
    }

    public function delete(string $name): bool
    {
        return $this->exists($name) && $this->disk()->delete(self::FOLDER.'/'.$name);
    }

    public function disk(): Filesystem
    {
        return Storage::disk(config('creopse.backups.disk', 'local'));
    }

    public function isLocal(): bool
    {
        return config('filesystems.disks.'.config('creopse.backups.disk', 'local').'.driver') === 'local';
    }

    public function path(string $name): string
    {
        return self::FOLDER.'/'.$name;
    }

    /**
     * Make a backup, and return its name.
     *
     * @throws BackupException
     */
    public function create(bool $media = true, string $origin = self::MANUAL): string
    {
        $lock = $this->lock();

        if ($lock === null) {
            throw new BackupException(BackupException::ALREADY_RUNNING, 'A backup is already being made');
        }

        $media = $media && $this->mediaRoot() !== null;
        $this->start($media, $origin);

        try {
            ignore_user_abort(true);

            if (function_exists('set_time_limit')) {
                set_time_limit(0);
            }

            $this->check($media);
            $name = $this->build($media, $origin);
        } catch (Throwable $e) {
            $reason = $e instanceof BackupException ? $e->reason : BackupException::FAILED;
            $this->saveState(['status' => 'failed', 'error' => $reason, 'finished_at' => now()->toIso8601String()]);
            Log::error("The backup failed: {$e->getMessage()}");

            throw $e instanceof BackupException ? $e : new BackupException($reason, $e->getMessage());
        } finally {
            $this->clean();
            fclose($lock);
        }

        $this->saveState(['status' => 'done', 'name' => $name, 'finished_at' => now()->toIso8601String()]);

        if ($origin === self::AUTOMATIC) {
            $this->all()->where('origin', self::AUTOMATIC)->skip($this->settings()['keep'])
                ->each(fn (array $backup) => $this->delete($backup['name']));
        }

        return $name;
    }

    /**
     * Tell the screen that a backup starts, before the work itself.
     */
    public function start(bool $media, string $origin = self::MANUAL): void
    {
        $this->lastProgress = 0;
        $this->saveState([
            'status' => 'running',
            'step' => 'database',
            'progress' => 0,
            'media' => $media,
            'origin' => $origin,
            'started_at' => now()->toIso8601String(),
            'finished_at' => null,
            'error' => null,
            'name' => null,
            ...($origin === self::AUTOMATIC ? ['last_automatic_attempt' => now()->toIso8601String()] : []),
        ]);
    }

    public function isRunning(): bool
    {
        return ($this->state()['status'] ?? null) === 'running';
    }

    /**
     * What is being made, or how the last one ended.
     *
     * @return array<string, mixed>|null
     */
    public function state(): ?array
    {
        $state = $this->readState();

        if (! isset($state['status'])) {
            return null;
        }

        // A server that kills the process leaves no other trace: the lock is
        // freed with it
        if ($state['status'] === 'running'
            && Carbon::parse($state['started_at'])->lt(now()->subSeconds(self::SECONDS_TO_START))
            && ($lock = $this->lock(0)) !== null) {
            fclose($lock);

            return [...$state, 'status' => 'failed', 'error' => BackupException::INTERRUPTED];
        }

        return $state;
    }

    /**
     * @return array{frequency: string, keep: int, media: bool}
     */
    public function settings(): array
    {
        $values = AppSetting::whereIn('key', self::SETTINGS)->pluck('value', 'key');
        $frequency = $values->get('backupFrequency');

        return [
            'frequency' => in_array($frequency, self::FREQUENCIES, true) ? $frequency : 'off',
            'keep' => max(1, (int) $values->get('backupKeep', '7')),
            'media' => (bool) $values->get('backupMedia', '1'),
        ];
    }

    public function saveSettings(string $frequency, int $keep, bool $media): void
    {
        foreach (['backupFrequency' => $frequency, 'backupKeep' => (string) $keep, 'backupMedia' => $media ? '1' : '0'] as $key => $value) {
            AppSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    /**
     * Whether an automatic backup is to be made now. At night, and once a day
     * at most when it fails.
     */
    public function isDue(): bool
    {
        $frequency = $this->settings()['frequency'];
        $attempt = $this->readState()['last_automatic_attempt'] ?? null;

        if ($frequency === 'off' || now()->hour < 3 || ($attempt && Carbon::parse($attempt)->gte(today()))) {
            return false;
        }

        $last = $this->all()->firstWhere('origin', self::AUTOMATIC);

        if ($last === null) {
            return true;
        }

        $day = $last['created_at']->setTimezone(today()->getTimezone())->startOfDay();

        $next = match ($frequency) {
            'daily' => $day->addDay(),
            'weekly' => $day->addWeek(),
            default => $day->addMonthNoOverflow(),
        };

        return $next->lte(today());
    }

    /**
     * The automatic backups need the scheduler, and nothing else tells that
     * the server does not run it.
     */
    public function noteScheduler(): void
    {
        File::put($this->workPath('scheduler'), (string) now()->getTimestamp());
    }

    public function schedulerRuns(): bool
    {
        $file = $this->workPath('scheduler');

        return File::exists($file) && (int) File::get($file) > now()->subHour()->getTimestamp();
    }

    public function freeSpace(): ?int
    {
        $free = function_exists('disk_free_space') ? @disk_free_space($this->workPath()) : false;

        return $free === false ? null : (int) $free;
    }

    /**
     * The folder of the media, or null when they are not on this server.
     */
    public function mediaRoot(): ?string
    {
        if (config('filesystems.disks.public.driver') !== 'local') {
            return null;
        }

        $root = Storage::disk('public')->path('');

        return is_dir($root) ? rtrim($root, '/\\') : null;
    }

    /**
     * Open a backup, by its name in the list or by the path of a file.
     *
     * @return array{zip: ZipArchive, manifest: array<string, mixed>}
     *
     * @throws BackupException
     */
    public function open(string $backup): array
    {
        $this->clean();
        $file = $backup;

        if ($this->exists($backup)) {
            $file = $this->workPath('restore.zip');
            $this->copy($this->disk()->readStream($this->path($backup)), $file);
        }

        $zip = new ZipArchive;
        $manifest = is_file($file) && $zip->open($file) === true ? json_decode((string) $zip->getFromName('backup.json'), true) : null;

        if (! is_array($manifest) || ($manifest['format'] ?? null) !== self::FORMAT) {
            throw new BackupException(BackupException::INVALID_FILE, "{$backup} is not a backup that this version of Creopse can read");
        }

        if ($manifest['driver'] !== $this->database->driver()) {
            throw new BackupException(
                BackupException::INVALID_FILE,
                "The backup comes from a {$manifest['driver']} database, and this site uses {$this->database->driver()}"
            );
        }

        return ['zip' => $zip, 'manifest' => $manifest];
    }

    /**
     * Read the database of the backup, without changing anything yet.
     *
     * @return string the file for restoreDatabase()
     */
    public function extractDatabase(ZipArchive $zip): string
    {
        $file = $this->workPath('restore.sql');
        $this->copy($zip->getStream('database.sql') ?: null, $file);

        if (! $this->database->isComplete($file)) {
            throw new BackupException(BackupException::INVALID_FILE, 'The database of the backup is damaged. Nothing was changed.');
        }

        return $file;
    }

    public function restoreDatabase(string $file): void
    {
        $this->database->restore($file);
    }

    /**
     * Put the media back. Those added since are left alone.
     *
     * @return int how many
     */
    public function restoreMedia(ZipArchive $zip): int
    {
        $count = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);

            if (! str_starts_with($name, 'media/') || str_ends_with($name, '/')) {
                continue;
            }

            // The disk refuses a path that leaves its folder
            $stream = $zip->getStream($name);

            if ($stream === false || ! Storage::disk('public')->writeStream(Str::after($name, 'media/'), $stream)) {
                throw new BackupException(BackupException::FAILED, "{$name} could not be put back");
            }

            is_resource($stream) && fclose($stream);
            $count++;
        }

        return $count;
    }

    /**
     * Put the plugins back as they were. Those installed since stay, with their tables
     * emptied by the restore, and so does the folder of a plugin being written.
     *
     * @return int how many
     */
    public function restorePlugins(ZipArchive $zip): int
    {
        $plugins = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);

            if (preg_match('#^plugins/([a-z0-9][a-z0-9-]*)/(backend|frontend)/(?!.*(?:^|/)\.\.(?:/|$))[^\\\\]*[^/\\\\]$#D', $name, $parts) === 1) {
                $plugins[$parts[1]][$parts[2]][] = $name;
            }
        }

        $restored = 0;

        foreach ($plugins as $id => $parts) {
            if (is_link(storage_path("plugins/{$id}"))) {
                continue;
            }

            foreach (['backend' => storage_path('plugins'), 'frontend' => public_path('creopse/plugins')] as $part => $folder) {
                // Written next to the present one, then put in its place in one go
                $new = "{$folder}/.restore-{$id}";
                File::deleteDirectory($new);

                foreach ($parts[$part] ?? [] as $name) {
                    $file = $new.'/'.Str::after($name, "plugins/{$id}/{$part}/");
                    File::ensureDirectoryExists(dirname($file));
                    $this->copy($zip->getStream($name) ?: null, $file);
                }

                File::deleteDirectory("{$folder}/{$id}");

                if (is_dir($new) && ! rename($new, "{$folder}/{$id}")) {
                    throw new BackupException(BackupException::FAILED, "The plugin {$id} could not be put back");
                }
            }

            $restored++;
        }

        foreach (self::PLUGIN_STATES as $file) {
            $state = json_decode((string) $zip->getFromName("plugins/{$file}"), true);

            if (is_array($state)) {
                $path = storage_path("plugins/{$file}");
                $current = is_file($path) ? json_decode((string) file_get_contents($path), true) ?? [] : [];
                File::ensureDirectoryExists(dirname($path));
                File::replace($path, (string) json_encode($state + $current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }
        }

        return $restored;
    }

    /**
     * Delete what an interrupted backup or a restore left.
     */
    public function clean(): void
    {
        foreach (File::files($this->workPath()) as $file) {
            // The library that writes the zip adds letters after its name
            if (preg_match('/^(backup|restore)\.(zip|sql)/', $file->getFilename()) === 1) {
                File::delete($file->getPathname());
            }
        }
    }

    private function check(bool $media): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new BackupException(BackupException::NO_ZIP, 'The zip extension of PHP is missing');
        }

        // Anyone could download the whole database
        if (config('creopse.backups.disk', 'local') === 'public') {
            throw new BackupException(BackupException::PUBLIC_DISK, 'The backups cannot be kept on the public disk');
        }

        // A full disk would stop the site itself
        $needed = 2 * $this->database->size() + ($media ? $this->mediaSize() : 0) + $this->pluginSize() + 50 * 1024 * 1024;
        $free = $this->freeSpace();

        if ($free !== null && $free < $needed) {
            throw new BackupException(BackupException::NO_SPACE, 'There is not enough free space on the server');
        }
    }

    /**
     * Not those being written, whose folder is a link to their sources.
     *
     * @return iterable<string, string> the place of each file, by its path in the backup
     */
    private function pluginFiles(): iterable
    {
        foreach (self::PLUGIN_STATES as $state) {
            if (is_file($file = storage_path("plugins/{$state}"))) {
                yield "plugins/{$state}" => $file;
            }
        }

        foreach (glob(storage_path('plugins/*/plugin.json')) ?: [] as $manifest) {
            $id = basename(dirname($manifest));

            if (is_link(dirname($manifest))) {
                continue;
            }

            foreach (['backend' => dirname($manifest), 'frontend' => public_path("creopse/plugins/{$id}")] as $part => $folder) {
                foreach (is_dir($folder) ? File::allFiles($folder, true) : [] as $file) {
                    $path = str_replace('\\', '/', $file->getRelativePathname());

                    yield "plugins/{$id}/{$part}/{$path}" => $file->getPathname();
                }
            }
        }
    }

    private function pluginSize(): int
    {
        $size = 0;

        foreach ($this->pluginFiles() as $file) {
            $size += (int) filesize($file);
        }

        return $size;
    }

    private function build(bool $media, string $origin): string
    {
        $this->clean();

        $sql = $this->workPath('backup.sql');
        $file = $this->workPath('backup.zip');
        $tables = $this->database->write($sql, fn (int $progress) => $this->progress('database', $progress));

        $zip = new ZipArchive;

        if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write {$file}");
        }

        $zip->addFromString('backup.json', (string) json_encode([
            'format' => self::FORMAT,
            'site' => config('app.url'),
            'creopse' => InstalledVersions::isInstalled('creopse/creopse') ? InstalledVersions::getPrettyVersion('creopse/creopse') : null,
            'driver' => $this->database->driver(),
            'created_at' => now()->toIso8601String(),
            'tables' => $tables,
            'media' => $media,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->addFile($sql, 'database.sql');

        // Their tables are of no use without them
        foreach ($this->pluginFiles() as $path => $source) {
            $zip->addFile($source, $path);
        }

        if ($media) {
            foreach ($this->mediaFiles() as $path => $item) {
                $zip->addFile($item->getPathname(), 'media/'.$path);

                if (in_array(strtolower($item->getExtension()), self::COMPRESSED, true)) {
                    $zip->setCompressionName('media/'.$path, ZipArchive::CM_STORE);
                }
            }
        }

        // The files are only read and written now
        $zip->registerProgressCallback(0.01, fn (float $rate) => $this->progress('files', (int) floor($rate * 100)));

        if (! @$zip->close()) {
            throw new RuntimeException('The zip file could not be written: '.$zip->getStatusString());
        }

        $this->progress('storing', 0);

        $name = sprintf(
            '%s_%s_%s_%s_%s.zip',
            Str::slug((string) config('app.name')) ?: 'site',
            now('UTC')->format('Ymd-His'),
            $media ? 'full' : 'database',
            $origin,
            Str::lower(Str::random(8)),
        );

        $this->store($file, $name);

        return $name;
    }

    private function store(string $file, string $name): void
    {
        $disk = $this->disk();

        // Moved and not copied: the server may not have the space for two
        if ($this->isLocal()) {
            $disk->makeDirectory(self::FOLDER);
            $stored = File::move($file, $disk->path($this->path($name)));
        } else {
            $stream = fopen($file, 'r');
            $stored = $stream !== false && $disk->writeStream($this->path($name), $stream, ['visibility' => 'private']);
            is_resource($stream) && fclose($stream);
        }

        if (! $stored) {
            throw new RuntimeException('The backup could not be stored');
        }
    }

    /**
     * @return iterable<string, SplFileInfo> by path in the folder of the media
     */
    private function mediaFiles(): iterable
    {
        $root = (string) $this->mediaRoot();
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            // Hidden files protect the folder: they belong to the server
            if ($file->isFile() && ! $file->isLink() && ! str_starts_with($file->getFilename(), '.')) {
                yield str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)) => $file;
            }
        }
    }

    private function mediaSize(): int
    {
        $size = 0;

        foreach ($this->mediaFiles() as $file) {
            $size += (int) $file->getSize();
        }

        return $size;
    }

    private function progress(string $step, int $progress): void
    {
        // The screen asks every two seconds
        if (microtime(true) - $this->lastProgress < 1) {
            return;
        }

        $this->lastProgress = microtime(true);
        $this->saveState(['step' => $step, 'progress' => $progress]);
    }

    /**
     * A lock on a file, and not in the cache: the system frees it when the
     * process dies, and a restore replaces the tables of the cache.
     *
     * @return resource|null null when a backup is being made
     */
    private function lock(int $seconds = 2)
    {
        $file = fopen($this->workPath('lock'), 'c');

        if ($file === false) {
            throw new BackupException(BackupException::FAILED, 'Cannot write in '.$this->workPath());
        }

        $until = microtime(true) + $seconds;

        // The screen also takes it, for an instant, to know if it is free
        while (! flock($file, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $until) {
                fclose($file);

                return null;
            }

            usleep(100_000);
        }

        return $file;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function saveState(array $changes): void
    {
        File::replace($this->workPath('state.json'), (string) json_encode([...$this->readState(), ...$changes]));
    }

    /**
     * @return array<string, mixed>
     */
    private function readState(): array
    {
        $file = $this->workPath('state.json');

        return File::exists($file) ? (json_decode(File::get($file), true) ?: []) : [];
    }

    /**
     * @param  resource|null  $from
     */
    private function copy($from, string $to): void
    {
        $output = fopen($to, 'w');

        if ($from === null || $output === false || stream_copy_to_stream($from, $output) === false) {
            throw new BackupException(BackupException::INVALID_FILE, 'The backup could not be read');
        }

        fclose($from);
        fclose($output);
    }

    private function workPath(string $file = ''): string
    {
        $folder = storage_path('app/creopse-backups');
        File::ensureDirectoryExists($folder, 0750);

        return $file === '' ? $folder : $folder.'/'.$file;
    }
}
