<?php

namespace App\Http\Middleware;

use App\Services\FeatureFilter\FeatureFilterService;
use Closure;
use Illuminate\Http\Request;

class FeatureFilterMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse) $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $featureFilterService = new FeatureFilterService($request);
        $nextRet = $featureFilterService->resolve();
        if ($nextRet !== true) {
            return $nextRet;
        }
        return $next($request);
    }
}
