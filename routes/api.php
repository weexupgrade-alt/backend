<?php

use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::group(['namespace' => 'App\Http\Controllers\Api\V1', 'prefix' => 'v1'], function () {
    // 运输渠道查询
    Route::get('shipping-channels', [
        'as' => 'api.v1.shipping-channels.index',
        'uses' => 'ShippingChannelsController@index'
    ]);

    // 鉴权路由
    Route::group(['middleware' => 'auth.guard:api'], function () {
        Route::post('shipping-charge-calculate', [
            'as' => 'api.v1.shipping-channels.shipping-charge-calculate',
            'uses' => 'ShippingChannelsController@ShippingChargeCalculate'
        ]);

        // Get current user infomation
        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::get('warehouses', ['as' => 'api.v1.warehouses.index', 'uses' => 'WarehousesController@index']);

        // 产品查询
        Route::get('commodities', ['as' => 'api.v1.commodities.index', 'uses' => 'CommoditiesController@index']);
        Route::get('commodities/{key}', ['as' => 'api.v1.commodities.show', 'uses' => 'CommoditiesController@show']);

        // 库存信息查询
        Route::get('commodities/{key}/stockInfo', [
            'as' => 'api.v1.commodities.stockInfo',
            'uses' => 'CommoditiesController@stockInfo'
        ]);
        Route::get('commodity-stock-infos', [
            'as' => 'api.v1.commodities.stockInfoList',
            'uses' => 'CommoditiesController@stockInfoList'
        ]);

        // 出库单
        Route::get('outbound-orders', [
            'as' => 'api.v1.outboundOrders.index',
            'uses' => 'OutboundOrdersController@index'
        ]);

        // 根据单号查询出库单
        Route::get('outbound-orders/{orderId}', [
            'as' => 'api.v1.outboundOrders.show',
            'uses' => 'OutboundOrdersController@show'
        ]);
        // 根据erp单号查询出库单
        Route::get('outbound-orders/erp/{erpOrderId}', [
            'as' => 'api.v1.outboundOrders.erpShow',
            'uses' => 'OutboundOrdersController@erpShow'
        ]);

        // 创建出库单
        Route::post('outbound-orders', [
            'as' => 'api.v1.outboundOrders.store',
            'uses' => 'OutboundOrdersController@store'
        ]);
        Route::post('bulk-outbound-orders', [
            'as' => 'api.v1.bulkOutboundOrders.store',
            'uses' => 'BulkOutboundOrdersController@store'
        ]);
        Route::post('outbound-direct-orders', [
            'as' => 'api.v1.outboundDirectOrders.store',
            'uses' => 'OutboundOrdersController@dierctOrder'
        ]);

        Route::post('cancel-orders', [
            'as' => 'api.v1.outboundDirectOrders.cancel',
            'uses' => 'OutboundOrdersController@cancel'
        ]);

        //获取物流信息
        Route::post('outbound-orders/get-tracking-status', [
            'as' => 'api.v1.outboundOrders.tracking',
            'uses' => 'OutboundOrdersController@getTrackStatus'
        ]);
    });
});
