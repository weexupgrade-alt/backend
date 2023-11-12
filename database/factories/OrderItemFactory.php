<?php

use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OrderItem::class, function (Faker $faker) {
    return [
        'orderable_id' => function () {
            return factory(OutboundOrder::class)->create()->id;
        },
        'count' => $faker->randomNumber(),
        'orderable_type' => 'App\OutboundOrder',
        'commodity_id' => function () {
            return factory(Commodity::class)->create()->id;
        },
        'lock_status' => null,
    ];
});
