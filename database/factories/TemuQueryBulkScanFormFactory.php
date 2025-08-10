<?php

use App\Models\Temu\TemuQueryBulkScanForm;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factory;

/** @var Factory $factory */
$factory->define(TemuQueryBulkScanForm::class, function (Faker $faker) {
    return [
        'scan_form_sn' => $faker->randomNumber(),
        'state'        => TemuQueryBulkScanForm::STATE_CREATING,
        'batch_list'   => json_encode([]),
        'created_at'   => now(),
        'updated_at'   => now(),
    ];
});
