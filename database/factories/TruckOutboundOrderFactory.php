<?php

namespace Database\Factories;

use App\User;
use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;

$factory->define(
    TruckOutboundOrder::class,
    function (Faker $faker) {
        $inbound = factory(TruckInboundOrder::class)->create();
        return [
            'inbound_id' => $inbound->id,
            'warehouse_id' => $inbound->warehouse_id,
            'container_number' => $inbound->container_number,
            'user_id' => $inbound->user_id,
            'outbound_sn' => $faker->numerify('TO8###########'),
            'outbound_type' => $faker->randomElement(['express','truck','hold','other']),
            'outbound_dest' => $faker->randomElement(['zipto','amazon','private']),
            'tracking_number' => $faker->regexify('[A-Z\d]{10}'),
            'shipping_mark' => $faker->regexify('[A-Z\d]{10}'),
            'shipment_id' => $faker->numerify("FBA#########"),
            'warehouse_code' => $faker->regexify('[A-Z\d]{4}'),
            'amazon_ref' => $faker->regexify('[A-Z\d]{8}'),
            'zipto_ref' => $faker->numerify('BA###############'),
            'count' => $faker->numberBetween(1000, 10000),
            'actual_count' => $faker->numberBetween(1, 1000),
            'volume' => $faker->randomFloat(2, 1, 10000),
            'actual_weight' => $faker->randomFloat(2, 1, 10000),
            'shipping_fee' => $faker->randomFloat(2, 1, 10000),
            'custom_fee' => $faker->randomFloat(2, 1, 10000),
            'pallet_count' => $faker->numberBetween(1, 10000),
            'pallet_size' => $faker->numerify('###,###,###'),
            'plan_fba_time' => $faker->dateTimeBetween('today', '+1 day'),
            'actual_fba_time' => $faker->dateTimeBetween('+1 day', '+2 days'),
            'pallet_time' => $faker->dateTimeBetween('+2 days', '+3 days'),
            'ready_time' => $faker->dateTimeBetween('+3 days', '+4 days'),
            'shipping_time' => $faker->dateTimeBetween('+4 days', '+5 days'),
            'pickup_time' => $faker->dateTimeBetween('+5 days', '+6 days'),
            'cargo_receipt' => [$faker->word()],
            'proof_of_delivery' => [$faker->word()],
            'paused_time' => $faker->dateTimeBetween('-2 days', '+1 days'),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
