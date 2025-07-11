<?php

use App\AdminUser;
use App\BackendTask;
use App\Services\Business\BackendTask\BackendTaskService;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BackendTask::class, function (Faker $faker) {
    return [
         'id' => $faker->randomNumber(),
         'type' => $faker->randomElement(array_keys(BackendTaskService::types())),
        'status' => BackendTask::activeStatusList()[0],
        'user_type' => $faker->randomElement([AdminUser::class,User::class]),
        'user_id' => $faker->randomNumber(),
        'progress_total' => $faker->randomNumber(),
        'progress_current' => 0,
        'succeed_num' => 0,
        'failed_ids' => null,
        'targets' => [],
        'params' => [],
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'started_at' => null,
        'ended_at' => null,
        'deleted_at' => null,
    ];
});
