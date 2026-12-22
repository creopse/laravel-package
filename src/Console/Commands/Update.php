<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Console\Concerns\PublishesSiteFiles;
use Illuminate\Support\Facades\File;

class Update extends CreopseCommand
{
    use PublishesSiteFiles;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'creopse:update
                            {--no-migrate : Leave the database as it is}
                            {--no-images : Do not create the missing copies of the images}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update the admin panel and the database of a site after a new version of Creopse';

    /**
     * Execute the console command.
     *
     * The files of the site itself (resources/, routes/, config/...) are left
     * alone: only creopse:install replaces them.
     */
    public function handle(): int
    {
        if (! File::exists(config_path('creopse.php'))) {
            $this->error('Creopse is not installed here. Run php artisan creopse:install first.');

            return self::FAILURE;
        }

        $this->info('Updating the admin panel, its settings are kept...');
        $this->publishAdmin(true);
        $this->removeDefaultRobotsFile();
        $this->callSilently('vendor:publish', ['--tag' => 'creopse-storage-hardening']);

        if (! $this->option('no-migrate')) {
            $this->info('Updating the database...');

            // Without anyone to answer, as in a deployment script, the
            // command itself is the agreement to migrate in production
            $status = $this->call('migrate', ['--force' => ! $this->input->isInteractive()]);

            if ($status !== self::SUCCESS) {
                $this->error('The database was not updated. Run php artisan migrate, then this command again.');

                return self::FAILURE;
            }

            $this->callSilently('permissions:sync');
        }

        if (! $this->option('no-images')) {
            $this->info('Creating the missing copies of the images...');
            $this->call('creopse:generate-thumbnails');
        }

        $this->info('Clearing the caches...');
        $this->callSilently('optimize:clear');

        $this->info('Creopse is up to date. The files of the site were not changed: see the changelog for what to check in them.');

        return self::SUCCESS;
    }
}
