<?php

use App\Models\WarehouseBindChannel;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseBindChannel::class, function (Faker $faker) {
    return [
        'warehouse_id' => 1,
        'channel_key' => 'PAC_SS',
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'status' => true,
    ];
});
