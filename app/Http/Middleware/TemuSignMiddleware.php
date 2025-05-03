<?php

namespace App\Http\Middleware;

use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TemuSignMiddleware
{
    private const SIGN_ERROR = ['code' => '100003', 'msg' => 'Authorization failed. Please check your credentials.'];
    private const SIGN_MISSING = ['code' => '100004', 'msg' => 'Authorization failed. Please check your credentials.'];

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
            return response()->json([
                'success' => false,
                'serverTime' => time(),
                'errorCode' => self::SIGN_MISSING['code'],
                'errorMsg' => self::SIGN_MISSING['msg'],
                'result' => []
            ]);
        }

        if (!$this->checkSign($request)) {
            return response()->json([
                'success' => false,
                'serverTime' => time(),
                'errorCode' => self::SIGN_ERROR['code'],
                'errorMsg' => self::SIGN_ERROR['msg'],
                'result' => []
            ]);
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
        return TemuTools::checkSign(json_decode($request->getContent(), true));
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
