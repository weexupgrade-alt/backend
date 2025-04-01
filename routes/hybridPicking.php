<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace' => 'HybridPicking', 'prefix' => 'admin/hybrid-picking', 'as' => 'admin.hybrid-picking.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    // 混合拣货相关
    Route::get('outbound-order-jobs', 'OutboundOrderJobsController@index')->name('outbound-order-jobs.index');
    Route::get('outbound-order-job-tasks', 'OutboundOrderJobsController@task')->name('outbound-order-jobs.task');
});
