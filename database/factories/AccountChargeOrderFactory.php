<?php

use App\AccountChargeOrder;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(AccountChargeOrder::class, function (Faker $faker) {
    return [
        'payment' => $faker->word(),
        'sub_payment_name' => $faker->randomElement(['bank', 'wechat']),
        'pay_state' => $faker->randomElement(['unpaid', 'paid']),
        'paid_at' => Carbon::now(),
        'amount' => $faker->numberBetween(1, 100),
        'req_payment_amount' => $faker->numberBetween(1, 100),
        'currency' => $faker->word(),
        'exchange_rate' => $faker->word(),
        'payment_id' => $faker->word(),
        'charge_order_id' => $faker->word(),
        'meta' => $faker->words(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'charge_at' => Carbon::now(),
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
