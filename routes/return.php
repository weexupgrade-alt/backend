<?php

Route::group(['namespace' => 'ReturnPlan', 'prefix' => 'return-plan', 'as' => 'return-plan.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'IndexController@index')->name('index');

    Route::post('return-plan-entries/batch-create', 'ReturnPlanEntriesController@batchStore')->name('return-plan-entries.batch-store');
    Route::patch('return-plan-entries/batch-confirm', 'ReturnPlanEntriesController@batchConfirm')->name('return-plan-entries.batch-confirm');
    Route::resource('return-plan-entries', 'ReturnPlanEntriesController');
    Route::get('return-plan-entries/{id}/print', 'ReturnPlanEntriesController@print')->name('return-plan-entries.print');
    Route::patch('return-plan-entries/{id}/confirm', 'ReturnPlanEntriesController@confirm')->name('return-plan-entries.confirm');
    Route::resource('errors', 'ReturnPlanEntryErrorsController');
});
