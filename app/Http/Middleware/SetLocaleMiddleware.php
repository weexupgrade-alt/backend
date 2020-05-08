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
        $langHeader = $request->headers->get('accept-language');
        $browserLang = substr($langHeader, 0, 2);
        $cookieLang = \Cookie::get('language');

        $lang = $browserLang;

        if ($cookieLang) {
            $lang = \Crypt::decryptString($cookieLang);
        }

        if ($lang == 'en') {
            \App::setLocale('en');
        }

        if (env('DUSK')) {
            \App::setLocale('zh_CN');
        }

        return $next($request);
    }
}
