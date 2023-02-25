<?php

Route::group(['namespace' => 'Truck', 'prefix' => 'truck-service', 'as' => 'truck.', 'middleware' => ['auth.guard:web', 'home']], function () {
    Route::get('/', 'HomeController@index')->name('index');
    Route::resource('queries', 'QueryOrdersHomeController');
    Route::post('queries/batch-store', 'QueryOrdersHomeController@batchStore')->name('query-batch-store');
    Route::resource('deliveries', 'DeliveryOrdersHomeController');
    Route::get('piers', 'HomeController@piers')->name('piers');
    Route::get('geocode', 'HomeController@getPostalCode')->name('geocode');
    Route::post('deliveries/duplicate', 'DeliveryOrdersAdminController@duplicate')->name('duplicate');
    Route::post('upload-do-link/{id}', 'DeliveryOrdersHomeController@getExternalCode')->name('upload-do-link');
});

Route::group(['namespace' => 'Truck', 'prefix' => 'admin/truck-service', 'as' =>'admin.truck.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    Route::resource('queries', 'QueryOrdersAdminController');
    Route::resource('deliveries', 'DeliveryOrdersAdminController');
    Route::get('piers', 'HomeController@piers')->name('piers');
    Route::post('geocode', 'HomeController@getGeoCoding')->name('geocode');
});

// 对外短链接
Route::get('/t/{code}', 'External\ShortLinkController@index')->name('external.short-link');
Route::group(['namespace' => 'External', 'prefix' => 'external', 'as' => 'external.'], function () {
    Route::get('/truck-delivery', 'TruckDeliveryOrderController@limitedDetail')->name('truck-delivery-order-detail');
    Route::post('/truck-delivery', 'TruckDeliveryOrderController@uploadDoFile')->name('truck-delivery-order-upload');
});
