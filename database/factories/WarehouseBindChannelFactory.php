<?php

use App\Models\WarehouseBindChannel;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseBindChannel::class, function (Faker $faker) {
    return [
        'warehouse_id' => 1,
        'channel_key' => $faker->name,
        'status' => WarehouseBindChannel::STATUS_ACTIVE
    ];
});
