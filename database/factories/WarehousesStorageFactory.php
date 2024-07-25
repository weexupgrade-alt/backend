<?php

use App\Warehouse;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehousesStorage::class, function (Faker $faker) {
    return [
        'data_type' => 'commodity',
        'container_id' => $faker->numerify('#####'),
        'release_at' => Carbon::now(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'commodity_id' => $faker->randomNumber(),
        'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
        'allow_type' => 'all',
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'maxcount' => 100,
        'is_transport' => false,
    ];
});
