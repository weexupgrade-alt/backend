<?php

use App\BulkCommodityDiscard;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkCommodityDiscard::class, function (Faker $faker) {
    return [
        'state' => 0,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'count' => $faker->randomNumber(),
    ];
});
