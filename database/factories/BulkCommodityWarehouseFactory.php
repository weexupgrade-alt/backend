<?php

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkCommodityWarehouse::class, function (Faker $faker) {
    return [
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'total_mounted_count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'data_type' => 'bulk_commodity',
        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
    ];
});
