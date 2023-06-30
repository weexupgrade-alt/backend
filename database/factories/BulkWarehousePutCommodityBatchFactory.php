<?php

use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(\App\BulkWarehousesPutCommodityBatch::class, function (Faker $faker) {
    return [
        'parent_batch_id' => $faker->randomNumber(),
        'commodity_id' => $faker->randomNumber(),
        'deleted_at' => null,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
