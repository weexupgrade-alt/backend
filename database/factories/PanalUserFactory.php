<?php

use App\Models\UserPanel\User;
use Carbon\Carbon;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(User::class, function (Faker $faker) {
    return [
        "id" => 88888,
        "username" => $faker->name,
        "email" => $faker->unique()->safeEmail,
        "password" => null,
        "late_fee_rate" => "0.10",
        "latest_billed_at" => Carbon::now(),
        "latest_period_start" => Carbon::now(),
        "latest_period_end" => Carbon::now(),
        "bill_term" => 0,
        "bill_term_type" => "cycled",
        "dead_term" => 0,
        "credit" => "888",
        "balance" => "888",
        "status" => "active",
        "currency" => "dollar",
        "meta" => null,
        "scope" => "profile",
    ];
});
