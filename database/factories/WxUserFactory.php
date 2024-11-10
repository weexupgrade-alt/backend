<?php

use App\WxUser;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WxUser::class, function (Faker $faker) {
    return [
        'openid' => 0,
        'user_id' => 80000,
        'status' => 1,
        'nickname' => $faker->word(),
        'avatar' => $faker->imageUrl(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
