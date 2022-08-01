<?php

use App\Address;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Address::class, function (Faker $faker) {
    return [
        'country' => $faker->country(),
        'contact_name' => $faker->name(),
        'phone' => $faker->phoneNumber(),
        'fax' => $faker->word(),
        'email' => $faker->unique()->safeEmail(),
        'company_name' => $faker->name(),
        'street1' => $faker->streetName(),
        'street2' => $faker->streetName(),
        'street3' => $faker->streetName(),
        'city' => $faker->city(),
        'state' => $faker->word(),
        'postal_code' => $faker->postcode(),
        'outbound_order_id' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
