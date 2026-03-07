<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace' => 'HybridPicking', 'prefix' => 'admin/hybrid-picking', 'as' => 'admin.hybrid-picking.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    // 混合拣货相关
    Route::get('order-jobs', 'HybridPickingOrderJobsController@index')->name('order-jobs.index');
    Route::get('order-job-tasks', 'HybridPickingOrderJobsController@task')->name('order-job-tasks');

    // 混合拣货作业回调
    Route::post('order-job-result', 'HybridPickingController@orderJobResult')->name('order-job-result');

    // 完成某个或多个子任务
    Route::post('complete-task', 'HybridPickingController@completeTask')->name('complete-task');

    Route::get('event-logs', 'HybridPickingEventLogsController@index')->name('event-logs.index');

    // 混合拣货统计
    Route::get('status', 'HybridPickingOrderJobsController@status')->name('status');

    // 混合拣货-扫描查询订单
    Route::get('scan-order', 'HybridPickingOrderJobsController@scanOrder')->name('scan-order');

    Route::get('order-job-status', 'ScanToteController@orderJobStatus')->name('order-job-status');
    Route::get('get-order-job', 'ScanToteController@getOrderJobs')->name('get-order-job');

    // 二次分拣任务情况
    Route::get('resort-status', 'HybridPickingOrderJobsController@resortStatus')->name('resort-status');
    Route::post('resort-get', 'HybridPickingOrderJobsController@resortGet')->name('resort-get');

    // 完成二次分拣任务
    Route::post('resort-query', 'HybridPickingOrderJobsController@resortQuery')->name('resort-query');
    Route::post('resort-finish', 'HybridPickingController@resortFinish')->name('resort-finish');

    // 二次分拣扫描料箱
    Route::post('resort-scan-tote', 'HybridPickingOrderJobsController@resortScanTote')->name('resort-scan-tote');
    // 二次分拣扫描分拣墙
    Route::post('resort-scan-wall', 'HybridPickingOrderJobsController@resortScanWall')->name('resort-scan-wall');
    // 二次分拣扫描产品条码
    Route::post('resort-scan-barcode', 'HybridPickingOrderJobsController@resortScanBarcode')->name('resort-scan-barcode');
});
