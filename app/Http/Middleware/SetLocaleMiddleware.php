<?php

namespace App\Http\Middleware;

use Closure;

class SetLocaleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $requestLang = $request->input('language');
        $lang = $requestLang ?: $request->headers->get('language');

        if ($lang == 'en_US') {
            \App::setLocale('en_US');
        }

        if ($lang == 'zh_CN') {
            \App::setLocale('zh_CN');
        }

        return $next($request);
    }
}
