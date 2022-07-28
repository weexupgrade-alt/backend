<?php

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkCommodityWarehouse::class, function (Faker $faker) {
    return [
        'warehouse_id' => $faker->randomNumber(),
        'total_mounted_count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),

        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
    ];
});
