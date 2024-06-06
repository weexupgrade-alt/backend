<?php

// 不鉴权路由
Route::get('/mobile/get-latest-version', 'Mobile\MobileController@getLatestVersion')->name('mobile.get-latest-version');
