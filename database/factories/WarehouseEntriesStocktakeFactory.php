<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */

use App\User;
use App\InboundOrderStocktake;
use Faker\Generator as Faker;

$factory->define(InboundOrderStocktake::class, function (Faker $faker) {
    return [
        'status' => $faker->randomElement([
            InboundOrderStocktake::STATUS_WAIT_PUT,
            InboundOrderStocktake::STATUS_WAIT_PRINT,
            InboundOrderStocktake::STATUS_PRINTED,
            InboundOrderStocktake::STATUS_FINISHED,
        ]),
        'is_robot_job' => false,
        'source_id' => $faker->randomNumber(),
        'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
