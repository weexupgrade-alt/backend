<?php

use App\DeprecatedUserManagerProfit;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(DeprecatedUserManagerProfit::class, function (Faker $faker) {
    return [
        'orderable_type' => $faker->word(),
        'orderable_id' => $faker->randomNumber(),
        'order_state' => $faker->word(),
        'admin_user_id' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'order_type' => $faker->word(),
        'user_id' => $faker->numberBetween(1,100),
        'price_table' => json_encode([]),
    ];
});
