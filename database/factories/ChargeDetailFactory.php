<?php

use App\BulkOutboundOrder;
use App\ChargeDetail;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseEntry;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ChargeDetail::class, function (Faker $faker) {
    $amount = $faker->randomFloat(2, 0.01, 100.00);
    return [
        'id' => $faker->numberBetween(20000, 99999),
        'name' => $faker->name(),
        'plan_amount' => $amount,
        'amount' => $amount,
        'plan_paid_at' => Carbon::now(),
        'paid_at' => Carbon::now(),
        'meta' => [],
        'user_id' => $faker->numberBetween(80000, 99999),
        'chargeable_type' => $faker->randomElement([WarehouseEntry::class, OutboundOrder::class, BulkOutboundOrder::class]),
        'chargeable_id' => $faker->numberBetween(20000, 99999),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'charge_schedules_id' => $faker->numberBetween(20000, 99999),
        'currency' => 'USD',
    ];
})->afterCreating(ChargeDetail::class, function (ChargeDetail $chargeDetail, $faker) {
});
