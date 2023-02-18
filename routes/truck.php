<?php

Route::group(['namespace' => 'Truck', 'prefix' => 'truck-service', 'as' => 'truck.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'HomeController@index')->name('index');
    Route::get('/queries/search', 'QueryOrdersHomeController@search')->name('queries.search');
    Route::resource('queries', 'QueryOrdersHomeController');
    Route::resource('deliveries', 'DeliveryOrdersHomeController');
    Route::get('piers', 'HomeController@piers')->name('piers');
    Route::get('geocode', 'HomeController@getPostalCode')->name('geocode');
    Route::post('upload-do-link/{id}', 'DeliveryOrdersHomeController@getExternalCode')->name('upload-do-link');
});

Route::group(['namespace' => 'Truck', 'prefix' => 'admin/truck-service', 'as' =>'admin.truck.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    Route::resource('queries', 'QueryOrdersAdminController');
    Route::resource('deliveries', 'DeliveryOrdersAdminController');
    Route::post('deliveries/duplicate', 'DeliveryOrdersAdminController@duplicate');
    Route::get('piers', 'HomeController@piers')->name('piers');
    Route::post('geocode', 'HomeController@getGeoCoding')->name('geocode');
});

// 对外短链接
Route::get('/t/{code}', 'External\ShortLinkController@index')->name('external.short-link');
Route::group(['namespace' => 'External', 'prefix' => 'external'], function () {
    Route::get('/truck-delivery', 'TruckDeliveryOrderController@limitedDetail')->name('external.truck-delivery-order-detail');
    Route::post('/truck-delivery', 'TruckDeliveryOrderController@uploadDoFile')->name('external.truck-delivery-order-upload');
});
