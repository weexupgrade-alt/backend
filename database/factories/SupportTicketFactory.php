<?php

use App\SupportTicket;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(SupportTicket::class, function (Faker $faker) {
    return [
        'id' => $faker->randomNumber(),
        'sender_id' => $faker->word(),
        'receiver_id' => $faker->word(),
        'title' => $faker->word(),
        'content' => $faker->word(),
        'images' => $faker->word(),
        'user_id' => $faker->randomNumber(),
        'ticket_id' => SupportTicket::calcTicketId($faker->randomNumber()),
        'catgory' => $faker->word(),
        'subcatgory' => $faker->word(),
        'order_number' => $faker->word(),
        'serial_number' => $faker->word(),
    ];
});
