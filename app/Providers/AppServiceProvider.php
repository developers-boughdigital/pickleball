<?php

namespace App\Providers;

use App\Models\Setting;
use App\Support\Articles\Ai;
use App\Support\Articles\AiStream;
use App\Support\Icon;
use App\Support\Installer;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Provider comes from System Settings.
        $this->app->bind(AiStream::class, fn () => Ai::stream());
    }

    public function boot(): void
    {
        // The live site is HTTPS only, so canonicals and sitemap URLs have to be too.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Saved settings override .env. The table may not exist yet before install or migrations.
        if ($this->app->make(Installer::class)->installed()) {
            rescue(fn () => Setting::applyToConfig(), report: false);
        }

        // <x-icon> compiles straight to inline SVG: list pages have 100+ icons and components were slower than the queries.
        // Has to run before Blade turns <x-...> tags into components, so Blade::precompiler() is too late.
        Blade::prepareStringsForCompilationUsing(fn (string $template) => Icon::compileTags($template));

        View::composer('admin.articles.*', fn (ViewInstance $view) => $view->with(['ai' => Ai::name(), 'aiReady' => Ai::ready()]));
    }
}
