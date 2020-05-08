<?php

/*
|--------------------------------------------------------------------------
| Model Factories
|--------------------------------------------------------------------------
|
| Here you may define all of your model factories. Model factories give
| you a convenient way to create models for testing and seeding your
| database. Just tell the factory how a default model should look.
|
*/

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(App\User::class, function (Faker\Generator $faker) {
    static $password;

    return [
        'username' => $faker->name,
        'email' => $faker->unique()->safeEmail,
        'password' => $password ?: $password = bcrypt('secret'),
        'remember_token' => str_random(10),
    ];
});

$factory->define(App\AdminUser::class, function(Faker\Generator $faker) {
    static $password;

    $adminRole = new \App\AdminRole([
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

$factory->define(App\Commodity::class, function(Faker\Generator $faker) {
    return [
        'SKU' => $faker->text,
        'declareEnglishName' => $faker->name,
        'declareChineseName' => $faker->name,
        'description' => $faker->text,
        'declareValue' => 599,
        'weight' => 500,
        'height' => 10,
        'length' => 10,
        'width' => 10,
        'category_id' => array_rand(config('commodity_categories'), 1)['id'],
        'user_id' =>  function () {
            return factory(App\User::class)->create()->id;
        }
    ];
});

$factory->define(App\BulkCommodity::class, function (Faker\Generator $faker) {
    return [
        'barCode' => $faker->randomNumber(),
        'SKU' => $faker->randomNumber(),
        'declareEnglishName' => $faker->name,
        'declareChineseName' => $faker->name,
        'description' => $faker->text,
        'declareValue' => 599,
        'weight' => 500,
        'height' => 10,
        'length' => 10,
        'width' => 10,
        'category_id' => array_rand(config('commodity_categories'), 1)['id'],
        'user_id' =>  function () {
            return factory(App\User::class)->create()->id;
        }
    ];
});

$factory->define(App\OrderAddress::class, function (Faker\Generator $faker) {
    return [
        'contact_name' => $faker->name,
        'street1' => '1119 Calhoun St',
        'city' => 'Little Rock',
        'postal_code' => '72202',
        'state' => 'AR',
        'orderable_id' => function() {
            return factory(App\OutboundOrder::class)->create()->id;
        },
        'orderable_type' => function() {
            return App\OutboundOrder::class;
        }
    ];
});

$factory->define(App\OutboundOrder::class, function (Faker\Generator $faker) {
    return [
        'shipping_channel_key' => 'USPS_PM',
        'ref_no' => '123456',
        'user_id' =>  function () {
            return factory(App\User::class)->create()->id;
        }
    ];
});