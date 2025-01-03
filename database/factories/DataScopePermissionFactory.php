<?php

use App\DataScopePermission;
use Faker\Generator as Faker;

//App\BulkOutboundOrderDeliveryBox::class
/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(DataScopePermission::class, function (Faker $faker) {
    return [
        'handleable_type' => 'App\User',
        'handleable_id' => 80000,
        'warehouse_id' => 1,
    ];
});
