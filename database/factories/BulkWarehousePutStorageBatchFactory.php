<?php

use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(\App\BulkWarehousesPutStorageBatch::class, function (Faker $faker) {
    return [
        'id' => $faker->randomNumber(),
        'user_id' => $faker->randomNumber(),
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'source' => $faker->randomNumber(),
        'source_id' => $faker->randomNumber(),
        'put_at' => Carbon::now(),
        'data_type' => 'bulk_commodity',
        'deleted_at' => null,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
