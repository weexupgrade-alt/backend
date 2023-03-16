<?php

namespace Database\Factories;

use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\TruckInboundOrder;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    TruckInboundOrder::class,
    function (Faker $faker) {
        return [
            'inbound_sn' => $faker->numerify('TI8###########'),
            'state' => $faker->randomElement(['draft','submitted','processing','finished','uncharged']),
            'inbound_type' => $faker->randomElement(['express','partly','full']),
            'container_number' => $faker->regexify('[A-Z]{4}\d{7}'),
            'warehouse_id' => function () {
                return factory(Warehouse::class)->create([
                    'has_truck_service' => true,
                ])->id;
            },
            'user_id' => function () {
                return factory(User::class)->create([
                    'confirmed_clause' => true,
                    'can_use_truck_service' => true,
                ])->id;
            },
            'truck_unloading' => $faker->randomFloat(2, 1000, 2000),
            'plan_shipping_time' => $faker->dateTimeBetween('-10 days', '-7 days'),
            'actual_shipping_time' => $faker->dateTimeBetween('-6 days', '-1 day'),
            'finish_time' => $faker->dateTimeBetween('+1 month', '+2 months'),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
