<?php

use App\Warehouse;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehousesStorage::class, function (Faker $faker) {
    return [
        'data_type' => 'commodity',
        'type' => $faker->randomElement(['box','truck','transport_box','transport_truck']),
        'source' => $faker->randomElement(['from_commodity','return_plan_entry','bulk_warehouse_entry']),
        'container_id' => $faker->randomNumber(6),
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
