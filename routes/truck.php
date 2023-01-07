<?php

Route::group(['namespace' => 'Truck', 'prefix' => 'truck-service', 'as' => 'truck.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'HomeController@index')->name('index');
    Route::get('/queries/search', 'QueryOrdersHomeController@search')->name('queries.search');
    Route::resource('queries', 'QueryOrdersHomeController');
    Route::resource('deliveries', 'DeliveryOrdersHomeController');
    Route::get('piers', 'HomeController@piers')->name('piers');
    Route::get('geocode', 'HomeController@getPostalCode')->name('geocode');
});


Route::group(['namespace' => 'Truck', 'prefix' => 'admin/truck-service', 'as' =>'admin.truck.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    Route::resource('queries', 'QueryOrdersAdminController');
    Route::resource('deliveries', 'DeliveryOrdersAdminController');
    Route::get('piers', 'HomeController@piers')->name('piers');
    Route::post('geocode', 'HomeController@getGeoCoding')->name('geocode');
});
