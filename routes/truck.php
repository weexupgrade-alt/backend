<?php

Route::group(['namespace' => 'Truck', 'prefix' => 'truck-service', 'as' => 'truck.', 'middleware' => ['auth.guard:web', 'home', 'feature_filter']], function () {
    Route::get('/', 'HomeController@index')->name('index');
    Route::resource('queries', 'QueryOrdersHomeController');
    Route::post('queries/batch-store', 'QueryOrdersHomeController@batchStore')->name('query-batch-store');
    Route::delete('queries-batch-delete', 'QueryOrdersHomeController@batchDelete')->name('query-batch-delete');
    Route::resource('deliveries', 'DeliveryOrdersHomeController');
    Route::resource('inbound-orders', 'InboundOrdersHomeController');
    Route::post('inbound-orders/batch-store', 'InboundOrdersHomeController@batchStore')->name('inbound-orders.batch-store');
    Route::resource('outbound-orders', 'OutboundOrdersHomeController');
    Route::get('piers', 'HomeController@piers')->name('piers');
    Route::get('geocode', 'HomeController@getPostalCode')->name('geocode');
    Route::post('deliveries/duplicate', 'DeliveryOrdersHomeController@duplicate')->name('duplicate');
    Route::post('upload-do-link/{id}', 'DeliveryOrdersHomeController@getExternalCode')->name('upload-do-link');
});

Route::group(['namespace' => 'Truck', 'prefix' => 'admin/truck-service', 'as' => 'admin.truck.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    Route::resource('queries', 'QueryOrdersAdminController');
    Route::resource('deliveries', 'DeliveryOrdersAdminController');
    Route::resource('inbound-orders', 'InboundOrdersAdminController');
    Route::resource('outbound-orders', 'OutboundOrdersAdminController');
    Route::get('piers', 'HomeController@piers')->name('piers');
});

// 对外短链接
Route::get('/t/{code}', 'External\ShortLinkController@index')->name('external.short-link');
Route::group(['namespace' => 'External', 'prefix' => 'external', 'as' => 'external.'], function () {
    Route::get('/truck-delivery', 'TruckDeliveryOrderController@limitedDetail')->name('truck-delivery-order-detail');
    Route::post('/truck-delivery', 'TruckDeliveryOrderController@uploadDoFile')->name('truck-delivery-order-upload');
});

// Api V1
Route::group(['namespace' => 'Api\V1', 'prefix' => 'api/v1', 'middleware' => 'auth.guard:api'], function () {
    // 卡车询价单查询
    Route::get('truck-service/queries', ['as' => 'api.v1.truckQueryOrderIndex', 'uses' => 'TruckQueryOrderController@index']);
    // 卡车创建询价单
    Route::post('truck-service/queries', ['as' => 'api.v1.truckQueryOrderStore', 'uses' => 'TruckQueryOrderController@store']);
    // 卡车提交询价单
    Route::post('truck-service/submit-query', ['as' => 'api.v1.truckQueryOrderSubmit', 'uses' => 'TruckQueryOrderController@submit']);
    // 卡车送货单查询
    Route::get('truck-service/deliveries', ['as' => 'api.v1.truckDeliveryOrderIndex', 'uses' => 'TruckDeliveryOrderController@index']);
    // 卡车创建送货单
    Route::post('truck-service/deliveries', ['as' => 'api.v1.truckDeliveryOrderStore', 'uses' => 'TruckDeliveryOrderController@store']);
    // 创建库内操作单
    Route::post('truck-service/inbound-orders', ['as' => 'api.v1.truckInboundOrderStore', 'uses' => 'TruckInboundOrderController@store']);
    // 卡车库内操作单查询
    Route::get('truck-service/inbound-orders', ['as' => 'api.v1.truckInboundOrderIndex', 'uses' => 'TruckInboundOrderController@index']);
    // 卡车库内操作单详情
    Route::get('truck-service/inbound-orders/{id}', ['as' => 'api.v1.truckInboundOrderShow', 'uses' => 'TruckInboundOrderController@show']);
    // 卡车库内操作单提交
    Route::post('truck-service/inbound-orders/submit', ['as' => 'api.v1.truckInboundOrderSubmit', 'uses' => 'TruckInboundOrderController@submit']);
    // 卡车库内操作单作废
    Route::post('truck-service/inbound-orders/delete', ['as' => 'api.v1.truckInboundOrderDelete', 'uses' => 'TruckInboundOrderController@delete']);
    // 卡车操作条目详情
    Route::get('truck-service/outbound-orders/{id}', ['as' => 'api.v1.truckOutboundOrderShow', 'uses' => 'TruckOutboundOrderController@show']);
});
