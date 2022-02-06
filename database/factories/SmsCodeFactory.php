<?php

use App\SmsCode;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(SmsCode::class, function (Faker $faker) {
    return [
        'phone' => $faker->phoneNumber(),
        'code' => $faker->word(),
        'status' => $faker->randomNumber(),
        'expire_time' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
