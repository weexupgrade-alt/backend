<?php

use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehousesStorage::class, function (Faker $faker) {
    return [
        'data_type' => 'commodity',
        'container_id' => $faker->randomNumber(),
        'release_at' => Carbon::now(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'commodity_id' => $faker->randomNumber(),
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'maxcount' => 100,
    ];
});
