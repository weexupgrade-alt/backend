<?php

namespace Database\Factories;

use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\RobotTotes;
use App\Models\RobotToteTypes;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotTotes::class,
    function (Faker $faker) {
        return [
            'tote_sn' => $faker->word(),
            'type_id' => function () {
                return factory(RobotToteTypes::class)->create()->id;
            },
            'warehouse_id' => 1,
            'active' => true,
            'occupied' => false,
            'description' => $faker->sentence(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
