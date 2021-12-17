<?php

use App\Commodity;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Commodity::class, function (Faker $faker) {
    return [
        'SKU' => $faker->numberBetween(500000, 50000000),
        'barCode' => $faker->word(),
        'declareEnglishName' => $faker->name(),
        'declareChineseName' => $faker->name(),
        'description' => $faker->text(),
        'declareValue' => $faker->numberBetween(100, 2000),
        'weight' => $faker->numberBetween(100, 2000),
        'width' => $faker->numberBetween(10, 100),
        'height' => $faker->numberBetween(10, 100),
        'length' => $faker->numberBetween(10, 100),
        'platformSKU' => $faker->word(),
        'hsCode' => $faker->word(),
        'provenance' => $faker->word(),
        'hasBattery' => $faker->boolean(),
        'state' => "enabled",
        'image' => "",
        'url' => $faker->url(),
        'category_id' => $faker->randomNumber(),
        'sorting_count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'lower_than' => $faker->randomNumber(),
        'warehouse_id' => $faker->randomNumber(),
        'shopify_id' => $faker->word(),
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
