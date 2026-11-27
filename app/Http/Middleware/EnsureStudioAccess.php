<?php

namespace App\Http\Middleware;

use App\Support\Articles\Studio;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A separate article studio is only for the roles the Platform admin picked
 * (System Settings). Each screen still checks its own Articles permission.
 */
class EnsureStudioAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Studio::opens($request->user()), 403, 'Your role doesn’t have access to the article studio. Ask the Platform admin to add it in System Settings.');

        return $next($request);
    }
}
