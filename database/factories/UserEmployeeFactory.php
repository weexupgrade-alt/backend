<?php

use App\User;
use App\UserEmployee;
use App\UserEmployeeRole;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(UserEmployee::class, function (Faker $faker) {

    $allPermissions = config('employee_permissions');
    $resultPermission = []; // 给子账号全部权限
    foreach ($allPermissions as $permissionGroup) {
        $resultPermission[$permissionGroup['key']] = collect($permissionGroup['children'])->map(function ($permission) {
            return implode(",", $permission['values']);
        })->toArray();
    }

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
        'default_warehouse' => 1,
        'status' => true,
        // 读取所有的权限
        'permissions' => $resultPermission,
    ];
});
