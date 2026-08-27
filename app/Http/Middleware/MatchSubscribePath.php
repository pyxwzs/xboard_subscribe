<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * URL must be /{subscribe_path}/{token} where subscribe_path
 * comes only from v2_settings (admin). No /s fallback.
 */
class MatchSubscribePath
{
    public function handle(Request $request, Closure $next)
    {
        $expected = subscribe_service_path();
        if ($expected === '') {
            abort(404);
        }

        $any = trim((string) $request->route('any'), '/');
        $prefix = $expected . '/';

        if (!str_starts_with($any, $prefix)) {
            abort(404);
        }

        $token = substr($any, strlen($prefix));
        if ($token === '' || str_contains($token, '/')) {
            abort(404);
        }

        $request->route()->setParameter('token', $token);

        return $next($request);
    }
}
