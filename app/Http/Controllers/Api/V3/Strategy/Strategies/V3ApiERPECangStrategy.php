<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;

class V3ApiERPECangStrategy implements ModifyStrategy
{
    /**
     * @throws \Exception
     */
    public function modifyRequest(array $request): array
    {
        // 易仓 关闭 头程 相关接口 ，请求的如下接口则返回 该接口未开放
        if (
            request()->getRequestUri() !== null
            &&
            str_starts_with(request()->getRequestUri(), '/api/v3/inbound-orders')
        ) {
            throw new ApiV3Exception('该接口暂未开放');
        }
        return $request;
    }

    public function modifyResponse($response)
    {
        return $response;
    }
}
