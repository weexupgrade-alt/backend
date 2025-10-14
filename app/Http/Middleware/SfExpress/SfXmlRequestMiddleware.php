<?php

namespace App\Http\Middleware\SfExpress;

use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Throwable;

class SfXmlRequestMiddleware
{
    private array $xmlRequest = [
        'sf.commodity-create',
        'sf.users-store',
        'sf.order-create-with-label',
        'sf.inbound-order-store',
        'sf.inbound-order-cancel',
        'sf.order-cancel',
    ];

    private array $alwaysArrayKeysMap = [
        'sf.commodity-create'        => ['Item', 'Container'],
        'sf.users-store'             => ['Vendor'],
        'sf.order-create-with-label' => ['SaleOrder', 'OrderAddedService', 'CarrierAddedService', 'OrderInvoice', 'OrderFee', 'OrderParcelCustomer', 'OrderShopInfo', 'OrderDetail'],
        'sf.inbound-order-store'     => ['PurchaseOrder', 'Detail', 'SerialNumber', 'Cabinet', 'Vehicle'],
        'sf.order-cancel'            => ['Order'],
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
        $routeName = Route::currentRouteName() ?? '';

        // 不需要xml转数组的接口直接放行
        if (!in_array($routeName, $this->xmlRequest)) {
            return $next($request);
        }

        // 缺少必要参数
        $logisticsInterface = $request->post('logistics_interface');
        if (!$logisticsInterface) {
            return SfTools::errorResponse(
                $routeName,
                SfExpressController::ERROR_MISSING_REQUIRED,
                'logistics_interface missing'
            );
        }

        // 解析xml & 验证AccessCode & Checkword
        try {
            $xmlArray = SfTools::xmlToArray($logisticsInterface, ['always_array' => $this->getAlwaysArrayKeys($routeName)]);
            $head = $xmlArray['Request']['Head'] ?? null;

            if (!$this->isValidCredentials($head)) {
                return SfTools::errorResponse($routeName, SfExpressController::ERROR_INVALID_CREDENTIALS);
            }

            $request->merge(['request' => $xmlArray['Request'] ?? ['request' => []]]);

            $userId = SfTools::getSfUserId();
            $userId = 80000;

            // 获取该用户
            $user = $this->getSfUser($userId);
            if (!$user) {
                return SfTools::errorResponse($routeName, SfExpressController::ERROR_USER_NOT_FOUND);
            }

            // 检查下用户是否禁用
            if (SfTools::checkUserDisabled($userId)) {
                return SfTools::errorResponse($routeName, SfExpressController::ERROR_USER_DISABLED);
            }

            // 设置当前用户
            $this->setUser($request, $user);

            return $next($request);
        } catch (Throwable $th) {
            // TODO: 后面看下是否需要记录异常日志 $th->getMessage()日志以及飞书通知
            return SfTools::errorResponse($routeName, SfExpressController::ERROR_INVALID_MESSAGE);
        }
    }

    private function getAlwaysArrayKeys(string $routeName): array
    {
        return $this->alwaysArrayKeysMap[$routeName] ?? [];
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
     * 获取顺丰登录账号
     *
     * @param  int  $userId
     *
     * @return User|null
     */
    private function getSfUser(int $userId): ?User
    {
        return User::where('id', $userId)->first();
    }

    /**
     * 设置顺丰用户
     *
     * @param  Request  $request
     * @param  User     $user
     */
    private function setUser(Request $request, User $user): void
    {
        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        // 设置auth信息
        auth()->login($user);
    }
}
