<?php

use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factory;

/** @var Factory $factory */

$factory->define(
    SfUser::class,
    function (Faker $faker) {
        return [
            'user_id' => 80000,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code' => 'ZMT',
            'vendor_code' => 'ZMT',
            'vendor_name' => 'ZMT',
            'active' => true,
        ];
    }
);
