<?php

namespace Database\Factories;

use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\RobotTote;
use App\Models\RobotToteType;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotTote::class,
    function (Faker $faker) {
        return [
            'tote_sn' => $faker->unique()->numerify('X######'),
            'type_id' => function () {
                return factory(RobotToteType::class)->create()->id;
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
