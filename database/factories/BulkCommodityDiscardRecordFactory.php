<?php

use App\BulkCommodityDiscardRecord;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkCommodityDiscardRecord::class, function (Faker $faker) {
    return [
        'entry_id' => $faker->word(),
        'user_id' => $faker->randomNumber(),
        'barCode' => $faker->word(),
        'container' => $faker->word(),
        'tracking' => $faker->word(),
        'number' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'warehouse_id' => 1,
    ];
});
