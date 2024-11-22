<?php

use App\Models\OutboundOrderDeliveryItemNewBarcode;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderDeliveryItemNewBarcode::class, function (Faker $faker) {
    return [
        'item_id' => $faker->randomNumber(),
        'new_barcode' => $faker->word,
        'count' => $faker->randomNumber(),
        'new_barcode_image_url' => null
    ];
});
