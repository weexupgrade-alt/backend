<?php

use App\User;
use App\Warehouse;
use App\BulkWarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkWarehouseStorage::class, function (Faker $faker) {
    return [
        'container_id' => $faker->unique()->randomNumber(),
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
    ];
});
