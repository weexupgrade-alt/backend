<?php

Route::group(['namespace' => 'Bulk', 'prefix' => 'bulk-service', 'as' => 'bulk.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'IndexController@index')->name('index');
    Route::get('/amazon-warehouses', 'IndexController@amazonWarehouses')->name('amazon-warehouses');

    Route::patch('commodities/{id}/change-type', 'CommoditiesController@changeType')->name('commodities.change-type');

    // 废弃大宗弃置路由
    // Route::get('commodity-discard', 'CommodityDiscardController@index')->name('commodity-discard.index');
    // Route::post('commodity-discard', 'CommodityDiscardController@create')->name('commodity-discard.create');
    // Route::put('commodity-discard/confirm/{id}', 'CommodityDiscardController@confirm')->name('commodity-discard.confirm');
    // Route::patch('commodity-discard/{id}', 'CommodityDiscardController@update')->name('commodity-discard.update');
    // Route::delete('commodity-discard/{id}', 'CommodityDiscardController@cancel')->name('commodity-discard.cancel');
    // Route::put('commodity-discard-batch-confirm', 'CommodityDiscardController@batchConfirm')->name('commodity-discard.batch-confirm');
    // Route::delete('commodity-discard-batch-cancel', 'CommodityDiscardController@batchCancel')->name('commodity-discard.batch-cancel');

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
