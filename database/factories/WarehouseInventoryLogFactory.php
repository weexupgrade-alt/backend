<?php

use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseInventoryLog::class, function (Faker $faker) {
    $warehouse_id = Warehouse::query()->first()->id;
    return [
        'warehouse_id' => $warehouse_id,
        'change_method' => $faker->word(),
        'event' => $faker->randomElement(['commodity-storage-change','bulk-scattered-change']),
        'data_type' => 'commodity',
        'add_quantity' => 1,
        'deduce_quantity' => 2,
        'before_quantity' => 3,
        'after_quantity' => 4,
        'commodity_id' => 5,
        'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
        'container_id' => factory(\App\WarehousesStorage::class)->create([
            'warehouse_id' => $warehouse_id,
        ])->id,
        'user_id' => function () {
            return User::query()->first()->id;
        },
        'request_id' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
