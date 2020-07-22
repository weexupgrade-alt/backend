<?php

Route::group(['namespace' => 'Bulk', 'prefix' => 'bulk-service', 'as' => 'bulk.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'IndexController@index')->name('index');
    Route::get('/amazon-warehouses', 'IndexController@amazonWarehouses')->name('amazon-warehouses');

    Route::patch('commodities/{id}/change-type', 'CommoditiesController@changeType')->name('commodities.change-type');
    Route::patch('commodities/{id}/discard', 'CommoditiesController@discard')->name('commodities.discard');

    Route::post('commodities/add-barcodes', 'CommoditiesController@addBarcodes')->name('commodities.add-barcodes');
    Route::post('commodities/batch-create', 'CommoditiesController@batchStore')->name('commodities.batch-store');
    Route::get('commodities/print', 'CommoditiesController@print')->name('commodities.print');
    Route::patch('commodities/confirm-caluse', 'CommoditiesController@confirmClause')->name('commodities.confirm-caluse');
    Route::patch('commodities/{id}/enable', 'CommoditiesController@enable')->name('commodities.enable');
    Route::resource('commodities', 'CommoditiesController');
    Route::get('commodities/storage/records', 'CommoditiesController@storageRecords')->name('commodities.storage-records');

    //入库单
    Route::post('warehouse-entries/batch-create', 'WarehouseEntriesController@batchStore')->name('warehouse-entries.batch-store');
    Route::resource('warehouse-entries', 'WarehouseEntriesController');
    Route::get('warehouse-entries/{id}/print', 'WarehouseEntriesController@print')->name('warehouse-entries.print');
    Route::get('warehouse-entries/{id}/request-count', 'WarehouseEntriesController@requestCount')->name('warehouse-entries.request.count');
    Route::get('warehouse-entries/{id}/count-tail', 'WarehouseEntriesController@countDetail')->name('warehouse-entries.count.detail');

    //订单
    Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('home.commodities.batch-store');

    Route::patch('outbound-orders/{id}/change-state', 'OutboundOrdersController@changeState')->name('outbound-orders.change-state');
    Route::post('outbound-orders/{id}/fab-change-state', 'OutboundOrdersController@fabChangeState')->name('outbound-orders.fba-change-state');

    Route::get('outbound-orders/{id}/remark-edit', 'OutboundOrdersController@remarkEdit')->name('outbound-orders.remark-edit');
    Route::patch('outbound-orders/{id}/remark-save', 'OutboundOrdersController@remarkSave')->name('outbound-orders.remark-save');
    Route::get('outbound-orders/{id}/upload-packing-slip', 'OutboundOrdersController@uploadPackingSlip')->name('outbound-orders.upload-packing-slip');
    Route::resource('outbound-orders', 'OutboundOrdersController');

    Route::get('outbound-orders/{id}/export-sub-boxes', 'OutboundOrdersController@exportSubBoxes')->name('outbound-orders.export-sub-boxes');

    Route::patch('outbound-order-deliveries/{id}/updateSlip', 'OutboundOrderDeliveriesController@updateSlip')->name('outbound-order-deliveries.update-slip');
    Route::get('outbound-orders/{id}/get-packing-slip', 'OutboundOrdersController@getPackingSlip')->name('outbound-orders.get-packing-slip');
    Route::get('outbound-order-delivery/{id}/address-edit', 'OutboundOrderDeliveriesController@addressEdit')->name('outbound-order-delivery.address-edit');
    Route::post('outbound-order-delivery/{id}/address-save', 'OutboundOrderDeliveriesController@addressSave')->name('outbound-order-delivery.address-save');
    Route::get('outbound-order-deliveries/{id}/batch-edit-tracking', 'OutboundOrderDeliveriesController@batchEditTracking')->name('outbound-order-deliveries.batch-edit-tracking');
    Route::patch('outbound-order-deliveries/{id}/batch-upload-tracking', 'OutboundOrderDeliveriesController@batchUploadTracking')->name('outbound-order-deliveries.batch-upload-tracking');
    Route::resource('outbound-order-deliveries', 'OutboundOrderDeliveriesController');

    Route::resource('outbound-order-delivery-boxes', 'OutboundOrderDeliveryBoxesController');

    //亚马逊订单
    // Route::resource('mws-outbound-orders', 'MwsOutOrderController');
    // Route::get('mws-outbound-orders/create', 'MwsOutOrderController@create')->name('mws-outbound-orders.create');
    // Route::patch('mws-outbound-orders/{id}/change-state', 'MwsOutOrderController@changeState')->name('mws-outbound-orders.change-state');
    // Route::get('mws-outbound-orders/{id}/upload-packing-slip', 'MwsOutOrderController@uploadPackingSlip')->name('mws-outbound-orders.upload-packing-slip');
    // Route::get('mws-outbound-orders/{id}/get-packing-slip', 'MwsOutOrderController@getPackingSlip')->name('mws-outbound-orders.get-packing-slip');

    // Route::get('mws-outbound-orders/list/orders', 'MwsOutOrderController@listOrder')->name('mws-outbound-orders.list-orders');

    // Route::post('mws-outbound-orders/create-shipment-plan', 'MwsOutOrderController@createInboundShipmentPlan')->name('mws-outbound-orders.create-shipment-plan');
    // Route::get('mws-outbound-orders/list-inbound-shipments', 'MwsOutOrderController@listInboundShipments')->name('mws-outbound-orders.list-inbound-shipments');
    // Route::get('mws-outbound-orders/inbound-shipment-cancel/{shipmentId}/{shipmentName}/{DestinationFulfillmentCenterId}', 'MwsOutOrderController@cancelInboundShipment')->name('mws-outbound-orders.inbound-shipment-cancel');


    // Route::get('mws-outbound-orders/{id}/estimate-transport', 'MwsOutOrderController@estimateTransport')->name('mws-outbound-orders.estimate-transport');

    // Route::get('/mws/orders', 'MwsOutOrderController@orders')->name('mws-outbound-orders.orders');
});
