<?php

use App\BulkWarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkWarehouseStorage::class, function (Faker $faker) {
    return [
        'container_id' => $faker->word(),
        'user_id' => $faker->randomNumber(),
        'type' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'warehouse_id' => $faker->randomNumber(),
        'source' => $faker->word(),
        'numeric_container_id' => $faker->randomNumber(),
    ];
});
