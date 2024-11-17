<?php

Route::group(['namespace' => 'Bulk', 'prefix' => 'bulk-service', 'as' => 'bulk.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'IndexController@index')->name('index');

    Route::patch('commodities/{id}/change-type', 'CommoditiesController@changeType')->name('commodities.change-type');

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
});
