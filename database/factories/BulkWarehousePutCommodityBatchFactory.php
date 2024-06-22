<?php

use App\BulkWarehousesPutStorageBatch;
use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(\App\BulkWarehousesPutCommodityBatch::class, function (Faker $faker) {
    return [
        'parent_batch_id' => function () {
            return factory(BulkWarehousesPutStorageBatch::class)->create()->id;
        },
        'commodity_id' => $faker->randomNumber(),
        'data_type' => 'bulk_commodity',
        'deleted_at' => null,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
