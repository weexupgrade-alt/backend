<?php

use App\BankAccount;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BankAccount::class, function (Faker $faker) {
    $channelNames = [
        BankAccount::CHANNEL_PUFA,
        BankAccount::CHANNEL_NONGSHANG,
        BankAccount::CHANNEL_BOC,
        BankAccount::CHANNEL_CIB,
        BankAccount::CHANNEL_PUFA_USD,
        BankAccount::CHANNEL_PAYONEER,
        BankAccount::CHANNEL_OCBC,
        BankAccount::CHANNEL_JPMORGAN,
    ];

    $currencies = ['CNY', 'USD', 'CAD'];
    $supportedCurrencies = $faker->randomElements($currencies, $faker->numberBetween(1, 3));

    $accountInfo = [
        'bank_name' => $faker->company,
        'account_name' => $faker->name,
        'account_number' => $faker->numerify('####################'),
        'swift_code' => $faker->optional()->bothify('????##??###'),
        'routing_number' => $faker->optional()->numerify('#########'),
    ];

    return [
        'channel_name' => $faker->randomElement($channelNames),
        'account_info' => json_encode($accountInfo, JSON_UNESCAPED_UNICODE),
        'supported_currencies' => $supportedCurrencies,
        'is_active' => $faker->boolean(80),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
