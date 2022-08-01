<?php

use App\UserEmployeeRole;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(UserEmployeeRole::class, function (Faker $faker) {
    return [
        'name' => $faker->name(),
        'user_id' => $faker->randomNumber(),
        'permissions' => $faker->words(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
