<?php

use App\AdminUser;
use App\AdminRole;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(AdminUser::class, function (Faker $faker) {
    static $password;

    $adminRole = new AdminRole([
        'name' => '超级管理'
    ]);
    $adminRole->save();

    return [
        'username' => $faker->name,
        'name' => $faker->name,
        'password' => $password ?: $password = bcrypt('secret'),
        'remember_token' => str_random(10),
        'role_id' => $adminRole->id
    ];
});
