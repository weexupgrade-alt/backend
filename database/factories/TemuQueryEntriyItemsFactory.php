<?php

use App\Commodity;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryEntryItems;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryEntryItems::class, function (Faker $faker) {
    $temuEntry = factory(TemuQueryEntries::class)->create();
    $commodity = factory(Commodity::class)->create();
    return [
        'query_entry_id' => $temuEntry->id,
        'stock_apply_sn' => $temuEntry->stock_apply_sn,
        'cw_sku_code' => $commodity->SKU,
        'commodity_id' => $commodity->id,
        'qty' => $faker->numberBetween(1, 100),
        'user_id' => $temuEntry->user_id,
    ];
});
