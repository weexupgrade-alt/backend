<?php

use App\Models\WarehouseStorageRobotTask;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageRobotTask::class, function (Faker $faker) {
    return [
        'status' => $faker->word,
        'source_type' => $faker->word,
        'source_id' => $faker->numberBetween(1, 10),
        'commodity_id' => $faker->numberBetween(1, 100),
        'warehouse_id' => 1,
        'count' => 100,
        'user_id' => $faker->numberBetween(80000, 80010),
    ];
});
