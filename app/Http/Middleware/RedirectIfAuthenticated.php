<?php

namespace App\Http\Middleware;

use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use Closure;
use Illuminate\Support\Facades\Auth;

class RedirectIfAuthenticated
{
    use ResponseJSON;

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string|null  $guard
     * @return mixed
     */
    public function handle($request, Closure $next, $guard = null)
    {
        if (Auth::guard($guard)->check()) {
            return $this->response([], Helper::trans('redirect-if-authenticated.handle.already-logged'), 401);
        }

        return $next($request);
    }
}
