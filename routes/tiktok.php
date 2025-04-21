<?php

// 系统内部访问接口

Route::group(['namespace' => 'Api\Tiktok'], function () {
    // 订单取消
    Route::post('webhook', ['as' => 'tiktok.api.webhook', 'uses' => 'ApiController@webhook']);
});
