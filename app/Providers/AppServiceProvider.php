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
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The AI that writes article drafts is whichever one System Settings picks.
        $this->app->bind(AiStream::class, fn () => Ai::stream());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The live site is HTTPS only, so every generated link, canonical and sitemap URL is too.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Settings saved in System Settings win over .env. Before install, or before
        // the settings table is migrated, there's nothing to load.
        if ($this->app->make(Installer::class)->installed()) {
            rescue(fn () => Setting::applyToConfig(), report: false);
        }

        // <x-icon name="…" /> compiles straight to inline SVG: a list page has 100+ icons,
        // and rendering each as a Blade component cost more than the page's queries.
        // (It has to run before Blade turns <x-…> tags into components, hence not Blade::precompiler().)
        Blade::prepareStringsForCompilationUsing(fn (string $template) => Icon::compileTags($template));

        // Every studio screen names the AI picked in System Settings, and knows whether it's ready.
        View::composer('admin.articles.*', fn (ViewInstance $view) => $view->with(['ai' => Ai::name(), 'aiReady' => Ai::ready()]));
    }
}
