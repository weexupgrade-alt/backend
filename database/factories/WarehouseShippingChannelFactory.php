<?php

use App\Models\WarehouseShippingChannel;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseShippingChannel::class, function (Faker $faker) {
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
        'FedEx_GRD',
        'UPS_2_DAY_AIR',
        'UPS_Mail_Innovations_Return',
        'FedEx_GRD_LARGE',
        'PAC_SS',
        'ZIPTO_HD_LTL',
        'DHL_EC_EXP',
        'E-PAQ-PLUS',
        'E-PAQ-SELECT',
        'E-PAQ-STANDARD',
        'USPS_FC_PACKAGE',
        'USPS_PM',
        'USPS_PM_FR_LB',
        'ZIPTO_EXP_PLUS',
        'POST_CAD',
        'ZIPTO_EXP',
        'UPS_GRD',
    ];

    return [
        'warehouse_id' => 1,
        'channel_key' => $faker->randomElement($defaultChannels),
        'status' => WarehouseShippingChannel::STATUS_ACTIVE,
        'is_support_outbound_create' => true,
        'is_support_return_create' => true,
        'supported_outbound_types' => [
            'outbound_order',
            'customer_label',
            'bill_to_third',
            'transfer',
        ],
    ];
});
