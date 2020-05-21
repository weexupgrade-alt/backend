<?php

Route::group(['namespace' => 'ReturnPlan', 'prefix' => 'return-plan', 'as' => 'return-plan.', 'middleware' => ['auth.guard:web', 'auth.jwt', 'check.user.bill']], function () {
    Route::get('/', 'IndexController@index')->name('index');

    Route::post('return-plan-entries/batch-create', 'ReturnPlanEntriesController@batchStore')->name('return-plan-entries.batch-store');
    Route::patch('return-plan-entries/batch-confirm', 'ReturnPlanEntriesController@batchConfirm')->name('return-plan-entries.batch-confirm');
    Route::resource('return-plan-entries', 'ReturnPlanEntriesController');
    Route::get('return-plan-entries/{id}/print', 'ReturnPlanEntriesController@print')->name('return-plan-entries.print');
    Route::patch('return-plan-entries/{id}/confirm', 'ReturnPlanEntriesController@confirm')->name('return-plan-entries.confirm');
    Route::patch('commodities/{id}/enable', 'CommoditiesController@enable')->name('commodities.enable');

    Route::patch('commodities/{id}/change-type', 'CommoditiesController@changeType')->name('commodities.change-type');

    Route::post('commodities/batch-create', 'CommoditiesController@batchStore')->name('commodities.batch-store');
    Route::get('commodities/print', 'CommoditiesController@print')->name('commodities.print');
    Route::patch('commodities/confirm-caluse', 'CommoditiesController@confirmClause')->name('commodities.confirm-caluse');
    Route::resource('commodities', 'CommoditiesController');
    Route::resource('errors', 'ReturnPlanEntryErrorsController');
});
