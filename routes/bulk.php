<?php

Route::group(['namespace' => 'Bulk', 'prefix' => 'bulk-service', 'as' => 'bulk.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'IndexController@index')->name('index');
    Route::get('/amazon-warehouses', 'IndexController@amazonWarehouses')->name('amazon-warehouses');

    Route::patch('commodities/{id}/change-type', 'CommoditiesController@changeType')->name('commodities.change-type');

    Route::get('commodity-discard', 'CommodityDiscardController@index')->name('commodity-discard.index');
    Route::post('commodity-discard', 'CommodityDiscardController@create')->name('commodity-discard.create');
    Route::put('commodity-discard/confirm/{id}', 'CommodityDiscardController@confirm')->name('commodity-discard.confirm');
    Route::patch('commodity-discard/{id}', 'CommodityDiscardController@update')->name('commodity-discard.update');
    Route::delete('commodity-discard/{id}', 'CommodityDiscardController@cancel')->name('commodity-discard.cancel');
    Route::put('commodity-discard-batch-confirm', 'CommodityDiscardController@batchConfirm')->name('commodity-discard.batch-confirm');
    Route::delete('commodity-discard-batch-cancel', 'CommodityDiscardController@batchCancel')->name('commodity-discard.batch-cancel');

    Route::post('commodities/add-barcodes', 'CommoditiesController@addBarcodes')->name('commodities.add-barcodes');
    Route::post('commodities/batch-create', 'CommoditiesController@batchStore')->name('commodities.batch-store');
    Route::get('commodities/print', 'CommoditiesController@print')->name('commodities.print');
    Route::patch('commodities/{id}/enable', 'CommoditiesController@enable')->name('commodities.enable');
    Route::resource('commodities', 'CommoditiesController');
    Route::get('commodities/storage/records', 'CommoditiesController@storageRecords')->name('commodities.storage-records');

    //入库单
    Route::delete('warehouse-entries/spread-batch-delete', 'WarehouseEntriesController@spreadBatchDelete')->name('warehouse-entries.spread-batch-delete');
    Route::post('warehouse-entries/batch-create', 'WarehouseEntriesController@batchStore')->name('warehouse-entries.batch-store');
    Route::resource('warehouse-entries', 'WarehouseEntriesController');
    Route::patch('warehouse-entries/{id}/change-state', 'WarehouseEntriesController@changeState')->name('warehouse-entries.change-state');
    Route::get('warehouse-entries/{id}/print', 'WarehouseEntriesController@print')->name('warehouse-entries.print');
    Route::get('warehouse-entries/{id}/request-count', 'WarehouseEntriesController@requestCount')->name('warehouse-entries.request.count');
    Route::get('warehouse-entries/{id}/count-tail', 'WarehouseEntriesController@countDetail')->name('warehouse-entries.count.detail');
    Route::patch('warehouse-entries/{id}/update-before-shipping', 'WarehouseEntriesController@updateBeforeShipping')->name('home.warehouse-entries.update-before-shipping');

    // 库存
    Route::get('warehouse-commodities', 'WarehouseCommoditiesController@index')->name('warehouse-commodities');
    Route::get('warehouse-commodities/{id}/batch', 'WarehouseCommoditiesController@batch')->name('warehouse-commodities.batch');

    //订单
    Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('outbound-orders.batch-store');
    Route::patch('outbound-orders/spread-batch-confirm', 'OutboundOrdersController@spreadBatchConfirm')->name('outbound-orders.spread-batch-confirm');
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('outbound-orders.spread-batch-delete');

    Route::patch('outbound-orders/{id}/change-state', 'OutboundOrdersController@changeState')->name('outbound-orders.change-state');
    Route::get('outbound-orders/{id}/remark-edit', 'OutboundOrdersController@remarkEdit')->name('outbound-orders.remark-edit');
    Route::patch('outbound-orders/{id}/remark-save', 'OutboundOrdersController@remarkSave')->name('outbound-orders.remark-save');
    Route::get('outbound-orders/{id}/upload-packing-slip', 'OutboundOrdersController@uploadPackingSlip')->name('outbound-orders.upload-packing-slip');
    Route::get('outbound-orders/lack-label-orders', 'OutboundOrdersController@lackLabelOrders')->name('outbound-orders.lack-label-orders');
    // 分页拿取大宗订单箱子数据
    Route::get('outbound-orders/{id}/get-box-page-data', 'OutboundOrdersController@getBoxPageData')->name('outbound-orders.get-box-page-data');
    Route::resource('outbound-orders', 'OutboundOrdersController');

    Route::post('outbound-orders/{id}/export-sub-boxes', 'OutboundOrdersController@exportSubBoxes')->name('outbound-orders.export-sub-boxes');

    Route::patch('outbound-order-deliveries/{id}/updateSlip', 'OutboundOrderDeliveriesController@updateSlip')->name('outbound-order-deliveries.update-slip');
    Route::get('outbound-orders/{id}/get-packing-slip', 'OutboundOrdersController@getPackingSlip')->name('outbound-orders.get-packing-slip');
    Route::get('outbound-order-deliveries/{id}/address-edit', 'OutboundOrderDeliveriesController@addressEdit')->name('outbound-order-delivery.address-edit');
    Route::post('outbound-order-deliveries/{id}/address-save', 'OutboundOrderDeliveriesController@addressSave')->name('outbound-order-delivery.address-save');
    Route::get('outbound-order-deliveries/{id}/batch-edit-tracking', 'OutboundOrderDeliveriesController@batchEditTracking')->name('outbound-order-deliveries.batch-edit-tracking');
    Route::patch('outbound-order-deliveries/{id}/batch-upload-tracking', 'OutboundOrderDeliveriesController@batchUploadTracking')->name('outbound-order-deliveries.batch-upload-tracking');
    Route::resource('outbound-order-deliveries', 'OutboundOrderDeliveriesController');

    Route::patch('outbound-order-delivery-boxes/batch-labels', 'OutboundOrderDeliveryBoxesController@batchLabels')->name('outbound-order-delivery-boxes.batch-labels');
    Route::resource('outbound-order-delivery-boxes', 'OutboundOrderDeliveryBoxesController');
});
