<?php

use App\MwsAccount;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(MwsAccount::class, function (Faker $faker) {
    return [
        'user_id' => $faker->randomNumber(),
        'aws_access_key_id' => $faker->word(),
        'aws_secret_access_key' => $faker->word(),
        'merchant_id' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'status' => $faker->randomNumber(),
        'account_name' => $faker->name(),
    ];
});
