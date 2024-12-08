<?php

use App\AdminRolePermission;
use App\AdminRole;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(AdminRolePermission::class, function (Faker $faker) {
    $adminRole = new AdminRole([
        'name' => '超级管理'
    ]);
    $adminRole->save();

    return [
        'role_id' => $adminRole->id,
        'warehouse_id' => 1,
        'group' => $faker->randomElement(['accounts', 'users']),
        'permission' => $faker->word(),
        'admin_attributes' => $faker->word(),
        'effect' => 'allow',
        'ismenu' => $faker->boolean,
        '_lft' => $faker->numberBetween(1, 65),
        '_rgt' => $faker->numberBetween(1, 65),
    ];
});
