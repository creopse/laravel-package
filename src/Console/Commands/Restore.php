<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Models\NewsletterDelivery;
use Creopse\Creopse\Services\Backups\BackupException;
use Creopse\Creopse\Services\Backups\Backups;
use Illuminate\Support\Carbon;
use Throwable;

class Restore extends CreopseCommand
{
    protected $signature = 'creopse:restore
                            {backup? : The name of a backup, or the path of its file}
                            {--force : Do not ask for a confirmation}
                            {--no-media : Leave the media as they are}
                            {--no-plugins : Leave the files of the plugins as they are}
                            {--no-backup : Do not back up the current database first}';

    protected $description = 'Put the database, the plugins and the media of a backup back';

    public function handle(Backups $backups): int
    {
        if ($backups->isRunning()) {
            $this->error('A backup is being made. Wait until it ends.');

            return self::FAILURE;
        }

        $name = $this->argument('backup') ?? $this->ask('Name or path of the backup', $backups->all()->first()['name'] ?? null);

        if (! $name) {
            $this->error('There is no backup to restore.');

            return self::FAILURE;
        }

        try {
            ['zip' => $zip, 'manifest' => $manifest] = $backups->open($name);
        } catch (BackupException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $media = $manifest['media'] && ! $this->option('no-media');
        $date = Carbon::parse($manifest['created_at'])->toDateTimeString();

        $this->line("Backup of {$manifest['site']}, made on {$date}.");
        $this->warn('The whole database is replaced: what was added or changed since is lost.');

        if (! $this->option('force') && ! $this->confirm('Restore this backup?')) {
            $backups->clean();

            return self::FAILURE;
        }

        $safety = null;

        try {
            if (! $this->option('no-backup')) {
                $this->info('Backing up the current database...');
                // It empties the work folder: the backup is opened again below
                $safety = $backups->create(false, Backups::BEFORE_RESTORE);
                ['zip' => $zip] = $backups->open($name);
            }

            $file = $backups->extractDatabase($zip);
        } catch (BackupException $e) {
            $this->error($e->getMessage());
            $this->error('Nothing was changed.');
            $backups->clean();

            return self::FAILURE;
        }

        $this->callSilently('down');

        try {
            $this->info('Restoring the database...');
            $backups->restoreDatabase($file);

            if (! $this->option('no-plugins') && $plugins = $backups->restorePlugins($zip)) {
                $this->line("{$plugins} plugins put back.");
            }

            // The backup may come from an older version
            $this->call('migrate', ['--force' => true]);

            // A campaign that was being sent then would start again
            NewsletterDelivery::whereIn('status', NewsletterDelivery::UNFINISHED)->update(['status' => NewsletterDelivery::STOPPED]);

            if ($media) {
                $this->info('Restoring the media...');
                $this->line("{$backups->restoreMedia($zip)} files put back.");
            }

            $this->callSilently('optimize:clear');
        } catch (Throwable $e) {
            $this->error("The restore failed: {$e->getMessage()}");
            $this->error('The site stays in maintenance mode. Run this command again'.($safety ? ", or go back with: php artisan creopse:restore {$safety} --no-backup" : '').', then php artisan up.');

            return self::FAILURE;
        } finally {
            $zip->close();
            $backups->clean();
        }

        $this->callSilently('up');
        $this->info('The backup is restored. Everyone has to sign in again.');

        if ($safety) {
            $this->line("The database as it was before is kept in {$safety}.");
        }

        return self::SUCCESS;
    }
}
