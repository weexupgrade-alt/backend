<?php

use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseCommoditiesArea::class, function (Faker $faker) {
    return [
        'storage_area' => $faker->randomElement([Warehouse::AREA_RACK, Warehouse::AREA_STACK]),
        'commodity_id' => $faker->randomNumber(),
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
    ];
});
