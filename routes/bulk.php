<?php

Route::group(['namespace' => 'Bulk', 'prefix' => 'bulk-service', 'as' => 'bulk.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::resource('commodities', 'CommoditiesController');
});
