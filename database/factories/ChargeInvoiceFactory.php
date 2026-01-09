<?php

use App\ChargeInvoice;
use App\ChargeOrder;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ChargeInvoice::class, function (Faker $faker) {
    return [
        'charge_order_id' => function () {
            return factory(ChargeOrder::class)->create()->id;
        },
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'invoice_type' => $faker->randomElement([ChargeInvoice::INVOICE_TYPE_VAT, ChargeInvoice::INVOICE_TYPE_INVOICE]),
        'company_name' => $faker->company,
        'tax_number' => $faker->numerify('###############'),
        'registration_number' => $faker->optional()->bothify('??########'),
        'company_address' => $faker->optional()->address,
        'email' => $faker->optional()->safeEmail,
        'invoice_status' => ChargeInvoice::STATUS_PENDING,
        'invoice_file' => $faker->optional()->word . '.pdf',
        'reviewer_id' => $faker->optional()->randomNumber(),
        'review_time' => $faker->optional()->dateTimeBetween('-1 month', 'now'),
        'review_comment' => $faker->optional()->sentence,
        'review_image' => $faker->optional()->imageUrl(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
