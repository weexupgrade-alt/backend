<?php

Route::group(['namespace' => 'Api\Temu', 'middleware' => ['temu']], function () {

    // 授权域
    // 1.2 授权信息检测接口
    Route::post('warehouse-token-verify', ['as' => 'warehouse-token-verify', 'uses' => 'AuthorizationController@tokenVerify']);

    //  仓库域
    //  8.1 仓库信息查询接口 bg.certified.warehouse.basic.get
    Route::get('warehouse-list', ['as' => 'temu.warehouses.warehouse-list', 'uses' => 'WarehousesController@warehouseList']);

    //商品域
    // 2.1 商品查询 bg.certified.warehouse.sku.infos.list（新）
    Route::get('sku-info-list', ['as' => 'temu.sku-info-list', 'uses' => 'CommoditiesController@skuInfoList']);
    // 2.2 商品查询 bg.certified.warehouse.sku.infos.get（旧）
    Route::get('commodity-list', ['as' => 'temu.commodities.commodity-list', 'uses' => 'CommoditiesController@commodityList']);

    // 库存域
    // 3.1 库存查询接口 bg.certified.warehouse.inventory.batch.get
    Route::get('inventory-list', ['as' => 'temu.inventories.inventory-list', 'uses' => 'InventoryController@inventoryList']);
    // 3.2 库存流水查询接口 bg.certified.warehouse.inventory.change.list.get
    Route::get('inventory-change-list', ['as' => 'temu.inventory.change-list', 'uses' => 'InventoryController@inventoryChangeList']);

    // 合作意向
    // 10.1 合作意向推送接口
    Route::post('cooperation-create', ['as' => 'temu.cooperation.create', 'uses' => 'CooperationController@cooperationCreate']);

    // 物流产品域
    // 5.1 批量查询某个仓库支持的物流产品 bg.certified.warehouse.logistics.product.list.batch.get
    Route::get('logistics-product-list-batch-get', ['as' => 'temu.logistics.product.list.batch.get', 'uses' => 'ShippingChannelsController@warehouseShippingChannelList']);

    // 备货域
    // 11.1 备货入库委托单创建接口 bg.certified.warehouse.create.stock.apply
    Route::post('warehouse-entries', ['as' => 'temu.warehouse-entries.store', 'uses' => 'WarehouseEntriesController@store']);

    // 运费域
    // 6.1 运费预估查询
    Route::get('warehouse-delivery-fee-calc', ['as' => 'temu.delivery-fee-calc', 'uses' => 'DeliveryFeeController@deliveryFeeCalc']);
    // 6.3 出库单费用查询接口
    Route::get('outbound-order-fee-get', ['as' => 'temu.outbound-order-fee', 'uses' => 'OutboundOrderFeeController@getOutboundOrderFee']);

    // 订单域
    // 4.1 下单接口
    Route::post('order-create', ['as' => 'temu.warehouse.order.create', 'uses' => 'OrdersController@orderCreate']);
    // 4.5 下单 带面单
    Route::post('order-create-with-label', ['as' => 'temu.warehouse.order.create.with.label', 'uses' => 'BulkOrdersController@orderCreateWithLabel']);
    //  4.2 取消订单
    Route::post('order-cancel', ['as' => 'temu.order.cancel', 'uses' => 'OrderCancelController@orderCancel']);

    // 退单域
    // 9.1 退货单推送合作仓接口
    Route::post('return-orders-create', ['as' => 'temu.return-orders.create', 'uses' => 'ReturnOrdersController@returnOrdersCreate']);
    //  9.2 退货单更新接口
    Route::post('return-orders-update', ['as' => 'temu.return-orders.update', 'uses' => 'ReturnOrdersController@returnOrdersUpdate']);
    // 9.3 退货单取消接口
    Route::post('return-orders-cancel', ['as' => 'temu.return-orders.cancel', 'uses' => 'ReturnOrdersController@returnOrdersCancel']);

    // 轨迹域
    // 7.1 半托管合作对接仓轨迹查询接口
    Route::get('order-tracking-get', ['as' => 'temu.order-tracking', 'uses' => 'OrderTrackingController@orderTracking']);


    Route::get('test', ['as' => 'temu.warehouses.test', 'uses' => 'WarehousesController@test']);
});

// 系统内部访问接口
Route::group(['namespace' => 'Api\Temu', 'middleware' => ['auth.guard:web', 'auth']], function () {
    // 授权域
    // 1.1 授权信息推送接口
    Route::post('warehouse-token-info-push', ['as' => 'temu.warehouse-token-info-push', 'uses' => 'AuthorizationController@tokenInfoPush']);
});

// 无中间件测试工具类
Route::group(['namespace' => 'Api\Temu'], function () {
    // 生成请求参数签名
    Route::get('make-sign', ['as' => 'temu.warehouses.make.sign', 'uses' => 'TemuHelperController@makeSign']);
    // 无中间件测试
    Route::get('test-clean', ['as' => 'temu.warehouses.test', 'uses' => 'TemuHelperController@test']);
});
