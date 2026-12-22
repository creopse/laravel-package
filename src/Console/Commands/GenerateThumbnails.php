<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Services\ImageVariants;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class GenerateThumbnails extends CreopseCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'creopse:generate-thumbnails
                            {--force : Create them again even if they are up to date}
                            {--path= : Specific path in storage/app/public}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create the thumbnails and the WebP copies of all the images';

    /**
     * Execute the console command.
     */
    public function handle(ImageVariants $variants)
    {
        if (config('creopse.images.webp', true) && ! ImageVariants::canWriteWebp()) {
            $this->warn('The GD extension of this server cannot write WebP images: only the thumbnails will be created.');
        }

        $images = collect(Storage::disk('public')->allFiles($this->option('path') ?: ''))
            ->filter(fn (string $file) => ImageVariants::supports($file));

        if ($images->isEmpty()) {
            $this->warn('No images found.');

            return Command::SUCCESS;
        }

        $this->info("{$images->count()} image(s) found");

        $bar = $this->output->createProgressBar($images->count());
        $bar->start();

        $generated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($images as $image) {
            $result = $variants->generate($image, (bool) $this->option('force'));

            $generated += $result['generated'];
            $skipped += $result['skipped'];

            if ($result['error']) {
                $errors[] = "{$image}: {$result['error']}";
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        foreach ($errors as $error) {
            $this->error($error);
        }

        $this->table(
            ['Status', 'Count'],
            [
                ['Generated', $generated],
                ['Skipped (up to date)', $skipped],
                ['Errors', count($errors)],
            ]
        );

        return Command::SUCCESS;
    }
}
