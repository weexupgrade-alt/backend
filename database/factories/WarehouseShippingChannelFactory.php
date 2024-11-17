<?php

use App\Models\WarehouseShippingChannel;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseShippingChannel::class, function (Faker $faker) {
    return [
        'warehouse_id' => 1,
        'channel_key' => $faker->name,
        'status' => WarehouseShippingChannel::STATUS_ACTIVE
    ];
});
