<?php

use App\User;
use App\UserEmployee;
use App\UserEmployeeRole;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(UserEmployee::class, function (Faker $faker) {
    return [
        'username' => $faker->userName(),
        'password' => bcrypt($faker->password),
        'name' => $faker->name(),
        'remember_token' => Str::random(10),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),

        /*'role_id' => function () {
            return factory(UserEmployeeRole::class)->create()->id;
        },*/
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
