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

// Windows Defender scans each freshly compiled view on first read, which can take seconds.
// view:cache writes them under a differently spelled path, so the site would recompile anyway.
Artisan::command('views:warm', function () {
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

    $this->info("{$count} views compiled and read.");
})->purpose('Compile every view ahead of time and let the virus scanner check them');

Artisan::command('directory:fill-locations', function () {
    $filled = \App\Support\Geography::fillDirectory();
    $this->info("Filled city and council on {$filled['venues']} venues and {$filled['clubs']} clubs.");
})->purpose('Fill blank city and council on venues and clubs from their postcode');
