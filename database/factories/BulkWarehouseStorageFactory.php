<?php

use App\BulkWarehouseStorage;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkWarehouseStorage::class, function (Faker $faker) {
    return [
        'container_id' => $faker->word(),
        'user_id' => User::query()->first()->id,
        'type' => $faker->randomElement(['box','truck','transport_box','transport_truck']),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'warehouse_id' => $faker->randomNumber(),
        'source' => $faker->randomElement(['from_commodity','return_plan_entry','bulk_warehouse_entry']),
        'numeric_container_id' => $faker->randomNumber(),
    ];
});
