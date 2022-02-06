<?php

use App\ReconcileLog;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ReconcileLog::class, function (Faker $faker) {
    return [
        'logable_type' => $faker->word(),
        'logable_id' => $faker->randomNumber(),
        'status' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'remark' => $faker->word(),
    ];
});
