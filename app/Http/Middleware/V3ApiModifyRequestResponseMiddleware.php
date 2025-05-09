<?php

namespace App\Http\Middleware;

use Closure;
use App\Http\Controllers\Api\V3\Strategy\StrategyManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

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
        $erpName = $request->erpName ?? null;
        // 正则表达式匹配 // 含有 User 或者 ERP 的字符串
        $regexPattern = '/User/';
        $strategies = $this->strategyManager->getStrategies($userId, $ip, $regexPattern, $erpName);

        // 修改请求
        foreach ($strategies as $strategy) {
            if (method_exists($strategy, 'modifyRequest')) {
                $request->merge($strategy->modifyRequest($request->all()));
            }
        }

        try {
            $response = $next($request);
        } catch (\Exception $e) {
            Log::error('Error in $next($request): ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            throw $e;
        }

        // 修改响应
        foreach ($strategies as $strategy) {
            try {
                if (method_exists($strategy, 'modifyResponse')) {
                    $content = json_decode($response->getContent(), true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $modifiedContent = $strategy->modifyResponse($content);
                        $response->setContent(json_encode($modifiedContent));
                    }
                }
            } catch (\Exception $e) {
                Log::error('Error in modifyResponse: ' . $e->getMessage());
                throw $e;
            }
        }

        return $response;
    }
}
