<?php

use App\UserBill;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(UserBill::class, function (Faker $faker) {
    return [
        'user_id' => $faker->randomNumber(),
        'order_id' => $faker->randomNumber(),
        'remark' => $faker->word(),
        'amount' => $faker->numberBetween(1,100),
        'status' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'meta' => json_encode([]),
    ];
});
