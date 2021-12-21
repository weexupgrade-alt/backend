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
        'weight' => 100,
        'width' => 100,
        'height' => 100,
        'length' => 100,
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
