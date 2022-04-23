<?php

use App\Setting;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Setting::class, function (Faker $faker) {
    return [
        'key' => $faker->word(),
        'name' => $faker->name(),
        'value' => $faker->words(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
