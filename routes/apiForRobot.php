<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API for robot Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
Route::group(['namespace' => 'App\Http\Controllers\Api\Robot'], function () {
    // 鉴权路由
    Route::group(['middleware' => 'robot.api.token'], function () {
        Route::post(
            'putawayJobRequest',
            [
                'as' => 'api.robot.putawayJobRequest',
                'uses' => 'RobotController@putawayJobRequest'
            ]
        );
        Route::post(
            'putawayJobResult',
            [
                'as' => 'api.robot.putawayJobResult',
                'uses' => 'RobotController@putawayJobResult'
            ]
        );
        Route::post(
            'orderJobResult',
            [
                'as' => 'api.robot.orderJobResult',
                'uses' => 'RobotController@orderJobResult'
            ]
        );
    });

    // 不鉴权路由
    Route::group([], function () {
        Route::post(
            'login',
            [
                'as' => 'api.robot.login',
                'uses' => 'LoginController@login'
            ]
        );

        Route::get(
            'alive',
            function () {
                return "It's OK!";
            }
        )->name('api.robot.alive');
    });
});
