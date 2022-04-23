<?php

use App\StatisticalData;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(StatisticalData::class, function (Faker $faker) {
    return [
        'barcode' => $faker->word(),
        'sku' => $faker->word(),
        'user_id' => $faker->randomNumber(),
        'week' => $faker->randomNumber(),
        'twoweek' => $faker->randomNumber(),
        'month' => $faker->randomNumber(),
        'year' => $faker->randomNumber(),
        'weekTotal' => $faker->randomNumber(),
        'lastWeekTotal' => $faker->randomNumber(),
        'week_status' => $faker->randomNumber(),
        'week_change' => $faker->randomNumber(),
        'week_ratio' => $faker->numberBetween(1,100),
        'monthTotal' => $faker->randomNumber(),
        'premonthTotal' => $faker->randomNumber(),
        'month_status' => $faker->randomNumber(),
        'month_change' => $faker->randomNumber(),
        'month_ratio' => $faker->numberBetween(1,100),
        'status' => $faker->randomNumber(),
        'ctime' => $faker->numberBetween(1,100),
        'age' => $faker->numberBetween(1,100),
        'storage_count' => $faker->randomNumber(),
        'type' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
