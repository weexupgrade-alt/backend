<?php

use App\InboundOrder;
use App\InboundOrderBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(InboundOrderBox::class, function (Faker $faker) {
    return [
        'boxId' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'state' => $faker->word(),
        'tracking_no' => $faker->word(),
        'tracking_at' => now(),
        'entry_id' => function () {
            return factory(InboundOrder::class)->create()->id;
        },
    ];
});
