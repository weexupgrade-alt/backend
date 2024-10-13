<?php

namespace Database\Factories;

use App\BulkWarehouseEntryBox;
use App\Models\WarehouseEntriesStockTakeBox;
use App\WarehouseEntryBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseEntriesStockTakeBox::class, function (Faker $faker) {
    return [
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'stocktake_id' => $this->faker->randomNumber(),
        'user_id' => $this->faker->randomNumber(),
        'box_id' => factory(WarehouseEntryBox::class)->create(),
    ];
});
