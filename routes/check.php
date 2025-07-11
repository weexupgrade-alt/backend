<?php

Route::group(['namespace' => 'Api\Check', 'middleware' => ['check.token']], function () {
    // dispatch请求主服务检查订单是否存在
    Route::post('dispatch-order-exists', ['as' => 'dispatch.check.order.exists', 'uses' => 'DispatchCheckController@orderExits']);
});
