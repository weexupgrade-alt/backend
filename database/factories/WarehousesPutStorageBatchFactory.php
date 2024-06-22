<?php

use App\Warehouse;
use App\WarehousesPutStorageBatch;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehousesPutStorageBatch::class, function (Faker $faker) {
    return [
        'id' => $faker->randomNumber(),
        'user_id' => 80000,
        'warehouse_id' => 1,
        'source' => $faker->randomNumber(),
        'source_id' => $faker->randomNumber(),
        'put_at' => Carbon::now(),
        'data_type' => 'commodity',
        'deleted_at' => null,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
