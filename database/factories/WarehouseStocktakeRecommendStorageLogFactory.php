<?php

use App\Commodity;
use App\User;
use App\WarehouseStocktakeRecommendStorageLog;
use App\WarehouseStorage;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStocktakeRecommendStorageLog::class, function (Faker $faker) {
    return [
        'source_type' => 'commodity_transfer',
        'source_id' => '1',
        'warehouse_id' => '1',
        'commodity_id' => factory(Commodity::class),
        'container_id' => factory(WarehouseStorage::class),
        'storage_area' => 'stack',
        'user_id' => factory(User::class),
    ];
});
