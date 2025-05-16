<?php

namespace App\Http\Controllers\Api\V3\Strategy\Strategies;

use App\Exceptions\ApiV3Exception;
use Illuminate\Support\Facades\Route;

class V3ApiERPECangStrategy implements ModifyStrategy
{
    /**
     * 不允许访问的路由名称列表
     */
    protected array $disabledRoutes = [
        'api.v3.inbound-order.store',
        'api.v3.inbound-order.show',
        'api.v3.inbound-order.index',
        'api.v3.inbound-order.update',
        'api.v3.inbound-order.destroy',
    ];
    /**
     * @throws \Exception
     */
    public function modifyRequest(array $request): array
    {
        // 易仓 关闭 头程 相关接口 ，请求的如下接口则返回 该接口未开放
        $routeName = Route::currentRouteName();

        if (in_array($routeName, $this->disabledRoutes, true)) {
            throw new ApiV3Exception('该接口暂未开放');
        }
        return $request;
    }

    public function modifyResponse($response)
    {
        return $response;
    }
}
