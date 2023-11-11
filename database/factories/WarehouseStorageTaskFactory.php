<?php

use App\Models\WarehouseStorageTask;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageTask::class, function (Faker $faker) {
    return [
        'status' => WarehouseStorageTask::STATUS_DRAFT,
        'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
        'source_id' => 1,
        'commodity_id' => 1,
        'warehouse_id' => 1,
        'count' => 1,
        'user_id' => 80000,
    ];
});
