<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace' => 'HybridPicking', 'prefix' => 'admin/hybrid-picking', 'as' => 'admin.hybrid-picking.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    // 混合拣货相关
    Route::get('order-jobs', 'HybridPickingOrderJobsController@index')->name('order-jobs.index');
    Route::get('order-job-tasks', 'HybridPickingOrderJobsController@task')->name('order-jobs.task');

    // 混合拣货作业回调
    Route::post('order-job-result', 'HybridPickingController@orderJobResult')->name('order-job-result');

    Route::get('event-logs', 'HybridPickingEventLogsController@index')->name('event-logs.index');

    // 混合拣货-扫描查询订单
    Route::get('scan-order', 'HybridPickingOrderJobsController@scanOrder')->name('scan-order');
});
