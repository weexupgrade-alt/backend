<?php

use App\Commodity;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Commodity::class, function (Faker $faker) {

    return [
        // 'data_type' => 'commodity',
        'SKU' => $faker->numberBetween(500000, 50000000),
        'barCode' => $faker->numerify('#####'),
        'declareEnglishName' => $faker->name(),
        'declareChineseName' => $faker->name(),
        'description' => $faker->word(),
        'declareValue' => $faker->numberBetween(100, 2000),
        'weight' => $faker->randomElement([
            $faker->numberBetween(1, 10000),
            $faker->numberBetween(1, 10000),
            $faker->numberBetween(1, 10000),
            $faker->numberBetween(1, 10000),
            $faker->numberBetween(10001, 55000),
            $faker->numberBetween(10001, 55000),
            $faker->numberBetween(55001, 999999),
        ]),
        'length' => $faker->randomElement([
            $faker->numberBetween(1, 50),
            $faker->numberBetween(1, 50),
            $faker->numberBetween(1, 50),
            $faker->numberBetween(1, 50),
            $faker->numberBetween(51, 200),
            $faker->numberBetween(51, 200),
            $faker->numberBetween(201, 9999),
        ]),
        'width' => $faker->randomElement([
            $faker->numberBetween(1, 40),
            $faker->numberBetween(1, 40),
            $faker->numberBetween(1, 40),
            $faker->numberBetween(1, 40),
            $faker->numberBetween(41, 150),
            $faker->numberBetween(41, 150),
            $faker->numberBetween(151, 9999),
        ]),
        'height' => $faker->randomElement([
            $faker->numberBetween(1, 25),
            $faker->numberBetween(1, 25),
            $faker->numberBetween(1, 25),
            $faker->numberBetween(1, 25),
            $faker->numberBetween(25, 100),
            $faker->numberBetween(25, 100),
            $faker->numberBetween(101, 9999),
        ]),
        'platformSKU' => $faker->word(),
        'hsCode' => $faker->word(),
        'provenance' => $faker->word(),
        'hasBattery' => $faker->boolean(),
        'state' => "enabled",
        'image' => "",
        'url' => "",
        'category_id' => $faker->randomElement(config('commodity_categories'))['id'],
        'sorting_count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'lower_than' => $faker->randomNumber(),
        'shopify_id' => $faker->word(),
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
