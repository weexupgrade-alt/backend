<?php

use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(CommodityPlan::class, function (Faker $faker) {
    return [
        'plan_type' => 'merge',
        'user_id' => function () {
            return User::query()->first()->id;
        },
        'from_commodity_id' => factory(Commodity::class)->create([
            'user_id' => User::query()->first()->id
        ])->id,
        'to_commodity_id' => factory(UniqueCommodity::class)->create([
            'user_id' => User::query()->first()->id
        ])->id,
        'state' => 'draft',
        'from_SKU' => 'SKU' . $faker->word(),
        'from_barCode' => 'barCode' . $faker->word(),
    ];
});
