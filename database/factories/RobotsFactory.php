<?php

namespace Database\Factories;

use App\Models\Robot;
use App\Services\External\Robot\RobotService;
use Carbon\Carbon;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    Robot::class,
    function (Faker $faker) {
        return [
            'robot_sn' => RobotService::createRequestId(),
            'warehouse_id' => 1,
            'description' => $faker->sentence(),
            'active' => $faker->boolean(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
