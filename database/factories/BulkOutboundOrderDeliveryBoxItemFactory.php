<?php

use App\BulkOutboundOrderDeliveryBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkOutboundOrderDeliveryBoxItem::class, function (Faker $faker) {
    return [
        'commodity_id' => $faker->randomNumber(),
        'box_id' => $faker->randomNumber(),
        'count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
