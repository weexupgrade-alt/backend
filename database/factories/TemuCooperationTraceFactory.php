<?php

use App\Models\Temu\TemuCooperationTrace;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuCooperationTrace::class, function (Faker $faker) {
    return [
        'intention_trace_sn' => $faker->numerify('SN#########'),
        'cw_provider_code' => $faker->word(),
        'cw_provider_name' => $faker->word(),
        'platform' => 'Temu',
        'cw_warehouse_code_list' => [],
        'cw_warehouse_name_list' => [],
        'service_needs' => [1,2],
        'main_category' => $faker->word(),
        'contact_name' => $faker->word(),
        'contact_phone' => $faker->word(),
    ];
});
