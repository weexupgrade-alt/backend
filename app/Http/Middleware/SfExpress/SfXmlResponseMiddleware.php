<?php

namespace App\Http\Middleware\SfExpress;

use App\Helper;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\SnowflakeService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

class SfXmlResponseMiddleware
{
    private array $xmlResponse = [
        'sf.commodity-create',
        'sf.users-store',
        'sf.order-create-with-label',
        'sf.inbound-order-store',
        'sf.inbound-order-cancel',
        'sf.order-cancel',
    ];

    /**
     * 转换指定接口的响应为XML格式 && 记录原始json&xml日志
     *
     * @param  Request                                        $request
     * @param  Closure(Request): (Response|RedirectResponse)  $next
     *
     * @return Response|RedirectResponse|JsonResponse
     */
    public function handle(Request $request, Closure $next): Response|RedirectResponse|JsonResponse
    {
        $routeName = Route::currentRouteName() ?? '';

        // 不需要数组转xml的接口直接返回json
        if (!in_array($routeName, $this->xmlResponse)) {
            return $next($request);
        }

        $response = $next($request);
        /** @var JsonResponse|Response $response */
        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);
            $xml = SfTools::arrayToXml($data);
        } else {
            $data = $response->getContent();
            $xml = SfTools::arrayToXml([$data]);
        }

        // 记录下原始json&xml日志
        Helper::writeLog('sf-request-response', $this->getOriginResponse($request, $data, $xml));

        return response($xml)->header('Content-Type', 'application/xml');
    }

    /**
     * @desc 获取原始响应日志数据
     *
     * @param  Request  $request
     * @param  mixed    $data
     * @param  string   $xml
     *
     * @return array
     */
    private function getOriginResponse(Request $request, mixed $data, string $xml): array
    {
        $requestId = SnowflakeService::getInstance()->getRequestId();

        return [
            'append'   => [
                'request_id' => $requestId,
                'url'        => $request->getUri(),
                'user_id'    => auth()->id() ?? 0
            ],
            'response' => [
                'json' => $data,
                'xml'  => $xml
            ]
        ];
    }
}
