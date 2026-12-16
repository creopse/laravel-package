<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Helpers\InstallationState;
use Exception;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class Install extends CreopseCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'creopse:install
                            {--t|template=vue : Selects the frontend template (vue or react)}
                            {--no-force : Keep every existing file, only add the missing ones}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Install creopse package';

    /**
     * SHA-256 of the APP_KEYs that earlier versions shipped in their .env
     * templates. They are public, so a site must never use them.
     */
    protected const LEAKED_APP_KEY_HASHES = [
        'bc451d9fcc60344e0d746a06ba780d386ad24127fc3eb3174877ccdac5e555c3', // until June 2026
        '8592db0f1c3e26b8148057912c17123fa06d0808de88c0d036c8d5715690e171', // since June 2026
    ];

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $force = ! $this->option('no-force');
        $template = strtolower($this->option('template'));

        if (! in_array($template, ['vue', 'react'])) {
            $this->error("Invalid template: {$template}. Accepted values: vue, react.");

            return 1;
        }

        // Published by the first installation only
        $alreadyInstalled = File::exists(config_path('creopse.php'));

        if ($alreadyInstalled && $force) {
            $this->warn('Creopse is already installed here: resources/, routes/, database/migrations and database/seeders will be deleted and replaced, along with the other files the package provides (config/, app/Models, package.json...).');
            $this->warn('Commit or back up your changes first, or use --no-force to keep every existing file.');

            if ($this->input->isInteractive()) {
                if (! $this->canAsk()) {
                    $this->error('No terminal to ask for a confirmation. Use --no-interaction to replace these files, or --no-force to keep them.');

                    return self::FAILURE;
                }

                if (! $this->confirm('Continue?')) {
                    return self::FAILURE;
                }
            }
        }

        $this->info('Starting package installation...');

        if ($force) {
            $this->deleteReplacedFiles();
        }

        // Step 2: Publish configuration files
        $this->info("\nPublishing configuration files...");
        $this->call('vendor:publish', [
            '--tag' => 'creopse-config',
            '--force' => $force,
        ]);
        $this->call('vendor:publish', [
            '--tag' => 'creopse-auth-config',
            '--force' => $force,
        ]);
        $this->call('vendor:publish', [
            '--tag' => 'creopse-permission-config',
            '--force' => $force,
        ]);
        $this->call('vendor:publish', [
            '--tag' => 'creopse-cache-config',
            '--force' => $force,
        ]);
        $this->call('vendor:publish', [
            '--tag' => 'creopse-broadcasting-config',
            '--force' => $force,
        ]);
        $this->call('vendor:publish', [
            '--tag' => 'creopse-database-config',
            '--force' => $force,
        ]);
        $this->call('vendor:publish', [
            '--tag' => 'creopse-inertia-config',
            '--force' => $force,
        ]);

        // Step 3: Publish public assets
        $this->info('Publishing public assets...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-public',
            '--force' => $force,
        ]);

        // Step 4: Publish resources
        $this->info('Publishing resources...');
        if ($template === 'react') {
            $this->call('vendor:publish', [
                '--tag' => 'creopse-react-resources',
                '--force' => $force,
            ]);
        } else {
            $this->call('vendor:publish', [
                '--tag' => 'creopse-resources',
                '--force' => $force,
            ]);
        }

        // Step 5: Publish translations
        $this->info('Publishing translations...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-translations',
            '--force' => $force,
        ]);

        // Step 6: Publish middlewares
        $this->info('Publishing inertia middleware...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-inertia-middleware',
            '--force' => $force,
        ]);
        $this->info('Publishing other middlewares...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-installation-middlewares',
            '--force' => $force,
        ]);

        // Step 7: Publish other files (e.g., routes, controllers)
        $this->info('Publishing other files...');
        $this->publishProjectFiles($force && ! $alreadyInstalled);
        $this->call('vendor:publish', [
            '--tag' => 'creopse-other-files',
            '--force' => $force,
        ]);

        if ($template === 'react') {
            $this->call('vendor:publish', [
                '--tag' => 'creopse-react-files',
                '--force' => $force,
            ]);
        }

        // Step 8: Publish providers
        $this->info('Publishing providers...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-providers',
            '--force' => $force,
        ]);

        // Step 9: Publish routes
        $this->info('Publishing routes...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-routes',
            '--force' => $force,
        ]);

        // Step 10: Publish controllers
        $this->info('Publishing controllers...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-controllers',
            '--force' => $force,
        ]);

        // Step 11: Publish models
        $this->info('Publishing models...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-models',
            '--force' => $force,
        ]);

        // Step 12: Publish enums
        $this->info('Publishing enums...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-enums',
            '--force' => $force,
        ]);

        // Step 13: Publish subscriber profile factory
        $this->info('Publishing subscriber profile factory...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-subscriber-profile-factory',
            '--force' => $force,
        ]);

        // Step 14: Publish database seeder
        $this->info('Publishing database seeder...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-database-seeder',
            '--force' => $force,
        ]);

        // Step 15: Publish bootstrap files
        $this->info('Publishing bootstrap files...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-bootstrap-files',
            '--force' => $force,
        ]);

        // Step 16: Publish admin
        $this->info('Publishing creopse admin...');
        $this->publishAdmin($force);

        // Open the configuration wizard. Created here only, and never shipped
        // with the admin, so that republishing it cannot reopen the installer.
        if (InstallationState::isCompleted()) {
            $this->warn('This site is already installed, the configuration wizard stays closed.');
        } else {
            File::ensureDirectoryExists(dirname(InstallationState::lockPath()));
            File::put(InstallationState::lockPath(), '');
        }

        // Step 17: Publish agents skills
        $this->info('Publishing agents skills...');
        if ($template === 'react') {
            $this->call('vendor:publish', [
                '--tag' => 'creopse-react-agents-skills',
                '--force' => $force,
            ]);
        } else {
            $this->call('vendor:publish', [
                '--tag' => 'creopse-vue-agents-skills',
                '--force' => $force,
            ]);
        }

        // Step 18: Install pnpm dependencies
        $this->info('Installing pnpm dependencies...');
        $this->runProcess(['pnpm', 'i']);

        // Step 19: Generate app key
        $this->info('Generating app key...');
        $this->ensureAppKey();

        try {
            // Step 20: Clear config
            $this->info('Clearing config...');
            $this->call('config:clear');
        } catch (Exception $e) {
            //
        }

        // Step 21: Update composer dependencies. A composer.json that differs
        // from ours was kept as is, so its locked versions must not move.
        if ($this->usesPackageComposerFile()) {
            $this->info('Updating composer dependencies...');
            $this->runProcess(['composer', 'update']);
        } else {
            $this->info('composer.json was kept, skipping composer update.');
        }

        // Step 22: Link storage folder to public folder
        $this->info('Linking storage folder to public folder...');
        $this->call('storage:link');

        // Step 22b: Harden the now-public storage disk against uploaded
        // files being executed as scripts (Apache only - see README for
        // the Nginx equivalent).
        $this->info('Hardening the public storage disk against script execution...');
        $this->call('vendor:publish', [
            '--tag' => 'creopse-storage-hardening',
        ]);

        // Step 23: Clear cache
        $this->info('Clearing cache...');
        $this->call('cache:clear');

        // Step 24: Run migrations
        // $this->info('Running migrations...');
        // $this->call('migrate');

        // Step 25: Run seeders
        // $this->info('Running seeders...');
        // $this->call('db:seed');

        $this->info('Creopse package installation completed successfully!');
    }

    /**
     * Whether someone can answer a question. When the output is captured, as
     * the Creopse CLI does, the question would be invisible and wait forever.
     */
    protected function canAsk(): bool
    {
        return stream_isatty(STDIN);
    }

    /**
     * Delete what the package replaces.
     */
    private function deleteReplacedFiles(): void
    {
        // List of files to delete
        $filesToDelete = [
            base_path('tailwind.config.js'),
            base_path('postcss.config.js'),
            base_path('vite.config.js'),
            base_path('routes/api.php'),
            base_path('routes/web.php'),
        ];
        // List of folders to delete
        $foldersToDelete = [
            base_path('resources'),
        ];
        // List of folders files to delete
        $foldersFilesToDelete = [
            database_path('migrations'),
            database_path('seeders'),
        ];
        // Delete files
        foreach ($filesToDelete as $file) {
            if (File::exists($file)) {
                File::delete($file);
                $this->info("Deleted file: $file");
            } else {
                $this->info("File not found: $file");
            }
        }
        // Delete folders
        foreach ($foldersToDelete as $folder) {
            if (File::isDirectory($folder)) {
                File::deleteDirectory($folder);
                $this->info("Deleted folder: $folder");
            } else {
                $this->warn("Folder not found: $folder");
            }
        }
        // Delete folders files
        foreach ($foldersFilesToDelete as $folder) {
            try {
                $files = File::files($folder);

                foreach ($files as $file) {
                    if (! File::delete($file)) {
                        throw new Exception("\nFailed to delete file: $file");
                    }
                }

                echo "\nAll files in the folder $folder have been deleted.";
            } catch (Exception $e) {
                echo 'Error: '.$e->getMessage();
            }
        }
    }

    /**
     * Publish the admin panel, keeping the settings a site already has there.
     *
     * public/creopse is ignored by git: an API URL put back to the example
     * domain would break the admin panel without showing in any diff.
     */
    private function publishAdmin(bool $force): void
    {
        $settings = [];

        foreach (['config.jsonc', '.htaccess'] as $file) {
            $path = public_path("creopse/{$file}");

            if (File::exists($path)) {
                $settings[$path] = File::get($path);
            }
        }

        $this->call('vendor:publish', [
            '--tag' => 'creopse-admin',
            '--force' => $force,
        ]);

        foreach ($settings as $path => $content) {
            File::put($path, $content);
        }
    }

    /**
     * Publish the files that belong to the project (.env, composer.json...).
     */
    private function publishProjectFiles(bool $overwrite): void
    {
        $env = base_path('.env');
        $backup = base_path('.env.backup');

        if ($overwrite && File::exists($env) && ! File::exists($backup)) {
            File::copy($env, $backup);
            $this->info('Previous .env saved as .env.backup.');
        }

        $this->call('vendor:publish', [
            '--tag' => 'creopse-project-files',
            '--force' => $overwrite,
        ]);
    }

    /**
     * Give the site its own APP_KEY, unless it already has one.
     *
     * key:generate cannot do it: it looks for the key loaded when the command
     * started, which is not the one of the .env file published meanwhile.
     */
    private function ensureAppKey(): void
    {
        $path = base_path('.env');

        if (! File::exists($path)) {
            $this->warn('No .env file found, run php artisan key:generate once it is created.');

            return;
        }

        $content = File::get($path);
        preg_match('/^APP_KEY=[ \t"\']*([^\s"\'#]*)/m', $content, $matches);
        $current = $matches[1] ?? '';

        if ($current !== '') {
            if (in_array(hash('sha256', $current), static::LEAKED_APP_KEY_HASHES, true)) {
                $this->error('This site uses a public APP_KEY shipped with earlier versions of Creopse. Run php artisan key:generate: users will have to sign in again, and data encrypted with the old key will be unreadable.');
            }

            return;
        }

        $line = 'APP_KEY=base64:'.base64_encode(Encrypter::generateKey((string) config('app.cipher')));

        File::put($path, $matches === []
            ? rtrim($content).PHP_EOL.$line.PHP_EOL
            : preg_replace('/^APP_KEY=.*$/m', $line, $content, 1));

        $this->info('Application key set successfully.');
    }

    /**
     * Whether the project's composer.json is the one the package provides.
     */
    private function usesPackageComposerFile(): bool
    {
        $source = array_search(
            base_path('composer.json'),
            ServiceProvider::pathsToPublish(null, 'creopse-project-files'),
            true
        );

        return $source !== false
            && File::exists(base_path('composer.json'))
            && File::json($source) === File::json(base_path('composer.json'));
    }

    /**
     * Run an external command in the project, and fail with its output.
     *
     * @param  array<int, string>  $command
     */
    protected function runProcess(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(900);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        echo $process->getOutput();
    }
}
