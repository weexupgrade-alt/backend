<?php

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkOutboundOrderDeliveryItem::class, function (Faker $faker) {
    return [
        'delivery_id' => function () {
            return factory(BulkOutboundOrderDelivery::class)->create()->id;
        },
        'count' => $faker->randomNumber(),
        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
        'lock_status' => null,
    ];
});
