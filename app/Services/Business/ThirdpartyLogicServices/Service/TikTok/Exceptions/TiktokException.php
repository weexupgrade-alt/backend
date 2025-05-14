<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions;

class TiktokException extends \Exception
{
    public const TOKEN_EXPIRED = ['code' => 200001, 'msg' => 'TOKEN_EXPIRED OR REFRESH_FAIL'];
    public const AUTH_EXPIRED = ['code' => 200002, 'msg' => 'AUTH_EXPIRED'];
    public const SHOP_AUTH_FAIL = ['code' => 200011, 'msg' => 'SHOP_AUTH_FAIL'];
    public const NO_AUTH_ACCESS_TOKEN = ['code' => 200012, 'msg' => 'NO_AUTH_ACCESS_TOKEN'];
    public const GET_SHOP_FAIL = ['code' => 200013, 'msg' => 'GET_SHOP_FAIL'];
    public const MORE_THAN_ONE_SHOP = ['code' => 200014, 'msg' => 'MORE_THAN_ONE_SHOP'];
    public const NO_SHOP = ['code' => 200015, 'msg' => 'NO_SHOP'];
    public const PULL_FAIL = ['code' => 200003, 'msg' => 'PULL_FAIL'];
    public const UN_SUPPORT_COMMODITY = ['code' => 200004, 'msg' => 'TIKTOK UN SUPPORT COMMODITY'];
    public const UN_SUPPORT_WAREHOUSES = ['code' => 200005, 'msg' => 'TIKTOK UN SUPPORT WAREHOUSES'];
    public const UN_SUPPORT_SHIPPING_CHANNEL = ['code' => 200006, 'msg' => 'TIKTOK UN SUPPORT SHIPPING CHANNEL'];
    public const SEARCH_PRODUCTS_FAIL = ['code' => 200010, 'msg' => 'SEARCH_PRODUCTS_FAIL'];
    public const SHOP_NOT_EXIST = ['code' => 200016, 'msg' => 'SHOP_NOT_EXIST'];
    public const NOT_IN_ALLOW_WAREHOUSE_LIST = ['code' => 200017, 'msg' => 'NOT_IN_ALLOW_WAREHOUSE_LIST'];
    public const LOCAL_COMMODITY_NOT_EXIST = ['code' => 200018, 'msg' => 'LOCAL_COMMODITY_NOT_EXIST'];
    // 小包单异常
    public const COMMODITY_NOT_BIND = ['code' => 200019, 'msg' => 'COMMODITY_NOT_BIND'];
    public const UN_CAN_USED_LOGISTICS_PRODUCT_CODE = ['code' => 200009, 'msg' => 'UN_CAN_USED_LOGISTICS_PRODUCT_CODE'];
    public const MARK_AS_SHIPPED_FAIL = ['code' => 200020, 'msg' => 'MARK_AS_SHIPPED_FAIL'];
    // 大宗订单异常
    public const UN_SUPPORT_LOGISTICS_PRODUCT = ['code' => 200008, 'msg' => 'UN_SUPPORT_LOGISTICS_PRODUCT'];
    public const MORE_THAN_ONE_WAREHOUSE = ['code' => 200007, 'msg' => 'MORE_THAN_ONE_WAREHOUSE'];
    // 通用
    public const OUT_OF_STOCK = ['code' => 200021, 'msg' => 'OUT_OF_STOCK'];
    public const ORDER_ROLLBACK = ['code' => 200022, 'msg' => 'ORDER_ROLLBACK'];
    // 检查订单异常
    public const CHECK_ORDER_FAIL = ['code' => 200023, 'msg' => 'CHECK_ORDER_FAIL'];
    public const ORDER_HAS_CHANGE = ['code' => 200024, 'msg' => 'ORDER_HAS_CHANGE'];
}
