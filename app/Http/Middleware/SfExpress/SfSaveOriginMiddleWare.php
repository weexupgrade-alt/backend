<?php

namespace App\Http\Middleware\SfExpress;

use App\Helper;
use App\Services\Global\SnowflakeService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SfSaveOriginMiddleWare
{
    /**
     * 保存原始请求日志
     *
     * @param  Request                                        $request
     * @param  Closure(Request): (Response|RedirectResponse)  $next
     *
     * @return Response|RedirectResponse|JsonResponse
     */
    public function handle(Request $request, Closure $next): Response|RedirectResponse|JsonResponse
    {
        // 验签证 & 解析xml 后保存请求日志
        Helper::writeLog('sf-request-response', $this->getOriginRequest($request));
        return $next($request);
    }

    /**
     * @desc 获取原始请求日志数据
     *
     * @param  Request  $request
     *
     * @return array
     */
    private function getOriginRequest(Request $request): array
    {
        $requestId = SnowflakeService::getInstance()->getRequestId();

        return [
            'append'  => [
                'request_id' => $requestId,
                'url'        => $request->getUri(),
                'user_id'    => auth()->id() ?? 0
            ],
            'request' => $request->all()
        ];
    }
}
