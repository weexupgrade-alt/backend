<?php

use App\BulkOutboundOrderDeliveryTempItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkOutboundOrderDeliveryTempItem::class, function (Faker $faker) {
    return [
        'delivery_id' => $faker->randomNumber(),
        'count' => $faker->randomNumber(),
        'commodity_id' => $faker->randomNumber(),
        'weight' => $faker->numberBetween(1,100),
        'width' => $faker->numberBetween(1,100),
        'height' => $faker->numberBetween(1,100),
        'length' => $faker->numberBetween(1,100),
        'volume' => $faker->numberBetween(1,100),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
