<?php

namespace Database\Factories;

use App\Models\HybridPickingWall;
use App\Warehouse;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    HybridPickingWall::class,
    function (Faker $faker) {
        return [
            'name' => $faker->name,
            'warehouse_id' => function () {
                return factory(Warehouse::class)->create()->id;
            },
        ];
    }
);
