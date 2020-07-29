<?php

namespace App\Http\Middleware;

use Closure;

class AssignGuardMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next, $guard = null)
    {
        $urlToken = $request->input('token');

        if ($urlToken) {
            $request->headers->set('authorization', 'Bearer '.$urlToken);
        }

        if ($guard != null)
            auth()->shouldUse($guard);
        return $next($request);
    }
}
