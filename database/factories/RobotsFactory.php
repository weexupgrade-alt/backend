<?php

namespace Database\Factories;

use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\Robot;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    Robot::class,
    function (Faker $faker) {
        return [
            'robot_sn' => $faker->word(),
            'warehouse_id' => 1,
            'description' => $faker->sentence(),
            'active' => $faker->boolean(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
