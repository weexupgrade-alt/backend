<?php

namespace App\Http\Middleware\SfExpress;

use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SfSignMiddleware
{
    private array $needCheckSign = [
        // 'sf.commodity-create'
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
        $routeName = $request->route()->getName();/**@phpstan-ignore-line */

        // 不需要验签的接口直接放行
        if (!in_array($routeName, $this->needCheckSign)) {
            return $next($request);
        }

        $dataDigest = $request->post('data_digest');
        $logisticsInterface = $request->post('logistics_interface');

        // 缺少必要参数
        if (!$dataDigest || !$logisticsInterface) {
            return $this->errorResponse(
                $routeName,
                SfExpressController::ERROR_MISSING_REQUIRED,
                'data_digest or logistics_interface missing'
            );
        }

        // 验签失败
        if (!SfTools::checkSign($logisticsInterface, $dataDigest)) {
            return $this->errorResponse($routeName, SfExpressController::ERROR_INVALID_SIGNATURE);
        }

        return $next($request);
    }


    /**
     * @desc 返回错误响应
     *
     * @param  string  $routeName
     * @param  array   $error
     * @param  string  $extraMessage
     *
     * @return Response|JsonResponse|RedirectResponse
     */
    private function errorResponse(string $routeName, array $error, string $extraMessage = ''): Response|JsonResponse|RedirectResponse
    {
        $xml = SfTools::arrayToXml([
            'Response' => [
                '_attr' => [
                    'service' => SfExpressController::getServiceNameByRoute($routeName),
                    'lang'    => 'en_US'
                ],
                'Head'  => 'ERR',
                'Error' => [
                    '_attr' => ['code' => $error['code']],
                    '_text' => $error['message'] . ($extraMessage ? " ($extraMessage)" : '')
                ]
            ]
        ]);

        return response($xml)->header('Content-Type', 'application/xml');
    }
}
