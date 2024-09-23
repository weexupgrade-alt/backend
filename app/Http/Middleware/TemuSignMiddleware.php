<?php

namespace App\Http\Middleware;

use App\Services\Temu\Tools\TemuTools;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TemuSignMiddleware
{
    /**
     * 请求数据签名校验 & 响应数据签名添加
     *
     * @param Request $request
     * @param Closure(Request): (Response|JsonResponse) $next
     * @return Response|JsonResponse
     */
    public function handle(Request $request, Closure $next): Response|JsonResponse
    {
        if (!isset($request->all()['sign'])) {
            return response()->json(['errors' => 'Sign Missing'], 401);
        }

        if (!$this->checkSign($request)) {
            return response()->json(['errors' => 'Sign Error'], 401);
        }

        return $next($request);

//        return $this->addSign($response);
    }


    /**
     * @desc 校验签名
     * @param Request $request
     * @return bool
     */
    private function checkSign(Request $request): bool
    {
        return TemuTools::checkSign($request->all());
    }


//    /**
//     * @desc 添加签名
//     * @param JsonResponse|Response $response
//     * @return JsonResponse|Response
//     */
//    private function addSign(JsonResponse|Response $response): JsonResponse|Response
//    {
//        if ($response instanceof JsonResponse) {
//            // 原始数组
//            $content = $response->getOriginalContent();
//            $content['sign'] = TemuTools::makeSign($content);
//            $response->setContent(json_encode($content));
//            return $response;
//        }
//        return $response;
//    }
}
