<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Http\Controllers\Controller;

class SfExpressController extends Controller
{
    public static array $servicesMap = [
        'sf.commodity-create'        => 'DOWNLOAD_ITEM_SERVICE',                   // 3.1 商品下发接口
        'sf.users-store'             => 'DOWNLOAD_VENDOR_SERVICE',                 // 3.2 供应商下发接口
        'sf.order-create-with-label' => 'DOWNLOAD_SALE_ORDER_SERVICE',             // 3.6 出库单下发接口
        'sf.inbound-order-store'     => 'DOWNLOAD_PURCHASE_ORDER_SERVICE',         // 3.4 入库单下发接口
        'sf.inbound-order-cancel'    => 'DOWNLOAD_CANCEL_RECEIPT_SERVICE',         // 3.5 入库取消下发接口
        'sf.order-cancel'            => 'DOWNLOAD_CANCEL_ORDER_SERVICE',           // 3.8 出库取消下发接口
        'sf.inventory-list'          => 'TRANSFER_ORDER_SERVICE',                  // 3.30 库存分页查询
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
    // 订单不存在
    public const ERROR_ORDER_NOT_FOUND = ['code' => '02008', 'message' => 'Order not found'];
    // 订单不能取消
    public const ERROR_ORDER_CANNOT_CANCEL = ['code' => '02009', 'message' => 'Order cannot be cancelled'];
    // 订单取消失败
    public const ERROR_ORDER_CANCEL_FAILED = ['code' => '02010', 'message' => 'Order cancellation failed'];
    // 未找到商品
    public const ERROR_ORDER_NOT_FOUND_COMMODITY = ['code' => '02011', 'message' => 'Commodity not found'];
    // 仓库不存在
    public const ERROR_ORDER_NOT_FOUND_WAREHOUSE = ['code' => '02012', 'message' => 'Warehouse not found'];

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
