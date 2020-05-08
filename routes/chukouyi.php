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

Route::group([
    'namespace' => 'App\Http\Controllers\Api\V1\Chukouyi',
    'prefix' => 'chukouyi',
], function () {
    // 鉴权路由
    Route::group(['middleware' => 'auth:api'], function () {
        // SKU信息推送
        Route::post('commodities/store', [
            'as' => 'api.v1.commodities.store',
            'uses' => 'CommoditiesController@store'
        ]);


        // 出口易创建出库单
        Route::post('create-outbound-orders', [
            'as' => 'api.v1.outboundOrders.create',
            'uses' => 'OutboundOrdersController@createOutBoundOrder'
        ]);

        // 出口易取消出库单
        Route::get('outbound-orders/{orderId}/cancellations', [
            'as' => 'api.v1.outboundOrders.delete',
            'uses' => 'OutboundOrdersController@cancleOrder'
        ]);



        // 出口易创建入库单
        Route::post('warehouse-entries', [
            'as' => 'api.v1.inboundOrders',
                        'uses' => 'WarehouseEntryController@createOrder'
        ]);
    });
});
