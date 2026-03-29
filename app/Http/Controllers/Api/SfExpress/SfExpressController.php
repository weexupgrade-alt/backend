<?php

namespace App\Http\Controllers\Api\SfExpress;

use App\Http\Controllers\Controller;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Illuminate\Contracts\Validation\Validator;

class SfExpressController extends Controller
{
    public const SUCCESS_CODE = 1;
    public const ERROR_CODE = 2;
    public const ERROR_MISSING_REQUIRED = ['code' => '00001', 'message' => 'Required field is missing'];

    // 缺失必填字段
    public const ERROR_INVALID_MESSAGE = ['code' => '02002', 'message' => 'Message parsing error'];
    // 报文解析错误
    public const ERROR_INVALID_SIGNATURE = ['code' => '02003', 'message' => 'Signature verification failed'];
    // 签名错误
    public const ERROR_INVALID_CREDENTIALS = ['code' => '02004', 'message' => 'AccessCode or Check word is incorrect'];
    // accessCode错误 or check word错误
    public const ERROR_USER_DISABLED = ['code' => '02005', 'message' => 'Zipto User is disabled'];
    // 用户被禁用
    public const ERROR_USER_NOT_FOUND = ['code' => '02006', 'message' => 'Zipto User not found'];
    // 用户不存在
    public const ERROR_SERVICE_MISMATCH = ['code' => '02007', 'message' => 'Service name mismatch'];
    // 服务名称不匹配
    public const ERROR_ORDER_NOT_FOUND = ['code' => '02008', 'message' => 'Order not found'];
    // 订单不存在
    public const ERROR_ORDER_CANNOT_CANCEL = ['code' => '02009', 'message' => 'Order cannot be cancelled'];
    // 订单不能取消
    public const ERROR_ORDER_CANCEL_FAILED = ['code' => '02010', 'message' => 'Order cancellation failed'];
    // 订单取消失败
    public const ERROR_ORDER_NOT_FOUND_COMMODITY = ['code' => '02011', 'message' => 'Commodity not found'];
    // 未找到商品
    public const ERROR_ORDER_NOT_FOUND_WAREHOUSE = ['code' => '02012', 'message' => 'Warehouse not found'];
    // 仓库不存在
    public const ERROR_SF_USER_NOT_FOUND = ['code' => '02013', 'message' => 'Cannot find the corresponding SF user information'];
    // 顺丰用户不存在
    public const ERROR_SF_SKU_NOT_FOUND = ['code' => '02014', 'message' => 'The following SkuNo do not exist: '];
    // Sku不存在
    public const ERROR_ORDER_ALREADY_EXISTS = ['code' => '02015', 'message' => 'The order with the same CompanyCode, ErpOrder, ShipmentID already exists.'];
    // 订单已存在
    public const ERROR_ORDER_ALREADY_CANCELED = ['code' => '02016', 'message' => 'The order with the same CompanyCode, ErpOrder, ShipmentID has been canceled.'];
    // 订单已取消
    public const ERROR_WAREHOUSE_CODE_NOT_SUPPORTED = ['code' => '02017', 'message' => 'The specified warehouse code is not supported'];
    // 仓库代码不支持
    public const ERROR_CARRIER_NOT_SUPPORTED = ['code' => '02018', 'message' => 'The specified carrier or carrier product is not supported.'];
    // 承运商或承运商产品不支持
    public const ERROR_INBOUND_ORDER_NOT_FOUND = ['code' => '02019', 'message' => 'Cannot find the corresponding inbound order information'];
    // 入库单不存在
    public const ERROR_INBOUND_ORDER_NOT_CREATED = ['code' => '02020', 'message' => 'The inbound order has not been created in the system'];
    // 入库单未创建
    public const ERROR_INBOUND_ORDER_ALREADY_CANCELED = ['code' => '02021', 'message' => 'The inbound order has been canceled'];
    // 入库单状态非可取消状态，不允许取消
    public const ERROR_ORDER_ALREADY_CANCELLED = ['code' => '02022', 'message' => 'The order has been cancelled'];
    // 订单已取消
    public const ERROR_ITEM_QUANTITY_INVALID = ['code' => '02023', 'message' => 'ItemQuantity must be an integer value'];
    // ItemQuantity 必须为整数
    public const ERROR_ITEM_QUANTITY_NOT_POSITIVE = ['code' => '02024', 'message' => 'ItemQuantity must be a positive integer (> 0)'];
    // 入库单已取消
    public const ERROR_INBOUND_ORDER_INVALID_STATUS = ['code' => '02025', 'message' => 'The current state of the inbound order does not allow deletion.'];
    // ItemQuantity 必须为正整数 (> 0)
    public const ERROR_VALIDATION_FAILED = ['code' => '00400', 'message' => 'Validation failed: '];
    // Duplicate ReceiptId:
    public const ERROR_DUPLICATE_RECEIPT_ID = ['code' => '02027', 'message' => 'Duplicate ReceiptId: '];
    // The ReceiptId has been deleted:
    public const ERROR_RECEIPT_ID_DELETED = ['code' => '02028', 'message' => 'The ReceiptId has been deleted: '];
    // 入库单创建失败
    public const ERROR_INBOUND_ORDER_CREATION_FAILED = ['code' => '02026', 'message' => 'Failed to create the inbound order.'];
    // 验证器校验失败
    public static array $servicesMap = [
        'sf.commodity-create'        => 'DOWNLOAD_ITEM_SERVICE',                   // 3.1 商品下发接口
        'sf.users-store'             => 'TRANSFER_ORDER_SERVICE',                  // 3.22 WMS货主同步接口
        'sf.order-create-with-label' => 'DOWNLOAD_SALE_ORDER_SERVICE',             // 3.6 出库单下发接口
        'sf.inbound-order-store'     => 'DOWNLOAD_PURCHASE_ORDER_SERVICE',         // 3.4 入库单下发接口
        'sf.inbound-order-cancel'    => 'DOWNLOAD_CANCEL_RECEIPT_SERVICE',         // 3.5 入库取消下发接口
        'sf.order-cancel'            => 'DOWNLOAD_BATCH_CANCEL_ORDER_SERVICE',     // 3.8 出库取消下发接口
        'sf.inventory-list'          => 'TRANSFER_ORDER_SERVICE',                  // 3.30 库存分页查询
    ];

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

    /**
     * @desc 构建请求验证异常
     *
     * @param  string     $routeName
     * @param  Validator  $validator
     *
     * @return array
     */
    protected static function validationErrorResponse(string $routeName, Validator $validator): array
    {
        $message = self::ERROR_VALIDATION_FAILED;
        $message['message'] = $validator->errors()->first();
        return SfTools::baseErrorResponseStructure($routeName, $message);
    }
}
