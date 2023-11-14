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
    Route::get('robot-warehouse-entry-search', 'RobotPutawayJobsAdminController@warehouseEntrySearch')->name('robot-warehouse-entry-search');
    Route::post('robot-warehouse-entry-stocktake', 'RobotPutawayJobsAdminController@warehouseEntryStocktake')->name('robot-warehouse-entry-stocktake');
    Route::get('robot-warehouse-entry-get-stocktake', 'RobotPutawayJobsAdminController@warehouseEntryGetStockTake')->name('robot-warehouse-entry-get-stock-take');
    Route::put('robot-warehouse-entry-do-put-away-job', 'RobotPutawayJobsAdminController@doPutawayJob')->name('robot-warehouse-entry-do-put-away-job');
    Route::put('robot-warehouse-entry-cancel-put-away-job', 'RobotPutawayJobsAdminController@cancelPutAwayJob')->name('robot-warehouse-entry-cancel-put-away-job');

    // eventLogs
    Route::get('event-logs', 'RobotEventLogsController@index')->name('event-logs.index');
});
