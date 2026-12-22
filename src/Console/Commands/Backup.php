<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Services\Backups\BackupException;
use Creopse\Creopse\Services\Backups\Backups;

class Backup extends CreopseCommand
{
    protected $signature = 'creopse:backup
                            {--database-only : Leave the media out}
                            {--scheduled : Only when an automatic backup is due, as set in the admin panel}';

    protected $description = 'Back up the database and the media of the site';

    public function handle(Backups $backups): int
    {
        $scheduled = (bool) $this->option('scheduled');

        if ($scheduled) {
            $backups->noteScheduler();

            if (! $backups->isDue()) {
                return self::SUCCESS;
            }
        }

        try {
            $name = $backups->create(
                $scheduled ? $backups->settings()['media'] : ! $this->option('database-only'),
                $scheduled ? Backups::AUTOMATIC : Backups::MANUAL,
            );
        } catch (BackupException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Backup made: {$name}");

        return self::SUCCESS;
    }
}
