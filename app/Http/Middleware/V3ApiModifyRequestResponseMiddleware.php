<?php

namespace App\Http\Middleware;

use Closure;
use App\Http\Controllers\Api\V3\Strategy\StrategyManager;
use Illuminate\Support\Facades\Auth;

class V3ApiModifyRequestResponseMiddleware
{
    protected StrategyManager $strategyManager;

    public function __construct(StrategyManager $strategyManager)
    {
        $this->strategyManager = $strategyManager;
    }

    public function handle($request, Closure $next)
    {
        // 获取策略
        $userId = Auth::user() ? Auth::user()->id : null;
        $ip = $request->ip();
        // 正则表达式匹配 // 含有 User
        $regexPattern = '/User/';
        $strategies = $this->strategyManager->getStrategies($userId, $ip, $regexPattern);

        // 修改请求
        foreach ($strategies as $strategy) {
            if (method_exists($strategy, 'modifyRequest')) {
                $request->merge($strategy->modifyRequest($request->all()));
            }
        }

        $response = $next($request);

        // 修改响应
        foreach ($strategies as $strategy) {
            if (method_exists($strategy, 'modifyResponse')) {
                $content = json_decode($response->getContent(), true);
                $modifiedContent = $strategy->modifyResponse($content);
                $response->setContent(json_encode($modifiedContent));
            }
        }

        return $response;
    }
}
