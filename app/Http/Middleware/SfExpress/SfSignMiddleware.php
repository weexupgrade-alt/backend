<?php

namespace App\Http\Middleware\SfExpress;

use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

class SfSignMiddleware
{
    private array $needCheckSign = [
        // 'sf.commodity-create',
        // 'sf.users-store',
        // 'sf.order-create-with-label',
        // 'sf.inbound-order-store',
        // 'sf.inbound-order-cancel',
        // 'sf.order-cancel',
    ];


    /**
     * 处理顺丰接口验签
     *
     * @param  Request                                        $request
     * @param  Closure(Request): (Response|RedirectResponse)  $next
     *
     * @return JsonResponse|RedirectResponse|Response
     */
    public function handle(Request $request, Closure $next): Response|JsonResponse|RedirectResponse
    {
        $routeName = Route::currentRouteName() ?? '';

        // 不需要验签的接口直接放行
        if (!in_array($routeName, $this->needCheckSign)) {
            return $next($request);
        }

        $dataDigest = $request->post('data_digest');
        $logisticsInterface = $request->post('logistics_interface');

        // 缺少必要参数
        if (!$dataDigest || !$logisticsInterface) {
            return SfTools::errorResponse(
                $routeName,
                SfExpressController::ERROR_MISSING_REQUIRED,
                'data_digest or logistics_interface missing'
            );
        }

        // 验签失败
        if (!SfTools::checkSign($logisticsInterface, $dataDigest)) {
            return SfTools::errorResponse($routeName, SfExpressController::ERROR_INVALID_SIGNATURE);
        }

        // 设置顺丰的语言环境为英文
        app()->setLocale('en_US');

        return $next($request);
    }
}
