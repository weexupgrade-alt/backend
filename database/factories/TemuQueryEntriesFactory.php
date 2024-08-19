<?php

use App\Models\Temu\TemuQueryEntries;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryEntries::class, function (Faker $faker) {
    $warehouse = factory(Warehouse::class)->create();
    return [
        'stock_apply_sn' => $faker->numerify('sn#####'),
        'cw_provider_code' => $faker->word(),
        'cw_provider_name' => $faker->word(),
        'platform' => 'Temu',
        'cw_warehouse_code' => $warehouse->code,
        'cw_warehouse_name' => $warehouse->code,
        'expect_finish_ts' => Carbon::now()->timestamp,
        'require_pick_up_service' => false,
        'pick_up_address' => '',
        'warehouse_id' => $warehouse->id,
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
