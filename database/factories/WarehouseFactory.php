<?php

use App\Models\WarehouseShippingChannel;
use App\Warehouse;
use App\WarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Warehouse::class, function (Faker $faker) {
    return [
        'id' => $faker->unique()->numberBetween(20000, 99999),
        'phone' => $faker->phoneNumber(),
        'postal_code' => $faker->postcode(),
        'state' => $faker->word(),
        'city' => $faker->city(),
        'street1' => $faker->streetName(),
        'street2' => $faker->streetName(),
        'contact_name' => $faker->name(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'country' => $faker->country(),
        'code' => $faker->word(),
        'type' => $faker->word(),
        'gmt_offset' => $faker->word(),
        'currency' => 'USD',
        'feature_config' => json_encode([
            'inbound_create' => true,
            'outbound_create' => [
                'outbound_order' => true,
                'customer_label' => true,
                'bill_to_third' => true,
                'transfer' => true,
            ],
            'return_create' => true,
        ])
    ];
})->afterCreating(Warehouse::class, function (Warehouse $warehouse, $faker) {
    // 自动绑定默认渠道
    $defaultChannels = [
        'DHL_EC_EXP_PLUS',
        'DHL_EC_MAX',
        'DHL_PACKET_INT_PKY',
        'DHL_PARCEL_INT_DIRECT_PLT',
        'DHL_PARCEL_INT_STANDARD_PLY',
        'ZIPTO_EXP_PLUS_SP',
        'ZIPTO_LTWT',
        'ZIPTO_PS',
        'ZIPTO_USPS',
        'UPS_CAD_GRD',
        'UNIUNI',
        'UNIUNI_PLUS',
        'FedEx_GRD',
        'UPS_2_DAY_AIR',
        'UPS_Mail_Innovations_Return',
        'FedEx_GRD_LARGE',
        'PAC_SS',
        'ZIPTO_HD_LTL',
        'DHL_EC_EXP',
        'E-PAQ-PLUS',
        'E-PAQ-STANDARD',
        'USPS_FC_PACKAGE',
        'USPS_PM',
        'USPS_PM_FR_LB',
        'ZIPTO_EXP_PLUS',
        'POST_CAD',
        'ZIPTO_EXP',
        'UPS_GRD',
        'E-PAQ-SELECT',
        'truck',
    ];
    foreach ($defaultChannels as $channelKey) {
        \App\Models\WarehouseShippingChannel::firstOrCreate([
            'warehouse_id' => $warehouse->id,
            'channel_key' => $channelKey,
        ], [
            'status' => true,
            'is_support_outbound_create' => true,
            'is_support_return_create' => true,
            'supported_outbound_types' => [
                'outbound_order',
                'customer_label',
                'bill_to_third',
                'transfer',
            ],
        ]);
    }
//    for ($i = 1; $i <= 100 ; $i++){
//        factory(WarehousesStorage::class)->create(
//            [
//                'warehouse_id' => $warehouse->id,
//                'container_id' =>  $i
//            ]
//        );
//    }
});
