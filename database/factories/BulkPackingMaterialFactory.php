<?php

use App\BulkPackingMaterial;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkPackingMaterial::class, function (Faker $faker) {
    return [
        'name' => $faker->name(),
        'charge' => $faker->numberBetween(1,100),
        'length' => $faker->numberBetween(1,100),
        'width' => $faker->numberBetween(1,100),
        'height' => $faker->numberBetween(1,100),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
