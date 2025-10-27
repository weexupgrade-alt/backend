<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace' => 'Api\SfExpress', 'middleware' => ['sf']], function () {
    # 用户域
    // 3.22 WMS货主同步接口
    Route::post('users-store', ['as' => 'sf.users-store', 'uses' => 'UsersController@store']);
    # 商品域
    // 3.1 商品下发接口
    Route::post('commodity-create', ['as' => 'sf.commodity-create', 'uses' => 'CommoditiesController@commodityCreate']);
    # 入库域
    // 3.4 入库单下发接口
    Route::post('inbound-order-store', ['as' => 'sf.inbound-order-store', 'uses' => 'InboundOrdersController@store']);
    // 3.5 入库单取消下发接口
    Route::post('inbound-order-cancel', ['as' => 'sf.inbound-order-cancel', 'uses' => 'InboundOrdersController@cancel']);
    # 出库域
    // 3.6 出库单下发接口
    Route::post('order-create-with-label', ['as' => 'sf.order-create-with-label', 'uses' => 'CustomerLabelOrdersController@orderCreateWithLabel']);
    // 3.8 出库取消下发接口
    Route::post('order-cancel', ['as' => 'sf.order-cancel', 'uses' => 'CustomerLabelOrdersController@orderCancel']);
    # 库存域
    // 3.30 库存查询分页查询接口
    Route::post('inventory-list', ['as' => 'sf.inventory-list', 'uses' => 'InventoryController@inventoryList']);
});


// 无中间件测试工具类
Route::group(['namespace' => 'Api\SfExpress'], function () {
    // 生成签名
    Route::post('make-sign', ['as' => 'sf.make-sign', 'uses' => 'SfExpressHelperExpressController@makeSign']);
    // 无中间件测试
    Route::post('test-clean', ['as' => 'sf.test-clean', 'uses' => 'SfExpressHelperExpressController@test']);
});
