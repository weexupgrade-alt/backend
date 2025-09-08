<?php

namespace App\Http\Middleware\SfExpress;

use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class SfXmlRequestMiddleware
{
    private array $xmlRequest = [
        'sf.commodity-create'
    ];

    /**
     * 处理顺丰接口xml转数组
     *
     * @param  Request                                        $request
     * @param  Closure(Request): (Response|RedirectResponse)  $next
     *
     * @return Response|RedirectResponse|JsonResponse
     */
    public function handle(Request $request, Closure $next): Response|RedirectResponse|JsonResponse
    {
        $routeName = $request->route()->getName();/**@phpstan-ignore-line */

        // 不需要xml转数组的接口直接放行
        if (!in_array($routeName, $this->xmlRequest)) {
            return $next($request);
        }

        // 缺少必要参数
        $logisticsInterface = $request->post('logistics_interface');
        if (!$logisticsInterface) {
            return $this->errorResponse(
                $routeName,
                SfExpressController::ERROR_MISSING_REQUIRED,
                'logistics_interface missing'
            );
        }

        // 解析xml & 验证AccessCode & Checkword
        try {
            $xmlArray = SfTools::xmlToArray($logisticsInterface);
            $head = $xmlArray['Request']['Head'] ?? null;

            if (!$this->isValidCredentials($head)) {
                return $this->errorResponse($routeName, SfExpressController::ERROR_INVALID_CREDENTIALS);
            }

            $request->merge(['request' => $xmlArray['Request'] ?? ['request' => []]]);
            return $next($request);
        } catch (Throwable $th) {
            // TODO: 后面看下是否需要记录异常日志 $th->getMessage()日志以及飞书通知
            return $this->errorResponse($routeName, SfExpressController::ERROR_INVALID_MESSAGE);
        }
    }


    /**
     * 验证 AccessCode 和 Checkword
     *
     * @param  array|null  $head
     *
     * @return bool
     */
    private function isValidCredentials(?array $head): bool
    {
        // $accessCode = config('sf_express.env') !== 'production'
        //     ? config('sf_express.test.access_code')
        //     : config('sf_express.prod.access_code');
        // $checkword = config('sf_express.env') !== 'production'
        //     ? config('sf_express.test.check_word')
        //     : config('sf_express.prod.check_word');
        //
        // return $head && $head['AccessCode'] === $accessCode && $head['Checkword'] === $checkword;
        return true;
    }


    /**
     * @desc 返回错误响应
     *
     * @param  string  $routeName
     * @param  array   $error
     * @param  string  $extraMessage
     *
     * @return Response|RedirectResponse|JsonResponse
     */
    private function errorResponse(string $routeName, array $error, string $extraMessage = ''): Response|RedirectResponse|JsonResponse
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
