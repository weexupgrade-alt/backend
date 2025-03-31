<?php

namespace App\Http\Middleware;

use App\Services\Global\QueryFilter\FeatureFilter\FeatureFilterService;
use Closure;
use Illuminate\Http\Request;

class FeatureFilterMiddleware
{
    /**
     * @param Request $request
     * @param Closure $next
     * @return bool|\Illuminate\Http\JsonResponse|mixed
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
