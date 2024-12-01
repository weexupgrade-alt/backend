<?php

use App\Models\ExternalShortLink;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ExternalShortLink::class, function (Faker $faker) {
    return [
        'code' => $faker->word(),
        'redirect_to' => $faker->imageUrl(),
        'linkable_id' => $faker->randomNumber(),
        'linkable_type' => $faker->word(),
        'valid' => true,
        'valid_before' => Carbon::now(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
