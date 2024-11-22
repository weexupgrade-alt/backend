<?php

use App\OutboundOrderPickingBatch;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderPickingBatch::class, function (Faker $faker) {
    return [
        'state' => $faker->word(),
        'robot_completed' => false,
        'robot_job_created' => false,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
