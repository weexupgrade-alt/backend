<?php

use App\Commodity;
use App\BulkOutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderDeliveryItem::class, function (Faker $faker) {
    return [
        'delivery_id' => function () {
            return factory(OutboundOrderDelivery::class)->create()->id;
        },
        'count' => $faker->randomNumber(),
        'commodity_id' => function () {
            return factory(Commodity::class)->create()->id;
        },
        'lock_status' => null,
    ];
});
