<?php

use App\Commodity;
use App\Models\WarehouseStorageTransferLogs;
use App\OutboundOrder;
use App\Warehouse;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageTransferLogs::class, function (Faker $faker) {
    return [
        'from_warehouses_storages_id' => $faker->numberBetween(1, 10),
        'to_warehouses_storages_id' => $faker->numberBetween(1, 10),
        'from_container_id' => $faker->numberBetween(1, 10),
        'to_container_id' => $faker->numberBetween(1, 10),
        'from_storage_area' => Warehouse::AREA_STACK,
        'to_storage_area' => Warehouse::AREA_RACK,
        'warehouse_id' => 1,
        'commodity_id' => factory(Commodity::class),
        'count' => $faker->numberBetween(1, 10),
        'batch_id' => $faker->numberBetween(1, 10),
        'user_id' => $faker->numberBetween(1, 10),
        'source' => $faker->word,
        'source_id' => $faker->numberBetween(1, 10),
    ];
});
