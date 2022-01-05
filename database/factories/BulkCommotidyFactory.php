<?php

use App\BulkCommodity;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkCommodity::class, function (Faker $faker) {
    return [
        'SKU' => $faker->word(),
        'barCode' => $faker->word(),
        'declareEnglishName' => $faker->name(),
        'declareChineseName' => $faker->name(),
        'description' => $faker->text(),
        'declareValue' => 1000,
        'weight' => $faker->numberBetween(1, 100000),
        'length' => $faker->numberBetween(1, 300),
        'width' => $faker->numberBetween(1, 240),
        'height' => $faker->numberBetween(1, 200),
        'platformSKU' => $faker->word(),
        'hsCode' => $faker->word(),
        'provenance' => $faker->word(),
        'hasBattery' => $faker->boolean(),
        'state' => "enabled",
        'image' => "",
        'url' => "",
        'category_id' => $faker->randomNumber(),
        'sorting_count' => $faker->randomNumber(),
        'storage_count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'lower_than' => $faker->randomNumber(),
        'return_scan' => $faker->randomNumber(),
        'warehouse_id' => 1,
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
