<?php

use App\OutboundOrderDeliveryBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderDeliveryBoxItem::class, function (Faker $faker) {
    return [
        'commodity_id' => $faker->randomNumber(),
        'box_id' => $faker->randomNumber(),
        'count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
