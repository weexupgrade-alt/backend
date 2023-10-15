<?php

namespace Database\Factories;

use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\RobotToteTypes;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotToteTypes::class,
    function (Faker $faker) {
        return [
            'name' => $faker->word(),
            'outer_length' => $faker->numberBetween(32, 100),
            'outer_width' => $faker->numberBetween(32, 100),
            'outer_height' => $faker->numberBetween(32, 100),
            'bin_count' => $faker->numberBetween(1, 32),
            'inner_length' => $faker->numberBetween(1, 32),
            'inner_width' => $faker->numberBetween(1, 32),
            'inner_height' => $faker->numberBetween(1, 32),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
