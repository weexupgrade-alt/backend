<?php

use App\Commodity;
use App\Models\WarehouseStorageTask;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageTask::class, function (Faker $faker) {
    return [
        'status' => $faker->word,
        'source_type' => $faker->word,
        'source_id' => $faker->numberBetween(1, 10),
        'commodity_id' => factory(Commodity::class),
        'warehouse_id' => 1,
        'count' => 100,
        'user_id' => $faker->numberBetween(80000, 80010),
    ];
});
