<?php

use App\Models\SfExpress\SfUser;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factory;

/** @var Factory $factory */

$factory->define(
    SfUser::class,
    function (Faker $faker) {
        return [
            'user_id'        => 80000,
            'company_code'   => 'ZMT',
            'warehouse_code' => ["ZIPTO_CA1", "ZIPTO_IL1"]
        ];
    }
);
