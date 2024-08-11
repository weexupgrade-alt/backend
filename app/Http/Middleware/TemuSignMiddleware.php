<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use function AlibabaCloud\Client\json;

class TemuSignMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure(Request): (Response|RedirectResponse) $next
     * @return JsonResponse
     */
    public function handle(Request $request, Closure $next): JsonResponse
    {
        $this->checkSign($request);
        $response = $next($request);
        return $this->addSign($response);
    }


    // 检查签名
    private function checkSign(Request $request)
    {
       // TODO: 检查签名
    }


    // 添加签名
    private function addSign(JsonResponse $response): JsonResponse
    {
        // 原始数组
//        $content = $response->getOriginalContent();
//        // TODO: 添加签名
//        $content['sign'] = 'sign';
//        $response->setContent(json_encode($content));
        return $response;
    }
}
