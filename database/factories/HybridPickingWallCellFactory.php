<?php

namespace Database\Factories;

use App\Models\HybridPickingWall;
use App\Models\HybridPickingWallCell;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    HybridPickingWallCell::class,
    function (Faker $faker) {
        return [
            'name' => $faker->name,
            'wall_id' => function () {
                return factory(HybridPickingWall::class)->create()->id;
            },
            'warehouse_id' => function (array $cell) {
                return HybridPickingWall::find($cell['wall_id'])->warehouse_id;
            }
        ];
    }
);
