<?php

use App\ProfitRecord;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ProfitRecord::class, function (Faker $faker) {
    return [
        'type' => $faker->word(),
        'count' => $faker->randomNumber(),
        'price' => $faker->numberBetween(1,100),
        'user_id' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
