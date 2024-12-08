<?php

use App\AdminRole;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(AdminRole::class, function (Faker $faker) {
    return [
        'name' => '超级管理',
    ];
});
