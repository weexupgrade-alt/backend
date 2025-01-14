<?php

namespace Database\Factories;

use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\SequenceRecord;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    SequenceRecord::class,
    function (Faker $faker) {
        return [
            'key' => $faker->words(10),
            'expire_days' => $faker->randomNumber(),
            'sequence_value' => $faker->randomNumber(),
            'persistent' => $faker->boolean(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
