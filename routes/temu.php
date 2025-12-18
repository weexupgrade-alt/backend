<?php

Route::group(['namespace' => 'Api\Temu', 'middleware' => ['temu']], function () {

    // 授权域
    // 1.2 授权信息检测接口
    Route::post('warehouse-token-verify', ['as' => 'warehouse-token-verify', 'uses' => 'AuthorizationController@tokenVerify']);

    // 商品域
    // 2.1 商品查询 bg.certified.warehouse.sku.infos.get（旧）
    Route::post('commodity-list', ['as' => 'temu.commodities.commodity-list', 'uses' => 'CommoditiesController@commodityList']);
    // 2.3 商品查询 bg.certified.warehouse.sku.infos.list.get（新）
    Route::post('sku-info-list', ['as' => 'temu.sku-info-list', 'uses' => 'CommoditiesController@skuInfoList']);
    // 2.4 商品查询 bg.certified.warehouse.sku.infos.details.get
    Route::post('commodity-detail', ['as' => 'temu.commodities.commodity-detail', 'uses' => 'CommoditiesController@commodityDetail']);
    // 2.5 运单号关联商品信息查询 bg.certified.warehouse.outbound.sku.info.get
    Route::post('outbound-sku-info', ['as' => 'temu.commodities.outbound-sku-info', 'uses' => 'CommoditiesController@outboundSkuInfo']);

    // 库存域
    // 3.1 库存查询接口 bg.certified.warehouse.inventory.batch.get
    Route::post('inventory-list', ['as' => 'temu.inventories.inventory-list', 'uses' => 'InventoryController@inventoryList']);
    // 3.2 库存流水查询接口 bg.certified.warehouse.inventory.change.list.get
    Route::post('inventory-change-list', ['as' => 'temu.inventory.change-list', 'uses' => 'InventoryController@inventoryChangeList']);

    // 订单域
    // 4.1 下单接口
    Route::post('order-create', ['as' => 'temu.warehouse.order.create', 'uses' => 'OrdersController@orderCreate']);
    //  4.2 取消订单
    Route::post('order-cancel', ['as' => 'temu.order.cancel', 'uses' => 'OrderCancelController@orderCancel']);
    // 4.5 下单带面单
    Route::post('order-create-with-label', ['as' => 'temu.warehouse.order.create.with.label', 'uses' => 'CustomerLabelOrdersController@orderCreateWithLabel']);
    //  4.6 订单信息查询
    Route::post('order-info', ['as' => 'temu.warehouse.order.info.get', 'uses' => 'OrdersController@orderInfo']);

    // 物流产品域
    // 5.1 批量查询某个仓库支持的物流产品 bg.certified.warehouse.logistics.product.list.batch.get
    Route::post('logistics-product-list-batch-get', ['as' => 'temu.logistics.product.list.batch.get', 'uses' => 'ShippingChannelsController@warehouseShippingChannelList']);

    // 运费域
    // 6.1 运费预估查询
    Route::post('warehouse-delivery-fee-calc', ['as' => 'temu.delivery-fee-calc', 'uses' => 'DeliveryFeeController@deliveryFeeCalc']);
    // 6.3 出库单费用查询接口
    Route::post('outbound-order-fee-get', ['as' => 'temu.outbound-order-fee', 'uses' => 'OutboundOrderFeeController@getOutboundOrderFee']);

    // 轨迹域
    // 7.1 半托管合作对接仓轨迹查询接口
    Route::post('order-tracking-get', ['as' => 'temu.order-tracking', 'uses' => 'OrderTrackingController@orderTracking']);

    //  仓库域
    //  8.1 仓库信息查询接口 bg.certified.warehouse.basic.get
    Route::post('warehouse-list', ['as' => 'temu.warehouses.warehouse-list', 'uses' => 'WarehousesController@warehouseList']);

    // 退单域
    // 9.1 退货单推送合作仓接口
    Route::post('return-orders-create', ['as' => 'temu.return-orders.create', 'uses' => 'ReturnOrdersController@returnOrdersCreate']);
    // 9.2 退货单更新接口
    Route::post('return-orders-update', ['as' => 'temu.return-orders.update', 'uses' => 'ReturnOrdersController@returnOrdersUpdate']);
    // 9.3 退货单取消接口
    Route::post('return-orders-cancel', ['as' => 'temu.return-orders.cancel', 'uses' => 'ReturnOrdersController@returnOrdersCancel']);

    // 合作意向
    // 10.1 合作意向推送接口
    Route::post('cooperation-create', ['as' => 'temu.cooperation.create', 'uses' => 'CooperationController@cooperationCreate']);

    // 备货域
    // 11.1 备货入库委托单创建接口 bg.certified.warehouse.create.stock.apply
    Route::post('warehouse-entries', ['as' => 'temu.warehouse-entries.store', 'uses' => 'WarehouseEntriesController@store']);

    // 带中间件测试
    Route::post('test', ['as' => 'temu.warehouses.test', 'uses' => 'WarehousesController@test']);
});


// 无中间件测试工具类
Route::group(['namespace' => 'Api\Temu'], function () {
    // 生成请求参数签名
    Route::post('make-sign', ['as' => 'temu.warehouses.make.sign', 'uses' => 'TemuHelperController@makeSign']);
    // 无中间件测试
    Route::post('test-clean', ['as' => 'temu.warehouses.test', 'uses' => 'TemuHelperController@test']);
});
