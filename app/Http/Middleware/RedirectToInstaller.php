<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Runs before the web stack so a fresh copy with no .env reaches the installer instead of erroring. */
class RedirectToInstaller
{
    public function __construct(private Installer $installer) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->installer->installed() || $request->is('install', 'install/*')) {
            return $next($request);
        }

        return redirect('/install');
    }
}
