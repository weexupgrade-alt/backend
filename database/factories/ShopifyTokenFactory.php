<?php

use App\ShopifyToken;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ShopifyToken::class, function (Faker $faker) {
    return [
        'shop_url' => $faker->url(),
        'access_token' => Str::random(10),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),

        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
