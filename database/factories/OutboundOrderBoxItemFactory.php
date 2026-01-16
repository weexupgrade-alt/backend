<?php

use App\OutboundOrderBox;
use App\OutboundOrderBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderBoxItem::class, function (Faker $faker) {
    return [
        'commodity_id' => $faker->randomNumber(),
        'box_id' => factory(OutboundOrderBox::class),
        'count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
