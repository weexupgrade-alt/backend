<?php

Route::group(['namespace' => 'Api\Check'], function () {
    // dispatch请求主服务检查订单是否存在
    Route::post('dispatch-order-exists', ['as' => 'dispatch.check.order.exists', 'uses' => 'DispatchCheckController@orderExits']);
});
