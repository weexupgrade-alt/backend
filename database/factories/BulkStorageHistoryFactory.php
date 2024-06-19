<?php

use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkStorageHistory::class, function (Faker $faker) {
    return [
        'type' => $faker->randomElement(['box','truck','transport_box','transport_truck']),
        'held_at' => Carbon::now(),
        'released_at' => Carbon::now(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'source' => $faker->randomElement(['from_commodity','return_plan_entry','bulk_warehouse_entry']),
        'last_paid_at' => Carbon::now(),
        'next_paid_at' => Carbon::now(),
        'last_executed_at' => Carbon::now(),
        'container_id' => function () {
            return factory(BulkWarehouseStorage::class)->create()->id;
        },
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'data_type' => 'bulk_commodity',
    ];
});
