<?php

// 不鉴权路由
Route::get('/mobile/get-latest-version', 'Mobile\MobileAppController@getLatestVersion')->name('mobile.get-latest-version');
Route::post('/mobile/github-release', 'Mobile\MobileAppController@githubRelease')->name('mobile.github-release');
Route::post('/mobile/login-with-code', 'Mobile\MobileAppController@loginWithCode')->name('mobile.login-with-code');

Route::group(['namespace' => 'Mobile', 'prefix' => 'admin/mobile', 'as' => 'admin.mobile.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    Route::get('get-login-code', 'MobileAdminController@getLoginCode')->name('get-login-code');
});
