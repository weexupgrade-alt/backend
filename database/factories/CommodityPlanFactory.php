<?php

use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(CommodityPlan::class, function () {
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
    ];
});
