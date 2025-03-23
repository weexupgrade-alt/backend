<?php

namespace App\Services\TikTok\Exceptions;

class TiktokException extends \Exception
{
    public const TOKEN_EXPIRED = ['code' => 200001, 'msg' => 'TOKEN_EXPIRED OR REFRESH_FAIL'];
    public const AUTH_EXPIRED = ['code' => 200002, 'msg' => 'AUTH_EXPIRED'];
    public const PULL_FAIL = ['code' => 200003, 'msg' => 'PULL_FAIL'];
    public const UN_SUPPORT_COMMODITY = ['code' => 200004, 'msg' => 'TIKTOK UN SUPPORT COMMODITY'];
    public const UN_SUPPORT_WAREHOUSES = ['code' => 200005, 'msg' => 'TIKTOK UN SUPPORT WAREHOUSES'];
    public const UN_SUPPORT_SHIPPING_CHANNEL = ['code' => 200006, 'msg' => 'TIKTOK UN SUPPORT SHIPPING CHANNEL'];
    public const MORE_THAN_ONE_WAREHOUSE = ['code' => 200007, 'msg' => '三方被合单的订单的仓库数量大于1'];
    public const UN_SUPPORT_LOGISTICS_PRODUCT = ['code' => 200008, 'msg' => '三方单不支持的物流渠道'];
    public const UN_CAN_USED_LOGISTICS_PRODUCT_CODE = ['code' => 200009, 'msg' => '一件代发没有可用的物流渠道'];
    public const SEARCH_PRODUCTS_FAIL = ['code' => 200010, 'msg' => 'SEARCH_PRODUCTS_FAIL'];
}