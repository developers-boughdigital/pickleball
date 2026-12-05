<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('localities:import {file? : CSV to load instead of database/data/localities.csv}', function (?string $file = null) {
    $count = \App\Support\Geography::importLocalities($file);
    $this->info("Loaded {$count} suburbs.");
})->purpose('Load the suburb, postcode, council and city lookup');

// Windows Defender scans each PHP file the first time it's read after a reboot or a
// signature update, and a single admin page can pull in hundreds of them, so the first
// visit to each screen takes seconds. Reading everything here gets the scanning done
// in one go. view:cache doesn't help with views: it writes them under a differently
// spelled path, so the site would compile them again anyway.
Artisan::command('views:warm', function () {
    $started = microtime(true);
    $classes = 0;

    // Every class the autoloader knows about (framework, packages and app), plus the
    // helper files it loads on every request.
    $files = array_merge(
        array_values(require base_path('vendor/composer/autoload_classmap.php')),
        array_values(require base_path('vendor/composer/autoload_files.php')),
    );
    foreach (array_unique($files) as $file) {
        if (is_file($file)) {
            file_get_contents($file);
            $classes++;
        }
    }

    $finder = app('view')->getFinder();
    $compiler = app('blade.compiler');
    $root = resource_path('views');
    $count = 0;

    foreach (\Illuminate\Support\Facades\File::allFiles($root) as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }
        $name = str_replace(['/', '\\'], '.', substr($file->getRelativePathname(), 0, -strlen('.blade.php')));
        $path = $finder->find($name);
        if ($compiler->isExpired($path)) {
            $compiler->compile($path);
        }
        file_get_contents($compiler->getCompiledPath($path));
        $count++;
    }

    $seconds = round(microtime(true) - $started, 1);
    $this->info("{$classes} PHP files and {$count} views read in {$seconds}s.");
})->purpose('Read every PHP file and compiled view up front so the virus scanner checks them now, not on page visits');

Artisan::command('articles:demo {--remove : Take the demo articles out again}', function () {
    if ($this->option('remove')) {
        $this->info(\Database\Seeders\DemoArticlesSeeder::remove().' demo articles removed.');

        return;
    }

    $this->info('Adding demo articles (downloading photos, about a minute)...');
    $this->callSilent('db:seed', ['--class' => \Database\Seeders\DemoArticlesSeeder::class, '--force' => true]);
    $this->info(\App\Models\Article::where('calendar_id', 'like', 'ED-9%')->count().' demo articles added, with calendar plans.');
})->purpose('Add demo articles with photos and dates, for trying the list, paging and calendar');

Artisan::command('directory:fill-locations', function () {
    $filled = \App\Support\Geography::fillDirectory();
    $this->info("Filled city and council on {$filled['venues']} venues and {$filled['clubs']} clubs.");
})->purpose('Fill blank city and council on venues and clubs from their postcode');
