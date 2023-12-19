<?php

use App\BatchOutboundOrder;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BatchOutboundOrder::class, function (Faker $faker) {
    return [
        'state' => $faker->word(),
        'robot_completed' => $faker->boolean(),
        'robot_job_created' => $faker->boolean(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
