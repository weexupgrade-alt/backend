<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */

use App\User;
use App\WarehouseEntriesStocktake;
use Faker\Generator as Faker;

$factory->define(WarehouseEntriesStocktake::class, function (Faker $faker) {
    return [
        'status' => $faker->randomElement([
            WarehouseEntriesStocktake::STATUS_WAIT_PUT,
            WarehouseEntriesStocktake::STATUS_WAIT_PRINT,
            WarehouseEntriesStocktake::STATUS_PRINTED,
            WarehouseEntriesStocktake::STATUS_FINISHED,
        ]),
        'is_robot_job' => false,
        'source_id' => $faker->randomNumber(),
        'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
