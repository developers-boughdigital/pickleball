<?php

namespace App\Http\Middleware;

use App\Support\Articles\Studio;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A separate studio is limited to the roles picked in System Settings. Screens still check their own permissions. */
class EnsureStudioAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Studio::opens($request->user()), 403, 'Your role doesn’t have access to the article studio. Ask the Platform admin to add it in System Settings.');

        return $next($request);
    }
}
