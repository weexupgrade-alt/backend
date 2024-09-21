<?php

/** 用户端订单相关路由 */

use Illuminate\Support\Facades\Route;

Route::group(['as' => 'order.', 'middleware' => ['auth.guard:web', 'home'], 'namespace' => 'Home'], function () {
    /** 原大宗订单bulk.php 的接口 */

    // 订单批量创建：小包、大宗创建 都走这里
    Route::post('outbound-orders/batch-create', 'OutboundOrdersController@batchStore')->name('outbound-orders.batch-store');

    // 批量确认
    Route::patch('outbound-orders/spread-batch-confirm', 'OutboundOrdersController@spreadBatchConfirm')->name('outbound-orders.spread-batch-confirm');
    // 批量删除
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('outbound-orders.spread-batch-delete');

    // 更改状态：小包确认/取消确认 也走这里
    Route::patch('outbound-orders/{id}/change-state', 'OutboundOrdersController@changeState')->name('outbound-orders.change-state');

    // 保存备注：
    Route::patch('outbound-orders/{id}/remark-save', 'OutboundOrdersController@remarkSave')->name('outbound-orders.remark-save');

    // 获得缺少label 的订单
    Route::get('outbound-orders/lack-label-orders', 'OutboundOrdersController@lackLabelOrders')->name('outbound-orders.lack-label-orders');
    // 分页拿取大宗订单箱子数据
    Route::get('outbound-orders/{id}/get-box-page-data', 'OutboundOrdersController@getBoxPageData')->name('outbound-orders.get-box-page-data');

    // whj-todo: 确认这里还用到了哪些方法； 还未处理
    // show
    Route::resource('outbound-orders', 'OutboundOrdersController');

    // 导出分箱
    Route::get('outbound-orders/{id}/export-sub-boxes', 'OutboundOrdersController@exportSubBoxes')->name('outbound-orders.export-sub-boxes');
    Route::get('outbound-orders/{id}/get-packing-slip', 'OutboundOrdersController@getPackingSlip')->name('outbound-orders.get-packing-slip');

    Route::patch('outbound-order-deliveries/{id}/updateSlip', 'OutboundOrderDeliveriesController@updateSlip')->name('outbound-order-deliveries.update-slip');

    // 未使用，废弃掉
    // Route::get('outbound-order-deliveries/{id}/address-edit', 'OutboundOrderDeliveriesController@addressEdit')->name('outbound-order-delivery.address-edit');
    Route::post('outbound-order-deliveries/{id}/address-save', 'OutboundOrderDeliveriesController@addressSave')->name('outbound-order-delivery.address-save');
    Route::get('outbound-order-deliveries/{id}/batch-edit-tracking', 'OutboundOrderDeliveriesController@batchEditTracking')->name('outbound-order-deliveries.batch-edit-tracking');
    Route::patch('outbound-order-deliveries/{id}/batch-upload-tracking', 'OutboundOrderDeliveriesController@batchUploadTracking')->name('outbound-order-deliveries.batch-upload-tracking');
    Route::resource('outbound-order-deliveries', 'OutboundOrderDeliveriesController');

    Route::patch('outbound-order-delivery-boxes/batch-labels', 'OutboundOrderDeliveryBoxesController@batchLabels')->name('outbound-order-delivery-boxes.batch-labels');
    Route::resource('outbound-order-delivery-boxes', 'OutboundOrderDeliveryBoxesController');
    /** 原大宗订单bulk.php 的接口结束 */

    /** 原小包订单的接口 */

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

    // 下面两个接口已经合并到了 change-state 接口
    //  Route::patch('outbound-orders/{id}/confirm', 'OutboundOrdersController@confirm')->name('home.outbound-orders.confirm');
    //  Route::patch('outbound-orders/{id}/cancel-confirm', 'OutboundOrdersController@cancelConfirm')->name('home.outbound-orders.cancel-confirm');

    Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'home']);
});


/** host 端订单相关接口 */
Route::group(['namespace' => 'Admin', 'prefix' => 'admin', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {

    // 手动修改订单信息
    // @whj-notice:
    Route::get('shipping-orders/{id}/edit', 'ShippingOrdersController@editOrderManually')->name('admin.shipping-orders.edit-order-manually');
    Route::patch('shipping-orders/{id}', 'ShippingOrdersController@updateOrderManually')->name('admin.shipping-orders.update-order-manually');

    // 出库订单
    Route::delete('outbound-orders/spread-batch-delete', 'OutboundOrdersController@spreadBatchDelete')->name('admin.outbound-orders.spread-batch-delete');
    Route::get('outbound-orders/search', 'OutboundOrdersController@search')->name('admin.outbound-orders.search');
    Route::get('outbound-orders/change-shipping-channel', 'OutboundOrdersController@changeShippingChannel')->name('admin.outbound-orders.change-shipping-channel');

    Route::patch('outbound-orders/{id}/change-shipping-channel', 'OutboundOrdersController@changeOrderShippingChannel')->name('admin.outbound-orders.change-order-shipping-channel');
    Route::resource('outbound-orders', 'OutboundOrdersController', ['as' => 'admin']);
    Route::patch('outbound-orders/{id}/finish-sort', 'OutboundOrdersController@finishSort')->name('admin.outbound-orders.finishSort');

    // 小包出库单 包裹照、尺寸照片、尺寸数据存档
    Route::post('outbound-orders/{id}/parcel-img-archive', 'OutboundOrdersController@parcelImgArchive')->name('admin.outbound-orders.parcel-img-archive');

    // 分拣相关：
    /** @whj-notice: 待分拣订单, 新路由 */
    Route::get('batch-outbound-orders/wait_sort', 'BatchOutboundOrdersController@waitSort')->name("admin.batch-outbound-orders.wait-sort");
    // Route::get('batch-outbound-orders/bulk_wait_sort', 'BatchOutboundOrdersController@bulkWaitSort', ['as' => 'admin'])->name('admin.batch-outbound-orders.wait-sort'); //大宗待分拣

    //  ---- 以下还未整理
    Route::post('batch-outbound-orders/bulk_store', 'BatchOutboundOrdersController@bulkStore', ['as' => 'admin'])->name('admin.batch-outbound-orders.bulk-store'); //大宗创建分拣
    Route::get('batch-outbound-orders/bulk-print-state', 'BatchOutboundOrdersController@bulkPrintState')->name('admin.batch-outbound-orders.bulk-print-state'); // 大宗打印状态查询
    Route::get('batch-outbound-orders/print-labels', 'BatchOutboundOrdersController@printLabels')->name('admin.batch-outbound-orders.print-labels');
    Route::get('batch-outbound-orders/bulk-print-labels', 'BatchOutboundOrdersController@bulkPrintLabels')->name('admin.batch-outbound-orders.bulk-print-labels');
    Route::patch('batch-outbound-orders/{id}/finish', 'BatchOutboundOrdersController@finish')->name('admin.batch-outbound-orders.finish');
    Route::patch('batch-outbound-orders/{id}/cancel', 'BatchOutboundOrdersController@cancel')->name('admin.batch-outbound-orders.cancel');
    Route::get('batch-outbound-orders/{id}/print-pick-list', 'BatchOutboundOrdersController@printPickList')->name('admin.batch-outbound-orders.print-pick-list');

    Route::resource('batch-outbound-orders', 'BatchOutboundOrdersController', ['as' => 'admin']);
    // ---以上还未整理

    // 扫描出库相关
    Route::get('scan-order/uncharged', 'ScanOrderController@unchargedOrders')->name('admin.scan-order.uncharged');
    Route::patch('scan-order/batch-charge', 'ScanOrderController@batchCharge')->name('admin.scan-order.batch-charge');
    Route::patch('scan-order/{id}', 'ScanOrderController@update')->name('admin.scan-order.update');
    Route::patch('scan-order/{id}/charge', 'ScanOrderController@charge')->name('admin.scan-order.charge');
    Route::patch('scan-order/{id}/revert', 'ScanOrderController@revert')->name('admin.scan-order.revert');
    Route::patch('scan-order/{id}/apply-packing-material', 'ScanOrderController@applyPackingMaterial')->name('admin.scan-order.apply-packing-material');
    Route::get('scan-order', 'ScanOrderController@index')->name('admin.scan-order.index');


    // 大宗订单 扫描出库
    // 和小包的 search 合并
    // Route::patch('bulk-scan-order/batch-charge', 'BulkScanOrderController@batchCharge')->name('admin.bulk-scan-order.batch-charge');
    // Route::patch('bulk-scan-order/{id}', 'BulkScanOrderController@update')->name('admin.bulk-scan-order.update');
    // Route::patch('bulk-scan-order/{id}/charge', 'BulkScanOrderController@charge')->name('admin.bulk-scan-order.charge');
    // Route::patch('bulk-scan-order/{id}/revert', 'BulkScanOrderController@revert')->name('admin.bulk-scan-order.revert');


    // 大宗订单相关
    Route::post('outbound-orders/{id}/get-label', 'OutboundOrdersController@getLabel')->name('admin.outbound-orders.get-label');
    Route::post('outbound-orders/{id}/sub-box', 'OutboundOrdersController@subBox')->name('admin.outbound-orders.subBox');
    // whj-notice: edit-tracking 估计要废弃掉，待确认
    // Route::get('bulk-outbound-orders/{id}/edit-tracking', 'BulkOutboundOrdersController@editTracking')->name('admin.bulk-outbound-orders.edit-tracking');
    Route::patch('outbound-orders/{id}/change-state', 'OutboundOrdersController@changeState')->name('admin.outbound-orders.change-state');


    // whj-notice: 控制器中没有这个方法，估计要废弃，待确认
    // Route::patch('bulk-outbound-orders/{id}/charge', 'BulkOutboundOrdersController@charge')->name('admin.bulk-outbound-orders.charge');

    // 合并到了小包的的批量删除
    // Route::delete('bulk-outbound-orders/spread-batch-delete', 'BulkOutboundOrdersController@spreadBatchDelete')->name('admin.bulk-outbound-orders.spread-batch-delete');

    Route::get('outbound-orders/{id}/get-labels', 'OutboundOrdersController@getLabels')->name('admin.outbound-orders.get-labels');
    Route::get('outbound-orders/{id}/print-pick-list', 'BulkOutboundOrdersController@printPickList')->name('admin.bulk-outbound-orders.print-pick-list');
    Route::get('outbound-orders/{id}/print-subbox-list', 'BulkOutboundOrdersController@printSubBoxList')->name('admin.bulk-outbound-orders.print-subbox-list');
    // 分页拿取大宗订单箱子数据
    Route::get('outbound-orders/{id}/get-box-page-data', 'BulkOutboundOrdersController@getBoxPageData')->name('admin.bulk-outbound-orders.get-box-page-data');

    Route::get('outbound-orders/{id}/create-addtion-price', 'BulkOutboundOrdersController@createAddtionPrice')->name('admin.bulk-outbound-orders.create-addtion-price');
    Route::patch('outbound-orders/{id}/store-addtion-price', 'BulkOutboundOrdersController@storeAddtionPrice')->name('admin.bulk-outbound-orders.store-addtion-price');
    Route::patch('outbound-orders/{id}/destroy-addtion-price', 'BulkOutboundOrdersController@destroyAddtionPrice')->name('admin.bulk-outbound-orders.destroy-addtion-price');

    Route::get('outbound-orders/check-inventories', 'BulkOutboundOrdersController@checkInventories')->name('admin.bulk-outbound-orders.check-inventories');
    Route::get('outbound-orders/print-labels', 'BulkOutboundOrdersController@printLabels')->name('admin.bulk-outbound-orders.print-labels');
    Route::get('outbound-orders/last-printed-at', 'BulkOutboundOrdersController@getLastPrintedAt')->name('admin.bulk-outbound-orders.last-printed-at');

    // whj-notice resource 资源路由 需要合并
    Route::resource('bulk-outbound-orders', 'BulkOutboundOrdersController', ['as' => 'admin']);


    // 和小包进行合并
    // Route::post('bulk-outbound-orders/{id}/parcel-img-archive', 'BulkOutboundOrdersController@parcelImgArchive')->name('admin.bulk-outbound-orders.parcel-img-archive');

    // 以下 已经录入apifox
    // Route::get('outbound-order-deliveries/{id}/address-edit', 'OutboundOrderDeliveriesController@addressEdit')->name('admin.bulk-outbound-order-deliveries.address-edit');
    Route::post('outbound-order-deliveries/{id}/address-save', 'OutboundOrderDeliveriesController@addressSave')->name('admin.bulk-outbound-order-deliveries.address-save');
    // 未使用，废弃掉
    // Route::get('outbound-order-deliveries/{id}/batch-edit-tracking', 'OutboundOrderDeliveriesController@batchEditTracking')->name('admin.bulk-outbound-order-deliveries.batch-edit-tracking');
    Route::patch('outbound-order-deliveries/{id}/batch-upload-tracking', 'OutboundOrderDeliveriesController@batchUploadTracking')->name('admin.outbound-order-deliveries.batch-upload-tracking');

    // 未使用，废弃掉
    // Route::get('outbound-order-delivery-boxes/{id}/edit-tracking', 'OutboundOrderDeliveryBoxesController@editTracking')->name('admin.bulk-outbound-order-delivery-boxes.edit-tracking');
    Route::patch('outbound-order-delivery-boxes/{id}/upload-tracking', 'OutboundOrderDeliveryBoxesController@uploadTracking')->name('admin.outbound-order-delivery-boxes.upload-tracking');
    Route::post('outbound-order-delivery-boxes/{id}/get-label', 'OutboundOrderDeliveryBoxesController@getLabel')->name('admin.outbound-order-delivery-boxes.get-label');

    Route::resource('delivery-boxes', 'OutboundOrderDeliveryBoxesController', ['as' => 'admin']);
    Route::delete('delivery-boxes/{id}/delete-all', 'OutboundOrderDeliveryBoxesController@deleteAllBox')->name('admin.outbound-order-delivery-boxes.delete-all');


    // 未使用，废弃掉
    // Route::resource('bulk-packing-materials', 'BulkPackingMaterialsController', ['as' => 'admin']);
});
