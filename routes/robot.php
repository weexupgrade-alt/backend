<?php

Route::group(['namespace' => 'Robot', 'prefix' => 'admin/robot', 'as' => 'admin.robot.', 'middleware' => ['auth.guard:admin', 'auth', 'admin']], function () {
    Route::resource('robots', 'RobotsAdminController');
    Route::resource('robot-tote-types', 'RobotToteTypesAdminController');
    Route::resource('robot-totes', 'RobotTotesAdminController');
    Route::resource('robot-tote-bins', 'RobotToteBinsAdminController');
});
