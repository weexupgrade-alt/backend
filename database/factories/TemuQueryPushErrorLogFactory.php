<?php

use App\Models\Temu\TemuQueryPushErrorLog;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factory;

/** @var Factory $factory */
$factory->define(TemuQueryPushErrorLog::class, function (Faker $faker) {
    return [
        'push_id'     => TemuTools::makeUniqueJobId(),
        'push_type'   => $faker->word,
        'retry_times' => 0,
        'request'     => ['orderStatus' => 50],
        'append'      => [],
        'host'        => 'https://api-sandbox.temu.com',
        'origin_host' => 'https://api-sandbox.temu.com',
    ];
});
