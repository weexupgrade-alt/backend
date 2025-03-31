<?php

/** 用户端订单相关路由 */

use Illuminate\Support\Facades\Route;

Route::group(['middleware' => ['auth.guard:web', 'home'], 'namespace' => 'Home', 'prefix' => 'home'], function () {


    // 订单批量创建：小包、大宗创建 都走这里
    Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('home.outbound-orders.batch-store');
    Route::patch('outbound-orders/batch-revert', 'OutboundOrdersController@batchRevert')->name('home.outbound-orders.batch-revert');
    Route::get('outbound-orders/stock-out-index', 'OutboundOrdersController@index')->name('home.outbound-orders.stock-out-index');
    //  只有虚拟仓会调用到这个 print 接口，虚拟仓已经作废了，
    //    Route::get('outbound-orders/print', 'OutboundOrdersController@print')->name('home.outbound-orders.print');


    // 批量确认
    Route::patch('outbound-orders/spread-batch-confirm', 'OutboundOrdersController@spreadBatchConfirm')->name('home.outbound-orders.spread-batch-confirm');
    // 批量删除
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('home.outbound-orders.spread-batch-delete');

    // 更改状态：小包确认/取消确认 也走这里
    Route::patch('outbound-orders/{id}/change-state', 'OutboundOrdersController@changeState')->name('home.outbound-orders.change-state');

    // 保存备注：
    Route::patch('outbound-orders/{id}/remark-save', 'OutboundOrdersController@remarkSave')->name('home.outbound-orders.remark-save');

    // 获得缺少label 的订单
    Route::get('outbound-orders/lack-label-orders', 'OutboundOrdersController@lackLabelOrders')->name('home.outbound-orders.lack-label-orders');
    // 分页拿取大宗订单箱子数据
    Route::get('outbound-orders/{id}/get-box-page-data', 'OutboundOrdersController@getBoxPageData')->name('home.outbound-orders.get-box-page-data');

    // 三方订单， 批量上传箱唛
    Route::patch('outbound-orders/batch-picking-slips', 'OutboundOrdersController@batchPickingSlips')->name('home.outbound-orders.batch-picking-slips');

    // show
    Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'home']);

    // 导出分箱
    Route::post('outbound-orders/{id}/export-sub-boxes', 'OutboundOrdersController@exportSubBoxes')->name('home.outbound-orders.export-sub-boxes');
    Route::get('outbound-orders/{id}/get-packing-slip', 'OutboundOrdersController@getPackingSlip')->name('home.outbound-orders.get-packing-slip');

    Route::patch('outbound-order-deliveries/{id}/updateSlip', 'OutboundOrderDeliveriesController@updateSlip')->name('home.outbound-order-deliveries.update-slip');
    Route::get('outbound-order-deliveries/{id}/address-edit', 'OutboundOrderDeliveriesController@addressEdit')->name('home.outbound-order-delivery.address-edit');
    Route::post('outbound-order-deliveries/{id}/address-save', 'OutboundOrderDeliveriesController@addressSave')->name('home.outbound-order-delivery.address-save');
    Route::get('outbound-order-deliveries/{id}/batch-edit-tracking', 'OutboundOrderDeliveriesController@batchEditTracking')->name('home.outbound-order-deliveries.batch-edit-tracking');
    Route::patch('outbound-order-deliveries/{id}/batch-upload-tracking', 'OutboundOrderDeliveriesController@batchUploadTracking')->name('home.outbound-order-deliveries.batch-upload-tracking');

    Route::resource('outbound-order-deliveries', 'OutboundOrderDeliveriesController', ['as' => 'home']);

    Route::patch('outbound-order-delivery-boxes/batch-labels', 'OutboundOrderDeliveryBoxesController@batchLabels')->name('home.outbound-order-delivery-boxes.batch-labels');
    // 手动修改订单信息
    Route::get('shipping-orders/{id}/edit', 'ShippingOrdersController@editOrderManually')->name('home.shipping-orders.edit-order-manually');
    Route::patch('shipping-orders/{id}', 'ShippingOrdersController@updateOrderManually')->name('home.shipping-orders.update-order-manually');


//    Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('home.outbound-orders.batch-store');
    Route::patch('outbound-orders/spread-batch-confirm', 'OutboundOrdersController@spreadBatchConfirm')->name('home.outbound-orders.spread-batch-confirm');
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('home.outbound-orders.spread-batch-delete');

    Route::patch('outbound-orders/{id}/duplicate', 'OutboundOrdersController@duplicate')->name('home.outbound-orders.duplicate');

    Route::resource('outbound-order-delivery-boxes', 'OutboundOrderDeliveryBoxesController', ['as' => 'home']);
    Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'home']);
    Route::patch('delivery-item-new-barcodes/{id}/update-pdf', 'OutboundOrderDeliveryItemNewBarcodesController@updatePdf')->name('home.delivery-item-new-barcodes.update-pdf');

    //产品可用库存接口
    Route::post('outbound-orders/commodity_available_stock', 'OutboundOrdersController@commodityAvailableStock')->name('home.outbound-orders.commodity_available_stock');
});


/** host 端订单相关接口 */
Route::group(['namespace' => 'Admin', 'prefix' => 'admin', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {

    // 手动修改订单信息
    Route::get('shipping-orders/{id}/edit', 'ShippingOrdersController@editOrderManually')->name('admin.shipping-orders.edit-order-manually');
    Route::patch('shipping-orders/{id}', 'ShippingOrdersController@updateOrderManually')->name('admin.shipping-orders.update-order-manually');

    // 出库订单
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('admin.outbound-orders.spread-batch-delete');
    Route::get('outbound-orders/search', 'OutboundOrdersController@search')->name('admin.outbound-orders.search');
    Route::get('outbound-orders/change-shipping-channel', 'OutboundOrdersController@changeShippingChannel')->name('admin.outbound-orders.change-shipping-channel');

    Route::patch('outbound-orders/{id}/change-shipping-channel', 'OutboundOrdersController@changeOrderShippingChannel')->name('admin.outbound-orders.change-order-shipping-channel');

    Route::get('outbound-orders/check-inventories', 'OutboundOrdersController@checkInventories')->name('admin.outbound-orders.check-inventories');
    Route::get('outbound-orders/print-labels', 'OutboundOrdersController@printLabels')->name('admin.outbound-orders.print-labels');
    Route::get('outbound-orders/last-printed-at', 'OutboundOrdersController@getLastPrintedAt')->name('admin.outbound-orders.last-printed-at');

    Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'admin']);
    Route::patch('outbound-orders/{id}/finish-sort', 'OutboundOrdersController@finishSort')->name('admin.outbound-orders.finishSort');

    // 分拣相关：
    Route::get('batch-outbound-orders/wait_sort', 'BatchOutboundOrdersController@waitSort')->name("admin.batch-outbound-orders.wait-sort");

    Route::get('batch-outbound-orders/print-state', 'BatchOutboundOrdersController@printState')->name('admin.batch-outbound-orders.print-state'); // 大宗打印状态查询
    Route::get('batch-outbound-orders/print-labels', 'BatchOutboundOrdersController@printLabels')->name('admin.batch-outbound-orders.print-labels');
    Route::patch('batch-outbound-orders/{id}/finish', 'BatchOutboundOrdersController@finish')->name('admin.batch-outbound-orders.finish');
    Route::patch('batch-outbound-orders/{id}/cancel', 'BatchOutboundOrdersController@cancel')->name('admin.batch-outbound-orders.cancel');
    Route::get('batch-outbound-orders/{id}/print-pick-list', 'BatchOutboundOrdersController@printPickList')->name('admin.batch-outbound-orders.print-pick-list');

    Route::resource('batch-outbound-orders', 'BatchOutboundOrdersController', ['as' => 'admin']);

    // 混合拣货相关
    Route::get('outbound-order-jobs', 'OutboundOrderJobsController@index')->name('admin.outbound-order-jobs.index');
    Route::get('outbound-order-job-tasks', 'OutboundOrderJobsController@task')->name('admin.outbound-order-jobs.task');

    // 扫描出库相关
    Route::get('scan-order/uncharged', 'ScanOrderController@unchargedOrders')->name('admin.scan-order.uncharged');
    Route::patch('scan-order/batch-charge', 'ScanOrderController@batchCharge')->name('admin.scan-order.batch-charge');
    Route::patch('scan-order/{id}', 'ScanOrderController@update')->name('admin.scan-order.update');
    Route::patch('scan-order-geometry/{id}', 'ScanOrderController@updateGeometryScan')->name('admin.scan-order.updateGeometryScan');
    Route::patch('scan-order/{id}/charge', 'ScanOrderController@charge')->name('admin.scan-order.charge');
    Route::patch('scan-order/{id}/revert', 'ScanOrderController@revert')->name('admin.scan-order.revert');
    Route::patch('scan-order/{id}/apply-packing-material', 'ScanOrderController@applyPackingMaterial')->name('admin.scan-order.apply-packing-material');
    Route::get('scan-order', 'ScanOrderController@index')->name('admin.scan-order.index');
    Route::post('scan-order/shipping-channel-transform', 'ScanOrderController@shippingChannelTransform')->name('admin.scan-order.shipping-channel-transform');

    // 大宗订单 扫描出库
    // 和小包的 search 合并
    // Route::patch('bulk-scan-order/batch-charge', 'BulkScanOrderController@batchCharge')->name('admin.bulk-scan-order.batch-charge');
    // Route::patch('bulk-scan-order/{id}', 'BulkScanOrderController@update')->name('admin.bulk-scan-order.update');
    // Route::patch('bulk-scan-order/{id}/charge', 'BulkScanOrderController@charge')->name('admin.bulk-scan-order.charge');
    // Route::patch('bulk-scan-order/{id}/revert', 'BulkScanOrderController@revert')->name('admin.bulk-scan-order.revert');


    // 大宗订单相关
    Route::post('outbound-orders/{id}/get-label', 'OutboundOrdersController@getLabel')->name('admin.outbound-orders.get-label');
    Route::post('outbound-orders/{id}/sub-box', 'OutboundOrdersController@subBox')->name('admin.outbound-orders.subBox');

    Route::patch('outbound-orders/{id}/change-state', 'OutboundOrdersController@changeState')->name('admin.outbound-orders.change-state');

    Route::get('outbound-orders/{id}/get-labels', 'OutboundOrdersController@getLabels')->name('admin.outbound-orders.get-labels');
    Route::get('outbound-orders/{id}/print-pick-list', 'OutboundOrdersController@printPickList')->name('admin.outbound-orders.print-pick-list');
    Route::get('outbound-orders/{id}/print-subbox-list', 'OutboundOrdersController@printSubBoxList')->name('admin.outbound-orders.print-subbox-list');
    // 分页拿取大宗订单箱子数据
    Route::get('outbound-orders/{id}/get-box-page-data', 'OutboundOrdersController@getBoxPageData')->name('admin.outbound-orders.get-box-page-data');

    Route::patch('outbound-orders/{id}/store-addtion-price', 'OutboundOrdersController@storeAddtionPrice')->name('admin.outbound-orders.store-addtion-price');
    Route::patch('outbound-orders/{id}/destroy-addtion-price', 'OutboundOrdersController@destroyAddtionPrice')->name('admin.outbound-orders.destroy-addtion-price');

    Route::post('outbound-order-deliveries/{id}/address-save', 'OutboundOrderDeliveriesController@addressSave')->name('admin.outbound-order-deliveries.address-save');

    Route::patch('outbound-order-deliveries/{id}/batch-upload-tracking', 'OutboundOrderDeliveriesController@batchUploadTracking')->name('admin.outbound-order-deliveries.batch-upload-tracking');

    Route::patch('outbound-order-delivery-boxes/{id}/upload-tracking', 'OutboundOrderDeliveryBoxesController@uploadTracking')->name('admin.outbound-order-delivery-boxes.upload-tracking');
    Route::post('outbound-order-delivery-boxes/{id}/get-label', 'OutboundOrderDeliveryBoxesController@getLabel')->name('admin.outbound-order-delivery-boxes.get-label');

    Route::resource('delivery-boxes', 'OutboundOrderDeliveryBoxesController', ['as' => 'admin']);
    Route::delete('delivery-boxes/{id}/delete-all', 'OutboundOrderDeliveryBoxesController@deleteAllBox')->name('admin.outbound-order-delivery-boxes.delete-all');
});
