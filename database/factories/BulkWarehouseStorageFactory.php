<?php

use App\User;
use App\Warehouse;
use App\BulkWarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkWarehouseStorage::class, function (Faker $faker) {

    // 查询大宗最大储位编号
    $lastBulkContainer = BulkWarehouseStorage::query()
        ->orderByDesc(DB::raw('container_id::integer'))
        ->first();
    $lastBulkContainerId = isset($lastBulkContainer->container_id) ? (int)$lastBulkContainer->container_id + 1 : 100000;
    $lastBulkContainerId = explode('(', (string)$lastBulkContainerId)['0'];

    return [
        'container_id' => $lastBulkContainerId,
        'letter_container_id' => $faker->word(),
        'data_type' => 'bulk_commodity',
        'type' => $faker->randomElement(['box','truck','transport_box','transport_truck']),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'source' => $faker->randomElement(['from_commodity','return_plan_entry','bulk_warehouse_entry']),
        'numeric_container_id' => $faker->randomNumber(),
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'commodity_id' => $faker->randomNumber(),
        'storage_area' => Warehouse::AREA_RACK,
        'is_transport' => $faker->boolean(),
        'maxcount' => 1000,
    ];
});
