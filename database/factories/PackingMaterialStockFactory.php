<?php

use App\PackingMaterialStock;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factory;

/** @var Factory $factory */
$factory->define(PackingMaterialStock::class, function (Faker $faker) {
    return [
        'quantity' => $faker->numberBetween(0, 1000),
        'created_at' => now(),
        'updated_at' => now(),
    ];
});
