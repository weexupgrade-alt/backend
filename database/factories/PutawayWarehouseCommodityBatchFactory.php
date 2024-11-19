<?php

use App\Commodity;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(PutawayWarehouseCommodityBatch::class, function (Faker $faker) {
    return [
        'parent_batch_id' => function () {
            return factory(PutawayWarehouseStorageBatch::class)->create()->id;
        },
        'commodity_id' => function () {
            return factory(Commodity::class)->create([
                'user_id' => 80000,
            ])->id;
        },
        'data_type' => 'commodity',
        'deleted_at' => null,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
