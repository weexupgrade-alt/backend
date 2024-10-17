<?php

use Illuminate\Support\Facades\Route;

Route::group(['namespace' => 'Robot', 'prefix' => 'admin/robot', 'as' => 'admin.robot.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    Route::resource('robots', 'RobotsAdminController');
    Route::resource('robot-tote-types', 'RobotToteTypesAdminController');
    Route::resource('robot-totes', 'RobotTotesAdminController');
    Route::resource('robot-tote-bins', 'RobotToteBinsAdminController');
    Route::get('robot-tote-detail', 'RobotTotesAdminController@detail')->name('robot-tote.detail');
    Route::get('robot-order-jobs', 'RobotOrderJobsAdminController@index')->name('robot-order-jobs.index');
    Route::get('robot-order-job-tasks', 'RobotOrderJobsAdminController@task')->name('robot-order-jobs.task');
    Route::get('robot-putaway-jobs', 'RobotPutawayJobsAdminController@index')->name('robot-putaway-jobs.index');
    Route::get('robot-putaway-job-detail', 'RobotPutawayJobsAdminController@detail')->name('robot-putaway-job.detail');
    Route::get('robot-putaway-job-tasks', 'RobotPutawayJobsAdminController@task')->name('robot-putaway-job.task');
    // 小包
    //头程上架
    Route::get('robot-warehouse-entry-search', 'RobotPutawayJobsAdminController@warehouseEntrySearch')->name('robot-warehouse-entry-search');
    Route::post('robot-warehouse-entry-stocktake', 'RobotPutawayJobsAdminController@warehouseEntryStocktake')->name('robot-warehouse-entry-stocktake');
    Route::get('robot-warehouse-entry-get-stocktake', 'RobotPutawayJobsAdminController@warehouseEntryGetStockTake')->name('robot-warehouse-entry-get-stock-take');
    Route::put('robot-warehouse-entry-do-put-away-job', 'RobotPutawayJobsAdminController@warehouseEntryDoPutawayJob')->name('robot-warehouse-entry-do-put-away-job');
    Route::put('robot-warehouse-entry-cancel-put-away-job', 'RobotPutawayJobsAdminController@warehouseEntryCancelPutAwayJob')->name('robot-warehouse-entry-cancel-put-away-job');
    Route::put('robot-warehouse-entry-retry-put-away-job', 'RobotPutawayJobsAdminController@warehouseEntryRetryPutAwayJob')->name('robot-warehouse-entry-retry-put-away-job');
    //补货
    Route::post('robot-create-transfer', 'RobotPutawayJobsAdminController@createTransfer')->name('robot-create-transfer');
    Route::post('robot-create-order-transfer', 'RobotPutawayJobsAdminController@createOrderTransfer')->name('robot-create-order-transfer');
    Route::post('robot-transfer-stocktake', 'RobotPutawayJobsAdminController@transferStocktake')->name('robot-transfer-stocktake');
    Route::put('robot-transfer-do-put-away-job', 'RobotPutawayJobsAdminController@transferDoPutawayJob')->name('robot-transfer-do-put-away-job');
    Route::put('robot-transfer-cancel-put-away-job', 'RobotPutawayJobsAdminController@transferCancelPutAwayJob')->name('robot-transfer-cancel-put-away-job');
    //拣货
    Route::get('robot-scan-order', 'RobotOrderJobsAdminController@scanOrder')->name('robot-scan-order');
    // 大宗头程上架搜索
    // 废弃
    // Route::get('robot-bulk-warehouse-entry-search', 'RobotPutawayJobsAdminController@warehouseEntrySearch')->name('robot-bulk-warehouse-entry-search');
    // 大宗拣货搜索
    // 废弃
    // Route::get('robot-bulk-scan-order', 'RobotOrderJobsAdminController@scanOrder')->name('robot-bulk-scan-order');
    // eventLogs
    Route::get('event-logs', 'RobotEventLogsController@index')->name('event-logs.index');
});
