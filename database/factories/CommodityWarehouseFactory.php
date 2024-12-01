<?php

use App\Commodity;
use App\Warehouse;
use App\CommodityWarehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(CommodityWarehouse::class, function (Faker $faker) {
    return [
        'data_type' => 'commodity',
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'sorting_count' => $faker->randomNumber(),
        'total_mounted_count' => $faker->randomNumber(),
        'commodity_id' => function () {
            return factory(Commodity::class)->create()->id;
        },
        'storage_area' => $faker->randomElement([Warehouse::AREA_RACK, Warehouse::AREA_STACK]),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
