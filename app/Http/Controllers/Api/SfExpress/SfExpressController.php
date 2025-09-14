<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Http\Controllers\Controller;

class SfExpressController extends Controller
{
    public static array $servicesMap = [
        'sf.commodity-create'        => 'DOWNLOAD_ITEM_SERVICE',                   // 3.1 商品下发接口
        'sf.users-store'             => 'DOWNLOAD_VENDOR_SERVICE',                 // 3.2 供应商下发接口
        'sf.order-create-with-label' => 'DOWNLOAD_SALE_ORDER_SERVICE',             // 3.6 出库单下发接口
    ];

    // 缺失必填字段
    public const ERROR_MISSING_REQUIRED = ['code' => '00001', 'message' => 'Required field is missing'];
    // 报文解析错误
    public const ERROR_INVALID_MESSAGE = ['code' => '02002', 'message' => 'Message parsing error'];
    // 签名错误
    public const ERROR_INVALID_SIGNATURE = ['code' => '02003', 'message' => 'Signature verification failed'];
    // accessCode错误 or checkword错误
    public const ERROR_INVALID_CREDENTIALS = ['code' => '02004', 'message' => 'AccessCode or Checkword is incorrect'];
    // 用户被禁用
    public const ERROR_USER_DISABLED = ['code' => '02005', 'message' => 'User is disabled'];
    // 用户不存在
    public const ERROR_USER_NOT_FOUND = ['code' => '02006', 'message' => 'User not found'];
    // 服务名称不匹配
    public const ERROR_SERVICE_MISMATCH = ['code' => '02007', 'message' => 'Service name mismatch'];


    /**
     * 根据路由名称获取服务名称
     *
     * @param  string  $routeName
     *
     * @return string
     */
    public static function getServiceNameByRoute(string $routeName): string
    {
        return self::$servicesMap[$routeName] ?? 'UNKNOWN_SERVICE';
    }
}
