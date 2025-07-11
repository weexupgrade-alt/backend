<?php

use App\Models\WarehouseStoragePutawayHoldLog;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStoragePutawayHoldLog::class, function (Faker $faker) {
    $container = factory(WarehouseStorage::class)->create([
        'storage_area' => Warehouse::AREA_RACK
    ]);
    return [
        'source_type' => StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
        'container_id' => $container->container_id,
        'storage_area' => $container->storage_area,
        'commodity_id' => 1,
        'admin_id' => 1,
        'count' => $faker->numberBetween(1, 10),
        'held_at' => Carbon::now(),
        'warehouse_id' => 1,
    ];
});
