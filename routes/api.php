<?php

use App\Http\Controllers\Api\V3\CommoditiesController;
use App\Http\Controllers\Api\V3\InboundOrderController;
use App\Http\Controllers\Api\V3\OutboundOrdersController;
use App\Http\Controllers\Api\V3\ShippingChannelsController;
use App\Http\Controllers\Api\V3\TruckDeliveryOrderController;
use App\Http\Controllers\Api\V3\TruckInboundOrderController;
use App\Http\Controllers\Api\V3\TruckOutboundOrderController;
use App\Http\Controllers\Api\V3\TruckQueryOrderController;
use App\Http\Controllers\Api\V3\WarehousesController;
use App\Http\Middleware\V3ApiModifyRequestResponseMiddleware;
use App\Http\Requests\Api\V3\OutboundOrderCustomerLabelRequest;
use App\Http\Middleware\ApiTokenMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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
    Route::get('shipping-channels', ['as' => 'api.v1.shipping-channels.index', 'uses' => 'ShippingChannelsController@index']);

    // 鉴权路由
    Route::group(['middleware' => 'auth.guard:api'], function () {
        Route::post('shipping-charge-calculate', [
            'as' => 'api.v1.shipping-channels.shipping-charge-calculate',
            'uses' => 'ShippingChannelsController@shippingChargeCalculate'
        ]);

        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::get('warehouses', ['as' => 'api.v1.warehouses.index', 'uses' => 'WarehousesController@index']);

        // 产品查询
        Route::get('commodities', ['as' => 'api.v1.commodities.index', 'uses' => 'CommoditiesController@index']);
        Route::get('commodities/{key}', ['as' => 'api.v1.commodities.show', 'uses' => 'CommoditiesController@show']);
        Route::get('bulk-commodities', ['as' => 'api.v1.bulk-commodities.index', 'uses' => 'BulkCommoditiesController@index']);
        Route::get('bulk-commodities/{key}', ['as' => 'api.v1.bulk-commodities.show', 'uses' => 'BulkCommoditiesController@show']);

        // 库存信息查询
        Route::get('commodities/{key}/stockInfo', ['as' => 'api.v1.commodities.stockInfo', 'uses' => 'CommoditiesController@stockInfo']);
        Route::get('commodity-stock-infos', ['as' => 'api.v1.commodities.stockInfoList', 'uses' => 'CommoditiesController@stockInfoList']);

        Route::get('bulk-commodities/{key}/stockInfo', ['as' => 'api.v1.bulk-commodities.stockInfo', 'uses' => 'BulkCommoditiesController@stockInfo']);
        Route::get('bulk-commodity-stock-infos', ['as' => 'api.v1.bulk-commodities.stockInfoList', 'uses' => 'BulkCommoditiesController@stockInfoList']);


        // 出库单
        Route::get('outbound-orders', ['as' => 'api.v1.outboundOrders.index', 'uses' => 'OutboundOrdersController@index']);
        Route::get('bulk-outbound-orders', ['as' => 'api.v1.bulk-outboundOrders.index', 'uses' => 'BulkOutboundOrdersController@index']);

        // 根据单号查询出库单
        Route::get('outbound-orders/{orderId}', ['as' => 'api.v1.outboundOrders.show', 'uses' => 'OutboundOrdersController@show']);
        Route::get('bulk-outbound-orders/{queryValue}', ['as' => 'api.v1.bulk-outboundOrders.show', 'uses' => 'BulkOutboundOrdersController@show']);
        // 根据erp单号查询出库单
        Route::get('outbound-orders/erp/{erpOrderId}', ['as' => 'api.v1.outboundOrders.erpShow', 'uses' => 'OutboundOrdersController@erpShow']);

        // 创建出库单
        Route::post('outbound-orders', ['as' => 'api.v1.outboundOrders.store', 'uses' => 'OutboundOrdersController@store']);
        Route::post('outbound-direct-orders', ['as' => 'api.v1.outboundDirectOrders.store', 'uses' => 'OutboundOrdersController@dierctOrder']);
        Route::post('bulk-outbound-orders', ['as' => 'api.v1.bulk-OutboundOrders.store', 'uses' => 'BulkOutboundOrdersController@store']);
        Route::post('bulk-outbound-orders/update-tracking', ['as' => 'api.v1.bulk-OutboundOrders.updateTracking', 'uses' => 'BulkOutboundOrdersController@updateTracking']);

        // 取消出库单
        Route::post('cancel-orders', ['as' => 'api.v1.outboundDirectOrders.cancel', 'uses' => 'OutboundOrdersController@cancel']);

        //获取物流信息
        Route::post('outbound-orders/get-tracking-status', ['as' => 'api.v1.outboundOrders.tracking', 'uses' => 'OutboundOrdersController@getTrackStatus']);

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
});

Route::group(['namespace' => 'App\Http\Controllers\Api\V2', 'prefix' => 'v2'], function () {
    // 运输渠道查询
    Route::get('shipping-channels', ['as' => 'api.v2.shipping-channels.index', 'uses' => 'ShippingChannelsController@index']);

    // 鉴权路由
    Route::group(['middleware' => 'auth.guard:api'], function () {
        Route::post('shipping-charge-calculate', [
            'as' => 'api.v2.shipping-channels.shipping-charge-calculate',
            'uses' => 'ShippingChannelsController@shippingChargeCalculate'
        ]);

        Route::get('/user', function (Request $request) {
            return $request->user();
        });

        Route::get('warehouses', ['as' => 'api.v2.warehouses.index', 'uses' => 'WarehousesController@index']);

        // 产品查询
        Route::get('commodities', ['as' => 'api.v2.commodities.index', 'uses' => 'CommoditiesController@index']);
        Route::get('commodities/{key}', ['as' => 'api.v2.commodities.show', 'uses' => 'CommoditiesController@show']);
        Route::get('bulk-commodities', ['as' => 'api.v2.bulk-commodities.index', 'uses' => 'BulkCommoditiesController@index']);
        Route::get('bulk-commodities/{key}', ['as' => 'api.v2.bulk-commodities.show', 'uses' => 'BulkCommoditiesController@show']);

        // 创建头程
        Route::post('warehouse-entries', ['as' => 'api.v2.warehouse-entries.store', 'uses' => 'WarehouseEntriesController@store']);
        Route::post('bulk-warehouse-entries', ['as' => 'api.v2.bulk-warehouse-entries.store', 'uses' => 'BulkWarehouseEntriesController@store']);

        // 库存信息查询
        Route::get('commodities/{key}/stockInfo', ['as' => 'api.v2.commodities.stockInfo', 'uses' => 'CommoditiesController@stockInfo']);
        Route::get('commodity-stock-infos', ['as' => 'api.v2.commodities.stockInfoList', 'uses' => 'CommoditiesController@stockInfoList']);
        Route::get('bulk-commodities/{key}/stockInfo', ['as' => 'api.v2.bulk-commodities.stockInfo', 'uses' => 'BulkCommoditiesController@stockInfo']);
        Route::get('bulk-commodity-stock-infos', ['as' => 'api.v2.bulk-commodities.stockInfoList', 'uses' => 'BulkCommoditiesController@stockInfoList']);

        // 出库单
        Route::get('outbound-orders', ['as' => 'api.v2.outboundOrders.index', 'uses' => 'OutboundOrdersController@index']);
        Route::get('bulk-outbound-orders', ['as' => 'api.v2.bulk-outboundOrders.index', 'uses' => 'BulkOutboundOrdersController@index']);

        // 根据单号查询出库单
        Route::get('outbound-orders/{orderId}', ['as' => 'api.v2.outboundOrders.show', 'uses' => 'OutboundOrdersController@show']);
        Route::get('bulk-outbound-orders/{queryValue}', ['as' => 'api.v2.bulk-outboundOrders.show', 'uses' => 'BulkOutboundOrdersController@show']);
        // 根据erp单号查询出库单
        Route::get('outbound-orders/erp/{erpOrderId}', ['as' => 'api.v2.outboundOrders.erpShow', 'uses' => 'OutboundOrdersController@erpShow']);

        // 创建出库单
        Route::post('outbound-orders', ['as' => 'api.v2.outboundOrders.store', 'uses' => 'OutboundOrdersController@store']);
        Route::post('outbound-direct-orders', ['as' => 'api.v2.outboundDirectOrders.store', 'uses' => 'OutboundOrdersController@dierctOrder']);
        Route::post('bulk-outbound-orders', ['as' => 'api.v2.bulk-OutboundOrders.store', 'uses' => 'BulkOutboundOrdersController@store']);
        Route::post('bulk-outbound-orders/update-tracking', ['as' => 'api.v2.bulk-OutboundOrders.updateTracking', 'uses' => 'BulkOutboundOrdersController@updateTracking']);

        Route::post('bulk-outbound-orders/customer-label', ['as' => 'api.v2.bulk-OutboundOrders.storeCustomerLabel', 'uses' => 'BulkOutboundOrdersController@storeCustomerLabel']);
        Route::post('bulk-outbound-orders/bill-to-third', ['as' => 'api.v2.bulk-OutboundOrders.storeBillToThird', 'uses' => 'BulkOutboundOrdersController@storeBillToThird']);

        // 取消出库单
        Route::post('cancel-orders', ['as' => 'api.v2.outboundDirectOrders.cancel', 'uses' => 'OutboundOrdersController@cancel']);
        // 作废大宗出库订单
        Route::delete('bulk-outbound-orders/{orderId}', ['as' => 'api.v2.bulk-outboundOrders.destroy', 'uses' => 'BulkOutboundOrdersController@destroy']);

        //获取物流信息
        Route::post('outbound-orders/get-tracking-status', ['as' => 'api.v2.outboundOrders.tracking', 'uses' => 'OutboundOrdersController@getTrackStatus']);
        // 文件上传
        Route::post('upload-file', ['as' => 'api.v2.uploadFile', 'uses' => 'FileUploadController@upload']);
    });
});
/**
 * V3版本接口
 */
Route::group(['namespace' => 'App\Http\Controllers\Api\V3', 'prefix' => 'v3'], function () {
    Route::group(['middleware' => [
        'auth.guard:api',
        V3ApiModifyRequestResponseMiddleware::class,
    ]], function () {
        # 仓库
        Route::prefix('warehouses')->group(function () {
            # 获取仓库列表
            Route::get('/', [WarehousesController::class, 'index'])
                ->name('api.v3.warehouses.index');
            # 切换当前仓库
            Route::put('/set-default', [WarehousesController::class, 'setDefault'])
                ->name('api.v3.warehouses.set-default');
        });

        # 产品
        Route::prefix('commodities')->group(function () {
            # 获取产品列表
            Route::get('/', [CommoditiesController::class, 'index'])
                ->name('api.v3.commodities.index');
            # 获取产品详情
            Route::get('/{barCodeOrSKU}', [CommoditiesController::class, 'show'])
                ->name('api.v3.commodities.show');
        });

        # 库存
        Route::prefix('warehouse-storages')->group(function () {
            # 查询库存产品详情
            Route::get('/stocks/{barCodeOrSKU}', [CommoditiesController::class, 'stockInfo'])
                ->name('api.v3.warehouse-storages.stocks.stockInfo');
            # 查询库存产品列表
            Route::get('/stocks', [CommoditiesController::class, 'stockInfoList'])
                ->name('api.v3.warehouse-storages.stocks');
        });

        # 入库单
        Route::prefix('inbound-orders')->group(function () {
            # 创建入库单
            Route::post('/', [InboundOrderController::class, 'store'])
                ->name('api.v3.inbound-order.store');
            # 入库单详情
            Route::get('/{entryId}', [InboundOrderController::class, 'show'])
                ->name('api.v3.inbound-order.show');
            # 入库单列表
            Route::get('/', [InboundOrderController::class, 'index'])
                ->name('api.v3.inbound-order.index');
            # 更新入库单
            Route::put('/{entryId}', [InboundOrderController::class, 'update'])
                ->name('api.v3.inbound-order.update');
            # 作废入库单
            Route::delete('/{entryId}', [InboundOrderController::class, 'destroy'])
                ->name('api.v3.inbound-order.destroy');
        });

        # 物流渠道
        Route::prefix('shipping-channels')->group(function () {
            # 运输渠道查询
            Route::get('/', [ShippingChannelsController::class, 'index'])
                ->name('api.v3.shipping-channels');
            # 获取物流信息
            Route::get('tracking-info', [OutboundOrdersController::class, 'getTrackStatus'])
                ->name('api.v3.shipping-channels.tracking-info');
            # 运输费用计算
            Route::post('/charge-calculate', [ShippingChannelsController::class, 'shippingChargeCalculate'])
                ->name('api.v3.shipping-channels.charge-calculate');
        });

        # 出库单
        Route::prefix('outbound-orders')->group(function () {
            # 查询出库单列表
            Route::get('/', [OutboundOrdersController::class, 'index'])
                ->name('api.v3.outboundOrders.index');
            # 查询出库单详情
            Route::get('/{orderId}', [OutboundOrdersController::class, 'show'])
                ->name('api.v3.outboundOrders.show');
            # erpOrderId查询出库单详情
            Route::get('/erp/{erpOrderId}', [OutboundOrdersController::class, 'erpShow'])
                ->name('api.v3.outboundOrders.erpShow');
            # 创建出库单 根据不同的出库单类型
            Route::post('/', [OutboundOrdersController::class, 'store'])
                ->name('api.v3.outboundOrders.store');
            Route::delete('/{orderId}', [OutboundOrdersController::class, 'destroy'])
                ->name('api.v3.outboundDirectOrders.destroy');
            # 更新tracking信息
            Route::put('/update-tracking/{trackingNo}', [OutboundOrdersController::class, 'updateTracking'])
                ->name('api.v3.outboundOrders.updateTracking');
        });

        # 卡车平台 note: GongZiYan: 以下接口暂时停止使用
        Route::prefix('trucks')->group(function () {
            # 询价单列表
            Route::get('/queries', [TruckQueryOrderController::class, 'index'])
                ->name('api.v3.trucks.queries.index');
            # 创建询价单
            Route::post('/queries', [TruckQueryOrderController::class, 'store'])
                ->name('api.v3.trucks.queries.store');
            # 提交询价
            Route::put('/submit-query/{querySnOrOrderId}', [TruckQueryOrderController::class, 'submit'])
                ->name('api.v3.trucks.queries.submit');

            # 送货单列表
            Route::get('/deliveries', [TruckDeliveryOrderController::class, 'index'])
                ->name('api.v3.trucks.deliveries.index');
            # 创建送货单
            Route::post('/deliveries', [TruckDeliveryOrderController::class, 'store'])
                ->name('api.v3.trucks.deliveries.store');

            # 入单列表
            Route::get('/inbound-orders', [TruckInboundOrderController::class, 'index'])
                ->name('api.v3.trucks.inbound-orders.index');
            # 入单详情
            Route::get('/inbound-orders/{id}', [TruckInboundOrderController::class, 'show'])
                ->name('api.v3.trucks.inbound-orders.show');
            # 创建入单
            Route::post('/inbound-orders', [TruckInboundOrderController::class, 'store'])
                ->name('api.v3.trucks.inbound-orders.store');
            # 提交入单
            Route::put('/inbound-orders/submit/{InboundSnOrOrderId}', [TruckInboundOrderController::class, 'submit'])
                ->name('api.v3.trucks.inbound-orders.submit');
            # 作废入单
            Route::delete('/inbound-orders/{inboundSnOrOrderId}', [TruckInboundOrderController::class, 'delete'])
                ->name('api.v3.trucks.inbound-orders.delete');

            # 出单详情
            Route::get('/outbound-orders/{id}', [TruckOutboundOrderController::class, 'show'])
                ->name('api.v3.trucks.outbound-orders.show');
        });
    });
});

//不鉴权
Route::group(['namespace' => 'App\Http\Controllers\Api\V3', 'prefix' => 'v3'], function () {
//    Route::get(@deprecated
//        'measure-upload-get',
//        ['as' => 'api.v3.measure-upload-get', 'uses' => 'GeometryExternallyController@uploadGet']
//    )->name('v3.measure-upload-get')->withoutMiddleware([ApiTokenMiddleware::class]);
    // 几何业务接口
    Route::post(
        'measure-upload-post',
        ['as' => 'api.v3.measure.upload.post', 'uses' => 'GeometryExternallyController@uploadPost']
    )->name('api.v3.measure.upload.post')->withoutMiddleware([ApiTokenMiddleware::class]);
//    Route::get(@deprecated
//        'measure-pic',
//        ['as'   => 'api.v3.measure-pic', 'uses' => 'GeometryExternallyController@uploadImage']
//    )->name('v3.measure-pic')->withoutMiddleware([ApiTokenMiddleware::class]);
});
