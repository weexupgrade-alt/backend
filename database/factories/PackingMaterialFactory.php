<?php

use App\OutboundOrder;
use App\PackingMaterial;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(PackingMaterial::class, function (Faker $faker) {
    return [
        'chinese_name' => $faker->name(),
        'english_name' => $faker->name(),
        'charge' => $faker->numberBetween(1, 100),
        'length' => $faker->numberBetween(1, 100),
        'width' => $faker->numberBetween(1, 100),
        'height' => $faker->numberBetween(1, 100),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'barcode'   => 'BOX_' . $faker->numberBetween(1, 100),
        'weight' => $faker->numberBetween(1, 100),
        'type' => OutboundOrder::PACKAGE_TYPE_BOX,
        'currency' => "USD"
    ];
});
