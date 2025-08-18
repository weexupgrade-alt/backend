<?php

use App\Models\Temu\TemuQueryCustomerLabelScanForm;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factory;

/** @var Factory $factory */
$factory->define(TemuQueryCustomerLabelScanForm::class, function (Faker $faker) {
    $warehouse = factory(Warehouse::class)->create();
    return [
        'scan_form_sn' => $faker->randomNumber(),
        'state'        => TemuQueryCustomerLabelScanForm::STATE_CREATING,
        'batch_list'   => json_encode([]),
        'warehouse_code' => $warehouse->code,
        'created_at'   => now(),
        'updated_at'   => now(),
    ];
});
