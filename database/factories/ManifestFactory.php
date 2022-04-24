<?php

use App\Manifest;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Manifest::class, function (Faker $faker) {
    return [
        'domestic_url' => $faker->url(),
        'international_url' => $faker->url(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'osm_url' => $faker->url(),
    ];
});
