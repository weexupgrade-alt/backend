<?php

use App\Models\AppCodeLogin;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(AppCodeLogin::class, function (Faker $faker) {
    return [
        'code' => $faker->word(),
        'admin_id' => 1,
        'expired_at' => Carbon::now()->add('minutes', 5),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
