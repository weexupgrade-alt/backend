<?php

namespace Database\Factories;

use App\Models\InboundOrderStocktakeBox;
use App\InboundOrderBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(InboundOrderStocktakeBox::class, function (Faker $faker) {
    return [
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'stocktake_id' => $this->faker->randomNumber(),
        'user_id' => $this->faker->randomNumber(),
        'box_id' => factory(InboundOrderBox::class)->create(),
    ];
});
