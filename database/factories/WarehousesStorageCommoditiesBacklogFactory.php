<?php

use App\Models\WarehousesStorageCommoditiesBacklog;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehousesStorageCommoditiesBacklog::class, function (Faker $faker) {
    return [
        'status' => 'draft',
        'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
        'source_id' => 1,
        'container_id' => 1,
        'commodity_id' => 1,
        'warehouse_id' => 1,
        'batch_id' => 1,
        'count' => 1,
        'is_location_last_storage' => true,
        'put_on_at' => '2022-02-02 02:02:02',
        'serial_number' => 1,
        'warehouses_storages_id' => 1,
        'storage_area' => 'rack',
    ];
});
