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
        'weight' => $faker->randomElement([
            $faker->numberBetween(1,450),
            $faker->numberBetween(451,6750),
            $faker->numberBetween(6751,31500),
            $faker->numberBetween(31501,40000),
            $faker->numberBetween(40001,100000),
        ]),
        'length' => $faker->randomElement([
            $faker->numberBetween(1,25),
            $faker->numberBetween(26,50),
            $faker->numberBetween(51,120),
            $faker->numberBetween(121,240),
            $faker->numberBetween(241,300),
        ]),
        'width' => $faker->randomElement([
            $faker->numberBetween(1,20),
            $faker->numberBetween(21,40),
            $faker->numberBetween(41,100),
            $faker->numberBetween(101,160),
            $faker->numberBetween(160,240),
        ]),
        'height' => $faker->randomElement([
            $faker->numberBetween(1,2.5),
            $faker->numberBetween(2.6,25),
            $faker->numberBetween(26,80),
            $faker->numberBetween(81,100),
            $faker->numberBetween(101,200),
        ]),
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
