<?php

use App\User;
use App\Warehouse;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(User::class, function (Faker $faker) {
    return [
        'username' => $faker->name,
        'email' => $faker->unique()->safeEmail,
        'password' => bcrypt('1234546'),
        'remember_token' => str_random(10),
        "mobile_country_code" => 86,
        "phone" => "13333333333",
        "mobile" => "13333333333",
        "address" => "13542",
        "default_warehouse" => function () {
            return factory(Warehouse::class)->create()->id;
        }
    ];
});

//->afterCreating(User::class, function (User  $user, $faker){
//    factory(\App\Models\UserPanel\User::class)->create([
//        'id' => $user->id
//    ]);
//});
