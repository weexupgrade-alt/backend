<?php

use App\DeprecatedUserStatement;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(DeprecatedUserStatement::class, function (Faker $faker) {
    return [
        'beforeAmount' => $faker->numberBetween(1,100),
        'afterAmount' => $faker->numberBetween(1,100),
        'user_id' => $faker->numberBetween(1,100)
    ];
});
