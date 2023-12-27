<?php

namespace Database\Factories;

use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\RobotTote;
use App\Models\RobotToteBin;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotToteBin::class,
    function (Faker $faker) {
        $tote = factory(RobotTote::class)->create();
        return [
            'tote_id' => $tote->id,
            'type_id' => $tote->type_id,
            'warehouse_id' => 1,
            'color' => $faker->word(),
            'inner_length' => $faker->numberBetween(1, 32),
            'inner_width' => $faker->numberBetween(1, 32),
            'inner_height' => $faker->numberBetween(1, 32),
            'label_sn' => $faker->numerify('T######'),
            'occupied' => false,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
