<?php

use App\Models\WarehousesStorageCommoditiesBacklog;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehousesStorageCommoditiesBacklog::class, function (Faker $faker) {
    return [
        'source_id' => $faker->randomNumber(),
        'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
        'commodity_id' => $faker->randomNumber(),
        'warehouse_id' => 1,
        'count' => 1,
        'container_id' => $faker->randomNumber(),
        'batch_id' => $faker->randomNumber(),
        'warehouses_storages_id' => $faker->randomNumber(),
        'is_location_last_storage' => false,
        'put_on_at' => now(),
        'serial_number' => $faker->randomNumber(),
    ];
});
