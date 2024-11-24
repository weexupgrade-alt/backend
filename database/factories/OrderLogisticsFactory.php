<?php

use App\BulkOutboundOrder;
use App\Models\OutboundOrderLogistics;
use App\OutboundOrder;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderLogistics::class, function (Faker $faker) {

    $code = $faker->randomElement([
        OutboundOrderLogistics::CODE_ACCEPTED,
        OutboundOrderLogistics::CODE_PICKED_UP,
        OutboundOrderLogistics::CODE_OUT_FOR_DELIVERY,
        OutboundOrderLogistics::CODE_IN_TRANSIT,
        OutboundOrderLogistics::CODE_ON_THE_WAY,
        OutboundOrderLogistics::CODE_DELIVERED,
        OutboundOrderLogistics::CODE_EXCEPTION,
    ]);

    return [
        'orderable_id'          => factory(OutboundOrder::class)->create([
            'user_id' => User::query()->first()->id,
        ]),
        'orderable_type'        => OutboundOrder::class,
        'channel'               => 'fedex',
        'channel_key'           => 'FedEx_GRD',
        'city'                  => $faker->city,
        'state'                 => $faker->randomElement([
            'IL',
            'CA',
            'NC',
            'GA',
            'DE',
            'GB',
            'MO',
            'NY',
            'AB',
            'TX',
            'ON',
            'WA',
        ]),
        'country'               => $faker->country,
        'country_code'          => $faker->countryCode,
        'postal_code'           => $faker->postcode,
        'time_zone'             => $faker->timezone,
        'event_time'            => now('UTC')->toISOString(),
        'event_code'            => $code['code'],
        'event_description'     => $code['en'],
        'event_cn_description'  => $code['cn'],
    ];
});
