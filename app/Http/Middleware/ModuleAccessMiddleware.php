<?php

namespace App\Http\Middleware;

use App\Support\ModuleAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ModuleAccessMiddleware
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $access = $request->user()
            ? ModuleAccess::enforceFor($request->user()->role, (array) ModuleAccess::ensureFor($request->user()))
            : [];

        abort_unless(
            $request->user() && ($access[$module] ?? false),
            403,
            'You do not have access to this module.'
        );

        return $next($request);
    }
}
