<?php

/**
 * 订单相关路由
 */

// 用户端
Route::group(['as' => 'order.', 'middleware' => ['auth.guard:web', 'home']], function () {

    /** 原大宗订单bulk.php 的接口 */
    Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('outbound-orders.batch-store');
    Route::patch('outbound-orders/spread-batch-confirm', 'OutboundOrdersController@spreadBatchConfirm')->name('outbound-orders.spread-batch-confirm');
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('outbound-orders.spread-batch-delete');

    Route::patch('outbound-orders/{id}/change-state', 'OutboundOrdersController@changeState')->name('outbound-orders.change-state');

    // whj-todo: 确认是否可以废弃
    Route::get('outbound-orders/{id}/remark-edit', 'OutboundOrdersController@remarkEdit')->name('outbound-orders.remark-edit');
    Route::patch('outbound-orders/{id}/remark-save', 'OutboundOrdersController@remarkSave')->name('outbound-orders.remark-save');
    Route::get('outbound-orders/{id}/upload-packing-slip', 'OutboundOrdersController@uploadPackingSlip')->name('outbound-orders.upload-packing-slip');
    Route::get('outbound-orders/lack-label-orders', 'OutboundOrdersController@lackLabelOrders')->name('outbound-orders.lack-label-orders');
    // 分页拿取大宗订单箱子数据
    Route::get('outbound-orders/{id}/get-box-page-data', 'OutboundOrdersController@getBoxPageData')->name('outbound-orders.get-box-page-data');
    Route::resource('outbound-orders', 'OutboundOrdersController');

    Route::get('outbound-orders/{id}/export-sub-boxes', 'OutboundOrdersController@exportSubBoxes')->name('outbound-orders.export-sub-boxes');

    Route::patch('outbound-order-deliveries/{id}/updateSlip', 'OutboundOrderDeliveriesController@updateSlip')->name('outbound-order-deliveries.update-slip');
    Route::get('outbound-orders/{id}/get-packing-slip', 'OutboundOrdersController@getPackingSlip')->name('outbound-orders.get-packing-slip');
    Route::get('outbound-order-deliveries/{id}/address-edit', 'OutboundOrderDeliveriesController@addressEdit')->name('outbound-order-delivery.address-edit');
    Route::post('outbound-order-deliveries/{id}/address-save', 'OutboundOrderDeliveriesController@addressSave')->name('outbound-order-delivery.address-save');
    Route::get('outbound-order-deliveries/{id}/batch-edit-tracking', 'OutboundOrderDeliveriesController@batchEditTracking')->name('outbound-order-deliveries.batch-edit-tracking');
    Route::patch('outbound-order-deliveries/{id}/batch-upload-tracking', 'OutboundOrderDeliveriesController@batchUploadTracking')->name('outbound-order-deliveries.batch-upload-tracking');
    Route::resource('outbound-order-deliveries', 'OutboundOrderDeliveriesController');

    Route::patch('outbound-order-delivery-boxes/batch-labels', 'OutboundOrderDeliveryBoxesController@batchLabels')->name('outbound-order-delivery-boxes.batch-labels');
    Route::resource('outbound-order-delivery-boxes', 'OutboundOrderDeliveryBoxesController');

    /** 原大宗订单bulk.php 的接口结束 */

    /**
     * 原小包订单的接口
     */

     // 手动修改订单信息
     Route::get('shipping-orders/{id}/edit', 'ShippingOrdersController@editOrderManually')->name('home.shipping-orders.edit-order-manually');
     Route::patch('shipping-orders/{id}', 'ShippingOrdersController@updateOrderManually')->name('home.shipping-orders.update-order-manually');

     // 出库单
     Route::get('outbound-orders/stock-out-index', 'OutboundOrdersController@index')->name('home.outbound-orders.stock-out-index');
     Route::get('outbound-orders/print', 'OutboundOrdersController@print')->name('home.outbound-orders.print');
     Route::patch('outbound-orders/batch-revert', 'OutboundOrdersController@batchRevert')->name('home.outbound-orders.batch-revert');
     Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('home.outbound-orders.batch-store');
     Route::patch('outbound-orders/batch-confirm', 'OutboundOrdersController@batchConfirm')->name('home.outbound-orders.batch-confirm');
     Route::delete('outbound-orders/batch-delete', 'OutboundOrdersController@batchDelete')->name('home.outbound-orders.batch-delete');
     Route::patch('outbound-orders/spread-batch-confirm', 'OutboundOrdersController@spreadBatchConfirm')->name('home.outbound-orders.spread-batch-confirm');
     Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('home.outbound-orders.spread-batch-delete');
     Route::patch('outbound-orders/{id}/duplicate', 'OutboundOrdersController@duplicate')->name('home.outbound-orders.duplicate');
     Route::patch('outbound-orders/{id}/confirm', 'OutboundOrdersController@confirm')->name('home.outbound-orders.confirm');
     Route::patch('outbound-orders/{id}/cancel-confirm', 'OutboundOrdersController@cancelConfirm')->name('home.outbound-orders.cancel-confirm');
     Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'home']);

     // whj-todo: 确认是否可以废弃
     Route::resource('direct-orders', 'DirectOrdersController', ['as' => 'home']);

});

// whj-todo: 把 host端 分拣的接口、大宗管理的接口、 小包管理的接口 都挪过来；
