<?php

// 系统内部访问接口
Route::group(['namespace' => 'Temu', 'middleware' => ['auth.guard:web', 'auth']], function () {
    // 授权域
    // 1.1 授权信息推送接口
    Route::post('warehouse-token-info-push', ['as' => 'temu.warehouse-token-info-push', 'uses' => 'AuthorizationController@tokenInfoPush']);
});
