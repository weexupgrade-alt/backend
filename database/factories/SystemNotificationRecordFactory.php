<?php

use App\Models\SystemNotificationRecord;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(SystemNotificationRecord::class, function (Faker $faker) {
    return [
        'id' => $faker->randomNumber(),
        'uuid' => $faker->uuid(),
        'user_id' => 80000,
    ];
});
