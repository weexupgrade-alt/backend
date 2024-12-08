<?php

use App\AdminUser;
use Faker\Generator as Faker;
use Lauthz\Models\Rule;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Rule::class, function (Faker $faker) {
    return [
        'ptype' => 'p',
    ];
});
