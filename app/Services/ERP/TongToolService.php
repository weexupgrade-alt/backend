<?php

namespace App\Services\ERP;

use App\Helper;
use App\OutboundOrder;
use Hashids\Hashids;

class TongToolService
{
    const URL = 'http://of.tongtool.cn:8003';
    const TOKEN = 'aa982mkji2036xazqyy';
    const LIMIT = 50;

    const ERROR_WAREHOUSE_NOT_MATCH = 100;
    const ERROR_SKU_NOT_FOUND = 101;

    public function __construct()
    { }

    public static function getEncodeUserId($userId)
    {
        $hashids = new Hashids('tongtool', 32);
        return $hashids->encode($userId);
    }

    public static function getDecodeUserId($userId, $size = 1)
    {
        $hashids = new Hashids('tongtool', 32);
        $decode = $hashids->decode($userId);

        if ($size == 1) {
            return $decode[0];
        }

        return $decode;
    }

    public static function getTokenHeader($data)
    {
        return [
            'token' => static::TOKEN,
            'data' => $data,
        ];
    }

    public static function getShippingMethod()
    {
        $url = static::URL . '/process/resume/shippingMethod/admin/selectShippingMethod';
        $isPost = 1;
        $params = static::getTokenHeader(["shippingMethodCode" => null]);

        $params = 'q=' . json_encode($params);
        $res = Helper::curl($url, $params, $isPost);

        return json_decode($res);
    }

    public static function maintainShippingMethod($operationType, $shippingName, $shippingCode, $hasTracking = 1)
    {
        $url = static::URL . '/process/resume/shippingMethod/admin/maintainWarehouseShippingMethod';
        $isPost = 1;
        $params = static::getTokenHeader([
            "operationType" => $operationType,
            "shippingMethodCode" => $shippingCode,
            "shippingMethodName" => $shippingName,
            "hasTrackingNumber" => $hasTracking,
            "confirmRequired" => 0,
            "warehouseCode" => 1, // 仓库代码？
        ]);

        $params = 'q=' . json_encode($params);
        $res = Helper::curl($url, $params, $isPost);

        return json_decode($res);
    }

    // 回传订单发货状态
    public function sendOrderStatus($orderId)
    {
        $url = static::URL . '/process/resume/package/admin/writebackPackageStatus';
        $isPost = 1;
        $params = static::getTokenHeader([
            'ttPacketId' => $orderId,
            'packetStatus' => 'delivered',
        ]);

        $params = 'q=' . json_encode($params);

        $res = Helper::curl($url, $params, $isPost);
        Helper::custom_logs('tongtool_translation_order_info', $res);

        return json_decode($res);
    }

    public function sendOrderResult($packageId, $failureCode, $failureReason, $status = 'E')
    {
        $url = static::URL . '/process/resume/package/admin/writebackOrder';
        $isPost = 1;
        $params = static::getTokenHeader([
            'ttPacketId' => $packageId,
            'statusChange' => $status, // E: 物流公司系统处理失败
            'failureCode' => $failureCode,
            'failureReason' => $failureReason,
        ]);

        $params = 'q=' . json_encode($params);

        Helper::custom_logs('tongtool_translation_order_info', $params);
        $res = Helper::curl($url, $params, $isPost);
        Helper::custom_logs('tongtool_translation_order_info', $res);

        return json_decode($res);
    }

    // 回传订单tracking
    public function sendTrackingNumber($orderId, $tracking)
    {
        $url = static::URL . '/process/resume/package/admin/writebackTrackingNumber';
        $isPost = 1;
        $params = static::getTokenHeader([
            'ttPacketId' => $orderId,
            'trackingNumber' => $tracking,
        ]);

        $params = 'q=' . json_encode($params);

        Helper::custom_logs('tongtool_translation_order_info', $params);
        $res = Helper::curl($url, $params, $isPost);
        Helper::custom_logs('tongtool_translation_order_info', $res);

        return json_decode($res);
    }

    // 获取订单信息
    public function getOrderInfo($nextToken = null)
    {
        $url = static::URL . '/process/resume/package/admin/getOrder';
        $isPost = 1;
        $params = static::getTokenHeader([
            'limit' => static::LIMIT,
            'nextToken' => $nextToken,
            'since' => date('Y-m-d', time() - 86400 * 24),
            'orderStatus' => 'WAIT_UPLOAD',
        ]);

        $params = 'q=' . json_encode($params);

        Helper::custom_logs('tongtool_get_order_info', $params);
        $res = Helper::curl($url, $params, $isPost);
        Helper::custom_logs('tongtool_get_order_info', $res);

        return json_decode($res);
    }
}
