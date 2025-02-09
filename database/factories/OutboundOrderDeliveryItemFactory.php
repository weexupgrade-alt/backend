<?php

use App\Commodity;
use App\OutboundOrderDeliveryItem;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderDeliveryItem::class, function (Faker $faker) {
    return [
//        'delivery_id' => function () {
//            return factory(OutboundOrderDelivery::class)->create()->id;
//        },
        'count' => $faker->randomNumber(),
        'commodity_id' => function () {
            return factory(Commodity::class)->create()->id;
        },
        'lock_status' => null,

    ];
});
