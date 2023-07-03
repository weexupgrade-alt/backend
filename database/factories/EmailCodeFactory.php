<?php

use App\EmailCode;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(EmailCode::class, function (Faker $faker) {
    return [
        'email' => $faker->word(),
        'code' => $faker->word(),
        'status' => 0,
        'user_id' => $faker->randomNumber(),
        'expire_time' => Carbon::now()->addDays(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
