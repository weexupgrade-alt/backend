<?php

use App\ChargeOrder;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ChargeOrder::class, function (Faker $faker) {
    return [
        'payment' => $faker->word(),
        'sub_payment_name' => $faker->randomElement(['bank', 'wechat']),
        'pay_state' => $faker->randomElement(['unpaid', 'paid']),
        'paid_at' => Carbon::now(),
        'amount' => $faker->numberBetween(1, 100),
        'req_payment_amount' => $faker->numberBetween(1, 100),
        'currency' => $faker->word(),
        'payment_id' => $faker->word(),
        'charge_order_id' => $faker->unique()->word,
        'meta' => $faker->words(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'charge_at' => Carbon::now(),
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'creator_id' => function (array $attributes) {
            return $attributes['user_id'] ?? factory(User::class)->create()->id;
        },
        'creator_type' => User::class,
        'charge_type' => ChargeOrder::CHARGE_TYPE_ONLINE,
        'actual_deposit_amount' => $faker->numberBetween(1, 100),
    ];
});
