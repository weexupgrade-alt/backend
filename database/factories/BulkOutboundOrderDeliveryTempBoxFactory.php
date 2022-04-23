<?php

use App\BulkOutboundOrderDeliveryTempBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkOutboundOrderDeliveryTempBox::class, function (Faker $faker) {
    return [
        'delivery_id' => $faker->randomNumber(),
        'packing_material_id' => $faker->randomNumber(),
        'meta' => $faker->word(),
        'weight' => $faker->numberBetween(1,100),
        'height' => $faker->numberBetween(1,100),
        'used' => $faker->randomNumber(),
        'status' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'commodity_id' => $faker->randomNumber(),
        'box_number' => $faker->randomNumber(),
    ];
});
