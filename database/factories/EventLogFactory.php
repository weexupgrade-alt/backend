<?php

use App\EventLog;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(EventLog::class, function (Faker $faker) {
    return [
        'actorable_type' => $faker->word(),
        'actorable_id' => $faker->randomNumber(),
        'targetable_type' => $faker->word(),
        'targetable_id' => $faker->randomNumber(),
        'event' => $faker->word(),
        'meta' => $faker->words(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
